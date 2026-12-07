<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class IntegrationConnectionsTest extends TestCase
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
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club admin');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'One'),(20,'Two');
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

    private function input(array $extra = []): array
    {
        return $extra + ['provider' => 'stripe', 'mode' => 'simulation', 'status' => 'ready', 'revision' => 0, 'reason' => 'Synthetic connection setup'];
    }

    public function test_platform_configuration_is_scoped_audited_and_revision_protected(): void
    {
        $service = app(IntegrationConnections::class);
        $actor = Account::findOrFail(1);
        $row = $service->save($actor, 10, $this->input());
        // A ready connection alone never grants consent for a business purpose.
        $this->assertNull($service->readyPayment(10));
        $this->assertNull($service->readyPayment(20));
        $this->assertSame('integration.configure', DB::connection('clubunio')->table('clubora.platform_changes')->value('action'));
        $this->actingAs($actor, 'clubunio')->post('/platform/tenants/10/integrations', $this->input())->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_club_admin_and_revoked_platform_actor_cannot_configure(): void
    {
        $this->actingAs(Account::findOrFail(2), 'clubunio')->post('/platform/tenants/10/integrations', $this->input())->assertForbidden();
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->actingAs(Account::findOrFail(1), 'clubunio')->get('/platform/tenants/10/integrations')->assertForbidden();
        $this->assertSame(0, IntegrationConnection::count());
    }

    public function test_live_modes_and_unknown_providers_fail_validation(): void
    {
        $this->actingAs(Account::findOrFail(1), 'clubunio')->post('/platform/tenants/10/integrations', $this->input(['mode' => 'live']))->assertSessionHasErrors('mode');
        $this->post('/platform/tenants/10/integrations', $this->input(['provider' => 'unknown']))->assertSessionHasErrors('provider');
        $this->assertSame(0, IntegrationConnection::count());
    }

    public function test_credentials_are_encrypted_and_hidden_and_page_uses_existing_layout(): void
    {
        $row = app(IntegrationConnections::class)->save(Account::findOrFail(1), 10, $this->input());
        $row->forceFill(['credentials' => ['token' => 'synthetic-secret']])->save();
        $this->assertStringNotContainsString('synthetic-secret', DB::connection('clubunio')->table('clubora.integration_connections')->value('credentials'));
        $this->assertArrayNotHasKey('credentials', $row->fresh()->toArray());
        $this->actingAs(Account::findOrFail(1), 'clubunio')->get('/platform/tenants/10/integrations')->assertOk()->assertSee('RaiseNow')->assertDontSee('synthetic-secret');
    }

    public function test_incoming_only_provider_is_not_selected_for_checkout_and_feature_flag_is_enforced(): void
    {
        $service = app(IntegrationConnections::class);
        $service->save(Account::findOrFail(1), 10, $this->input(['provider' => 'raisenow']));
        $this->assertNull($service->readyPayment(10));
        config(['clubunio-integration-platform.enabled' => false]);
        $this->actingAs(Account::findOrFail(1), 'clubunio')->get('/platform/tenants/10/integrations')->assertNotFound();
        $this->assertNull($service->readyPayment(10));
    }
}
