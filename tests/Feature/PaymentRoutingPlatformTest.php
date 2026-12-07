<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PaymentRoutingPlatformTest extends TestCase
{
    private array $connections = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-platform-oidc.enabled' => false, 'clubunio-support.enabled' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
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
        foreach (['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts'] as $migration) {
            (require database_path('clubunio/'.$migration.'.php'))->up();
        }
        $routingMigrations = glob(database_path('clubunio/*payment_routing*.php'));
        $this->assertCount(1, $routingMigrations);
        (require $routingMigrations[0])->up();
        Route::middleware('web')->group(base_path('routes/clubunio-platform-integrations.php'));
        app('router')->getRoutes()->refreshNameLookups();
        foreach (['stripe', 'payrexx', 'bexio'] as $provider) {
            $this->connections[$provider] = app(IntegrationConnections::class)->save(Account::findOrFail(1), 10, [
                'provider' => $provider, 'mode' => 'simulation', 'status' => 'ready', 'revision' => 0,
                'reason' => 'Synthetic routing connection setup',
            ]);
        }
        $this->connections['foreign'] = app(IntegrationConnections::class)->save(Account::findOrFail(1), 20, [
            'provider' => 'sumup', 'mode' => 'simulation', 'status' => 'ready', 'revision' => 0,
            'reason' => 'Synthetic foreign connection setup',
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function input(array $extra = []): array
    {
        return $extra + ['purpose' => 'general_invoice', 'online_mode' => 'enabled',
            'connection_id' => $this->connections['stripe']->id, 'revision' => 0,
            'reason' => 'Synthetic payment policy configuration'];
    }

    private function endpoint(): string
    {
        return '/platform/tenants/10/integrations/payment-routing';
    }

    public function test_both_languages_show_all_purposes_and_safe_effective_configuration(): void
    {
        $this->connections['stripe']->forceFill(['credentials' => ['token' => 'synthetic-private-token']])->save();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['de', 'en'] as $locale) {
            $response = $this->withSession(['clubunio.locale' => $locale])->get('/platform/tenants/10/integrations')
                ->assertOk()->assertHeader('Content-Language', $locale)
                ->assertSee(Lang::get('payment_routing.title', [], $locale))
                ->assertSee(Lang::get('payment_routing.accounting_independent', [], $locale))
                ->assertDontSee('synthetic-private-token')->assertDontSee('payment_routing.reasons.');
            foreach (['default', 'membership_fee', 'general_invoice', 'sponsor_run'] as $purpose) {
                $response->assertSee(Lang::get('payment_routing.purposes.'.$purpose, [], $locale))
                    ->assertSee('name="purpose" value="'.$purpose.'"', false);
            }
            $response->assertDontSee(Lang::get('payment_routing.connection_option', ['provider' => 'SumUp',
                'id' => $this->connections['foreign']->id, 'status' => Lang::get('integrations.ready', [], $locale)], $locale));
        }
        Http::assertNothingSent();
    }

    public function test_platform_can_save_independent_rules_and_preview_inheritance_and_explicit_off(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach ([
            ['purpose' => 'default'],
            ['purpose' => 'membership_fee', 'online_mode' => 'disabled', 'connection_id' => null],
            ['purpose' => 'general_invoice', 'online_mode' => 'inherit', 'connection_id' => null],
            ['purpose' => 'sponsor_run', 'connection_id' => $this->connections['payrexx']->id],
        ] as $rule) {
            $this->post($this->endpoint(), $this->input($rule))->assertRedirect('/platform/tenants/10/integrations')
                ->assertSessionHas('payment_routing_saved', true);
        }
        $routing = app(PaymentRouting::class);
        $this->assertFalse($routing->resolve(10, 'membership_fee')['allowed']);
        $this->assertSame($this->connections['stripe']->id, $routing->resolve(10, 'general_invoice')['connection']->id);
        $this->assertSame($this->connections['payrexx']->id, $routing->resolve(10, 'sponsor_run')['connection']->id);
        $this->get('/platform/tenants/10/integrations')->assertOk()->assertSee(trans('payment_routing.saved'))
            ->assertSee(trans('payment_routing.reasons.disabled'))
            ->assertSee(trans('payment_routing.effective_provider', ['provider' => 'Stripe', 'id' => $this->connections['stripe']->id]))
            ->assertSee(trans('payment_routing.effective_provider', ['provider' => 'Payrexx', 'id' => $this->connections['payrexx']->id]));
        $this->assertSame('ready', $this->connections['bexio']->fresh()->status);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        Http::assertNothingSent();
    }

    public function test_route_requires_platform_rights_and_rejects_untrusted_context(): void
    {
        $this->post($this->endpoint(), $this->input())->assertRedirect();
        $this->actingAs(Account::findOrFail(2), 'clubunio')->post($this->endpoint(), $this->input())->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['tenant_id', 'provider', 'mode', 'amount_minor', 'capabilities', 'credentials'] as $field) {
            $this->post($this->endpoint(), $this->input([$field => 'untrusted']))->assertUnprocessable();
        }
        $this->assertFalse(app(PaymentRouting::class)->resolve(10, 'general_invoice')['allowed']);
        config(['clubunio-integration-platform.enabled' => false]);
        $this->post($this->endpoint(), $this->input())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_foreign_accounting_targets_and_stale_revisions_cannot_override_a_rule(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['foreign', 'bexio'] as $target) {
            $this->postJson($this->endpoint(), $this->input(['connection_id' => $this->connections[$target]->id]))->assertUnprocessable();
        }
        $this->post($this->endpoint(), $this->input())->assertRedirect('/platform/tenants/10/integrations');
        $this->post($this->endpoint(), $this->input(['online_mode' => 'disabled', 'connection_id' => null]))->assertStatus(409);
        $this->assertSame($this->connections['stripe']->id, app(PaymentRouting::class)->resolve(10, 'general_invoice')['connection']->id);
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->post($this->endpoint(), $this->input(['online_mode' => 'disabled', 'connection_id' => null, 'revision' => 1]))->assertForbidden();
        Http::assertNothingSent();
    }
}
