<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\Payments\RaiseNowDevelopmentSimulation;
use App\ClubUnio\Models\Account;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class RaiseNowDevelopmentSimulationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-platform-oidc.enabled' => false, 'clubunio-support.enabled' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        app()->instance('cache.store', new Repository(new ArrayStore));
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

    private function ready(): void
    {
        app(IntegrationConnections::class)->save(Account::findOrFail(1), 10, ['provider' => 'raisenow',
            'mode' => 'simulation', 'status' => 'ready', 'revision' => 0, 'reason' => 'Synthetic simulation setup']);
    }

    private function endpoint(int $tenant = 10): string
    {
        return '/platform/tenants/'.$tenant.'/integrations/raisenow/simulation';
    }

    public function test_all_scenarios_are_audited_without_financial_tables_network_or_tokens(): void
    {
        $this->ready();
        $actor = Account::findOrFail(1);
        foreach (['pending', 'redirect', 'succeeded', 'failed'] as $scenario) {
            $result = app(RaiseNowDevelopmentSimulation::class)->run($actor, 10, $scenario);
            $this->assertTrue($result['simulation']);
            $this->assertSame($scenario, $result['scenario']);
            $this->assertSame(1000, $result['amount_minor']);
            $this->assertNull($result['checkout_url']);
            $this->assertSame($scenario === 'redirect' ? 'redirect' : 'none', $result['action_type']);
            $this->assertStringNotContainsString('fixture-token', json_encode($result));
            $this->assertArrayNotHasKey('request', $result);
        }
        $audit = DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.simulate')->get();
        $this->assertCount(4, $audit);
        $this->assertStringNotContainsString('fixture-secret', $audit->toJson());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        Http::assertNothingSent();
    }

    public function test_platform_route_flashes_only_safe_summary_and_page_has_simulator(): void
    {
        $this->ready();
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post($this->endpoint(), ['scenario' => 'redirect'])
            ->assertRedirect('/platform/tenants/10/integrations')->assertSessionHas('integration_preview', fn ($value) => $value['simulation'] && $value['scenario'] === 'redirect' && $value['checkout_url'] === null);
        foreach (['de', 'en'] as $locale) {
            $this->withSession(['clubunio.locale' => $locale])->get('/platform/tenants/10/integrations')->assertOk()
                ->assertHeader('Content-Language', $locale)->assertSee('name="scenario"', false)
                ->assertSee(Lang::get('integrations.preview_title', [], $locale))
                ->assertDontSee('fixture-token')->assertDontSee('fixture-secret');
        }
    }

    public function test_club_admin_revoked_actor_disabled_flag_and_foreign_connection_fail_closed(): void
    {
        $this->ready();
        $this->actingAs(Account::findOrFail(2), 'clubunio')->post($this->endpoint(), ['scenario' => 'pending'])->assertForbidden();
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post($this->endpoint(20), ['scenario' => 'pending'])->assertStatus(409);
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->post($this->endpoint(), ['scenario' => 'pending'])->assertForbidden();
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => true]);
        config(['clubunio-integration-platform.enabled' => false]);
        $this->post($this->endpoint(), ['scenario' => 'pending'])->assertNotFound();
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.simulate')->count());
    }

    public function test_client_cannot_choose_bank_data_amount_profile_or_live_scenario(): void
    {
        $this->ready();
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        foreach (['amount', 'payment_information', 'profile', 'account_uuid', 'client_secret', 'return_url'] as $field) {
            $this->post($this->endpoint(), ['scenario' => 'pending', $field => 'untrusted'])->assertUnprocessable();
        }
        $this->post($this->endpoint(), ['scenario' => 'live'])->assertSessionHasErrors('scenario');
        IntegrationConnection::query()->update(['status' => 'disabled']);
        $this->post($this->endpoint(), ['scenario' => 'pending'])->assertStatus(409);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.simulate')->count());
    }
}
