<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\Payments\SaferpayDevelopmentSimulation;
use App\ClubUnio\Integrations\Payments\SaferpayPaymentSimulation;
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class SaferpayDevelopmentSimulationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-platform-oidc.enabled' => false, 'clubunio-verein-oidc.only' => false,
            'clubunio-support.enabled' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club administrator');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'Synthetic'),(20,'Other');
SQL);
        (require database_path('clubunio/2026_12_06_010000_integration_platform.php'))->up();
        (require database_path('clubunio/2026_12_06_010010_integration_payment_attempts.php'))->up();
        Route::middleware('web')->group(base_path('routes/clubunio-platform-integrations.php'));
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function ready(): IntegrationConnection
    {
        return app(IntegrationConnections::class)->save(Account::findOrFail(1), 10, ['provider' => 'saferpay',
            'mode' => 'simulation', 'status' => 'ready', 'revision' => 0, 'reason' => 'Synthetic Saferpay setup']);
    }

    private function endpoint(int $tenant = 10): string
    {
        return '/platform/tenants/'.$tenant.'/integrations/saferpay/simulation';
    }

    private function auditCount(): int
    {
        return DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.simulate')->count();
    }

    public function test_all_lifecycles_return_only_safe_fixed_amount_summary_without_financial_tables_or_http(): void
    {
        $connection = $this->ready();
        $before = $connection->fresh()->getRawOriginal();
        foreach (SaferpayPaymentSimulation::SCENARIOS as $scenario) {
            $result = app(SaferpayDevelopmentSimulation::class)->run(Account::findOrFail(1), 10, $scenario);
            $this->assertSame(['simulation', 'status', 'scenario', 'provider_status', 'payment_status', 'step_count',
                'amount_minor', 'currency', 'reference', 'checkout_url'], array_keys($result));
            $this->assertTrue($result['simulation']);
            $this->assertSame('pending', $result['status']);
            $this->assertSame($scenario, $result['scenario']);
            $this->assertSame(1000, $result['amount_minor']);
            $this->assertSame('CHF', $result['currency']);
            $this->assertNull($result['checkout_url']);
            $this->assertSame($scenario === 'initialized' ? 1 : ($scenario === 'captured' ? 3 : 2), $result['step_count']);
            $this->assertDoesNotMatchRegularExpression('/https?:|Token|Secret|RequestHeader|RedirectUrl|request|response/', json_encode($result));
        }
        $this->assertSame(7, $this->auditCount());
        $audits = DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.simulate')->get();
        foreach ($audits as $audit) {
            $data = json_decode($audit->details, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('saferpay', $data['provider']);
            $this->assertSame((int) $connection->id, $data['connection_id']);
            $this->assertSame('pending', $data['status']);
            $this->assertArrayNotHasKey('steps', $data);
            $this->assertNull($data['checkout_url']);
        }
        $this->assertSame($before, $connection->fresh()->getRawOriginal());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        Http::assertNothingSent();
    }

    public function test_route_uses_separate_flash_key_and_localized_existing_platform_design(): void
    {
        $this->ready();
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post($this->endpoint(), ['scenario' => 'captured'])
            ->assertRedirect('/platform/tenants/10/integrations')
            ->assertSessionHas('saferpay_preview', fn ($value) => $value['simulation'] && $value['scenario'] === 'captured'
                && $value['status'] === 'pending' && $value['checkout_url'] === null)
            ->assertSessionMissing('integration_preview')->assertHeader('X-Frame-Options', 'DENY');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale])->get('/platform/tenants/10/integrations');
            $response->assertOk()->assertHeader('Content-Language', $locale)
                ->assertSee(Lang::get('integrations.saferpay_preview.title', [], $locale))
                ->assertSee($this->endpoint(), false)
                ->assertDontSee('fixture-token')->assertDontSee('RedirectUrl');
            $document = new \DOMDocument;
            @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent(), LIBXML_NONET);
            $xpath = new \DOMXPath($document);
            $forms = $xpath->query('//form[@method="post" and @action="'.url($this->endpoint()).'"]');
            $this->assertSame(1, $forms->length);
            $this->assertSame(1, $xpath->query('.//input[@type="hidden" and @name="_token"]', $forms->item(0))->length);
            $provider = $xpath->query('ancestor::details[contains(@class,"cu-integrations-provider")]', $forms->item(0));
            $diagnostics = $xpath->query('ancestor::details[contains(@class,"cu-integrations-diagnostics")]', $forms->item(0));
            $this->assertSame(1, $provider->length);
            $this->assertStringContainsString('Worldline Saferpay', $provider->item(0)->textContent);
            $this->assertFalse($provider->item(0)->hasAttribute('open'));
            $this->assertSame(1, $diagnostics->length);
            $this->assertFalse($diagnostics->item(0)->hasAttribute('open'));
            $options = $xpath->query('.//select[@name="scenario"]/option', $forms->item(0));
            $this->assertSame(SaferpayPaymentSimulation::SCENARIOS,
                array_map(fn ($option) => $option->getAttribute('value'), iterator_to_array($options)));
            foreach (SaferpayPaymentSimulation::SCENARIOS as $scenario) {
                $response->assertSee(Lang::get('integrations.saferpay_preview.scenarios.'.$scenario, [], $locale));
            }
        }
        Http::assertNothingSent();
    }

    public function test_anonymous_club_admin_revoked_platform_actor_and_foreign_or_disabled_connection_are_denied(): void
    {
        $this->ready();
        $this->post($this->endpoint(), ['scenario' => 'captured'])->assertRedirect(route('clubunio.platform.login'));
        $this->actingAs(Account::findOrFail(2), 'clubunio')->post($this->endpoint(), ['scenario' => 'captured'])->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post($this->endpoint(20), ['scenario' => 'captured'])->assertStatus(409);
        IntegrationConnection::query()->update(['status' => 'disabled']);
        $this->post($this->endpoint(), ['scenario' => 'captured'])->assertStatus(409);
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->post($this->endpoint(), ['scenario' => 'captured'])->assertForbidden();
        $this->assertSame(0, $this->auditCount());
        Http::assertNothingSent();
    }

    public function test_client_cannot_select_payment_values_credentials_or_unknown_scenarios(): void
    {
        $this->ready();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['amount_minor', 'currency', 'profile', 'terminal_id', 'client_secret', 'invoice_id', 'return_url'] as $field) {
            $this->post($this->endpoint(), ['scenario' => 'captured', $field => 'untrusted'])->assertUnprocessable();
        }
        foreach (['live', ['captured'], null] as $scenario) {
            $this->post($this->endpoint(), ['scenario' => $scenario])->assertSessionHasErrors('scenario');
        }
        $this->assertSame(0, $this->auditCount());
        Http::assertNothingSent();
    }

    public function test_feature_and_missing_migration_stop_simulation(): void
    {
        $this->ready();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        config(['clubunio-integration-platform.enabled' => false]);
        $this->post($this->endpoint(), ['scenario' => 'captured'])->assertNotFound();
        config(['clubunio-integration-platform.enabled' => true]);
        DB::connection('clubunio')->statement('DROP TABLE clubora.integration_payment_attempts');
        $this->post($this->endpoint(), ['scenario' => 'captured'])->assertStatus(503);
        $this->assertSame(0, $this->auditCount());
    }

    public function test_revocation_between_precheck_and_transaction_is_rechecked(): void
    {
        $this->ready();
        $actor = Account::findOrFail(1);
        DB::connection('clubunio')->beforeStartingTransaction(function () {
            DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        });
        try {
            app(SaferpayDevelopmentSimulation::class)->run($actor, 10, 'captured');
            $this->fail('Revoked actor accepted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertSame(0, $this->auditCount());
        Http::assertNothingSent();
    }

    public function test_expired_platform_session_cannot_run_preview(): void
    {
        $this->ready();
        config(['clubunio-platform-oidc.enabled' => true, 'clubunio-platform-oidc.legacy_allowed' => false,
            'clubunio-platform-oidc.origin' => 'https://localhost']);
        $this->actingAs(Account::findOrFail(1), 'platform')->withSession(['platform.oidc.expires' => time() - 1])
            ->post('https://localhost'.$this->endpoint(), ['scenario' => 'captured'])
            ->assertUnauthorized();
        $this->assertGuest('platform');
        $this->assertSame(0, $this->auditCount());
        Http::assertNothingSent();
    }
}
