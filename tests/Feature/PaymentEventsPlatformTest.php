<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation;
use App\ClubUnio\Models\Account;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PaymentEventsPlatformTest extends TestCase
{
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
        foreach (['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts', '2026_12_07_010000_payment_event_foundation'] as $migration) {
            (require database_path('clubunio/'.$migration.'.php'))->up();
        }
        Route::middleware('web')->group(base_path('routes/clubunio-platform-integrations.php'));
        app('router')->getRoutes()->refreshNameLookups();
        foreach (['stripe', 'payrexx'] as $provider) {
            app(IntegrationConnections::class)->save(Account::findOrFail(1), 10, ['provider' => $provider,
                'mode' => 'simulation', 'status' => 'ready', 'revision' => 0, 'reason' => 'Synthetic event foundation setup']);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function endpoint(int $tenant = 10): string
    {
        return '/platform/tenants/'.$tenant.'/integrations/events/simulation';
    }

    private function preview(string $provider, string $scenario): array
    {
        return app(PaymentEventsDevelopmentSimulation::class)->run(Account::findOrFail(1), 10, $provider, $scenario);
    }

    public function test_all_scenarios_commit_safe_durable_evidence_without_financial_tables_or_network(): void
    {
        foreach (['stripe', 'payrexx'] as $provider) {
            foreach (PaymentEventsDevelopmentSimulation::SCENARIOS as $scenario) {
                $result = $this->preview($provider, $scenario);
                $this->assertTrue($result['simulation']);
                $this->assertSame('pending', $result['status']);
                $this->assertNull($result['checkout_url']);
                $this->assertSame(1000, $result['amount_minor']);
                $this->assertSame(in_array($scenario, ['retry', 'unmapped'], true) ? 'pending' : 'paid', $result['payment_state']);
                $this->assertSame(match ($scenario) { 'retry' => 'retry', 'unmapped' => 'review', default => 'processed' }, $result['event_status']);
                $this->assertSame($scenario === 'out_of_order' ? 2 : 1, $result['event_count']);
                $this->assertSame(match ($scenario) { 'duplicate' => 3, 'out_of_order' => 2, default => 1 }, $result['delivery_count']);
                $this->assertStringNotContainsString('fixture-signing', json_encode($result));
                $this->assertArrayNotHasKey('envelope', $result);
                $this->assertArrayNotHasKey('fixture_snapshot', $result);
            }
        }
        $audits = DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.simulate_events')->get();
        $this->assertCount(10, $audits);
        $this->assertStringNotContainsString('raw_body', $audits->toJson());
        $this->assertStringNotContainsString('fixture-signing', $audits->toJson());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        Http::assertNothingSent();
    }

    public function test_central_route_and_both_locales_render_only_safe_results_and_scoped_counts(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post($this->endpoint(), ['provider' => 'payrexx', 'scenario' => 'duplicate'])
            ->assertRedirect('/platform/tenants/10/integrations')
            ->assertSessionHas('payment_events_preview', fn ($value) => $value['simulation'] && $value['event_count'] === 1 && $value['delivery_count'] === 3);
        foreach (['de', 'en'] as $locale) {
            $this->withSession(['clubunio.locale' => $locale])->get('/platform/tenants/10/integrations')->assertOk()
                ->assertHeader('Content-Language', $locale)->assertSee(Lang::get('integrations.events.title', [], $locale))
                ->assertDontSee('fixture-signing')->assertDontSee('semantic_hash')->assertDontSee('lease_token');
        }
    }

    public function test_unauthorized_foreign_disabled_and_injected_context_never_create_events(): void
    {
        $this->post($this->endpoint(), ['provider' => 'stripe', 'scenario' => 'paid'])->assertRedirect();
        $this->actingAs(Account::findOrFail(2), 'clubunio')->post($this->endpoint(), ['provider' => 'stripe', 'scenario' => 'paid'])->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post($this->endpoint(20), ['provider' => 'stripe', 'scenario' => 'paid'])->assertStatus(409);
        foreach (['account_id', 'connection_id', 'amount_minor', 'signature', 'snapshot', 'return_url'] as $field) {
            $this->post($this->endpoint(), ['provider' => 'stripe', 'scenario' => 'paid', $field => 'untrusted'])->assertUnprocessable();
        }
        $this->post($this->endpoint(), ['provider' => 'unknown', 'scenario' => 'paid'])->assertSessionHasErrors('provider');
        $this->post($this->endpoint(), ['provider' => 'stripe', 'scenario' => 'live'])->assertSessionHasErrors('scenario');
        DB::connection('clubunio')->table('clubora.integration_connections')->update(['status' => 'disabled']);
        $this->post($this->endpoint(), ['provider' => 'stripe', 'scenario' => 'paid'])->assertStatus(409);
        config(['clubunio-integration-platform.enabled' => false]);
        $this->post($this->endpoint(), ['provider' => 'stripe', 'scenario' => 'paid'])->assertNotFound();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_events')->count());
        Http::assertNothingSent();
    }

    public function test_worker_respects_backoff_recovers_and_keeps_results_idempotent(): void
    {
        $this->preview('stripe', 'retry');
        $this->artisan('clubunio:payment-events:process', ['--tenant' => 10, '--limit' => 1])->expectsOutput(trans('integrations.events.worker_result', ['count' => 0]))->assertSuccessful();
        Carbon::setTestNow(now()->addSeconds(61));
        $this->artisan('clubunio:payment-events:process', ['--tenant' => 10, '--limit' => 1])->expectsOutput(trans('integrations.events.worker_result', ['count' => 1]))->assertSuccessful();
        $this->assertSame('paid', DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('state'));
        $this->artisan('clubunio:payment-events:process', ['--tenant' => 10, '--limit' => 1])->expectsOutput(trans('integrations.events.worker_result', ['count' => 0]))->assertSuccessful();
        $this->artisan('clubunio:payment-events:process', ['--limit' => 101])->assertExitCode(2);
        config(['clubunio-integration-platform.enabled' => false]);
        $this->artisan('clubunio:payment-events:process')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_manual_replay_requires_current_platform_rights_reason_and_audits_the_recovery(): void
    {
        $this->preview('stripe', 'retry');
        $event = DB::connection('clubunio')->table('clubora.integration_payment_events')->first();
        $path = '/platform/tenants/10/integrations/events/'.$event->id.'/replay';
        $this->actingAs(Account::findOrFail(2), 'clubunio')->post($path, ['reason' => 'Snapshot now available'])->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post(str_replace('/tenants/10/', '/tenants/20/', $path), ['reason' => 'Snapshot now available'])->assertNotFound();
        $this->post($path, ['reason' => 'short'])->assertSessionHasErrors('reason');
        $this->post($path, ['reason' => 'Snapshot now available', 'connection_id' => 99])->assertUnprocessable();
        $this->post($path, ['reason' => 'Snapshot now available'])->assertRedirect('/platform/tenants/10/integrations')->assertSessionHas('payment_event_replayed', true);
        $after = DB::connection('clubunio')->table('clubora.integration_payment_events')->first();
        $this->assertSame('pending', $after->status);
        $this->assertSame($event->envelope, $after->envelope);
        $this->assertSame($event->envelope_hash, $after->envelope_hash);
        $audit = DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.replay_events')->first();
        $this->assertSame('Snapshot now available', json_decode($audit->details, true)['reason']);
        $this->artisan('clubunio:payment-events:process', ['--tenant' => 10])->assertSuccessful();
        $this->assertSame('paid', DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('state'));
        $this->post($path, ['reason' => 'Attempt to replay completed event'])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_rights_are_rechecked_inside_the_setup_transaction(): void
    {
        DB::connection('clubunio')->beforeStartingTransaction(fn () => DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]));
        try {
            $this->preview('stripe', 'paid');
            $this->fail('Revoked actor was accepted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_accounts')->count());
    }
}
