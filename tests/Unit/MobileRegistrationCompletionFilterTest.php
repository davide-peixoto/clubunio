<?php

namespace Tests\Unit;

use App\ClubUnio\Mobile\MobileRegistrationData;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{MemberAccessService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MobileRegistrationCompletionFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->statement('CREATE TABLE clubora.accounts (id INTEGER PRIMARY KEY, active BOOLEAN, api_only BOOLEAN)');
        $db->statement('CREATE TABLE clubora.registration_statuses (id INTEGER PRIMARY KEY, tenant_id INTEGER, workflow_key TEXT, name TEXT, active BOOLEAN)');
        $db->statement('CREATE TABLE clubora.registrations (id INTEGER PRIMARY KEY, tenant_id INTEGER, active BOOLEAN, status_id INTEGER, team_season_id INTEGER, first_name TEXT, last_name TEXT, revision INTEGER)');
        $db->statement('CREATE TABLE clubora.team_seasons (id INTEGER PRIMARY KEY, label TEXT)');
        $db->table('clubora.accounts')->insert(['id' => 1, 'active' => true, 'api_only' => false]);
        foreach (['submitted', 'review', 'trial', 'pool', 'accepted', 'rejected'] as $i => $key) {
            $db->table('clubora.registration_statuses')->insert(['id' => 70 + $i, 'tenant_id' => 1, 'workflow_key' => $key, 'name' => $key, 'active' => $key !== 'accepted']);
            $db->table('clubora.registrations')->insert(['id' => 10 + $i, 'tenant_id' => 1, 'active' => true, 'status_id' => 70 + $i, 'first_name' => 'Fixture', 'last_name' => $key, 'revision' => 1]);
        }
        $db->table('clubora.registrations')->insert(['id' => 20, 'tenant_id' => 1, 'active' => true, 'status_id' => null, 'first_name' => 'Unclassified', 'revision' => 1]);
        $db->table('clubora.registrations')->insert(['id' => 99, 'tenant_id' => 2, 'active' => true, 'status_id' => 70, 'first_name' => 'Foreign', 'revision' => 1]);
        $this->mock(MemberAccessService::class)->shouldReceive('canEnter')->andReturn(true);
        $db->statement('CREATE TABLE clubora.tenant_accounts (tenant_id INTEGER, account_id INTEGER, role TEXT)');
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1, 'role' => 'admin']);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function page(array $query = []): array
    {
        $actor = Account::findOrFail(1);
        $tenant = new Tenant; $tenant->forceFill(['id' => 1]);
        return app(MobileRegistrationData::class)->index(Request::create('/synthetic-list', 'GET', $query), $actor, $tenant);
    }

    public function test_default_excludes_completed_before_counts_and_pagination_but_keeps_unclassified_and_pool(): void
    {
        $page = $this->page(['recperpage' => 2]);
        $this->assertSame(5, $page['totalRecordCount']);
        $this->assertSame([20, 13], array_column($page['Registrations'], 'AnmeldungID'));
        $this->assertSame([0 => 1, 70 => 1, 71 => 1, 72 => 1, 73 => 1], (array) $page['statusCounts']);
        $this->assertSame([12, 11], array_column($this->page(['start' => 2, 'recperpage' => 2])['Registrations'], 'AnmeldungID'));
        $this->assertSame(0, $this->page(['status' => 74])['totalRecordCount']);
    }

    public function test_explicit_opt_in_includes_completed_with_tenant_scope_counts_and_status_filter(): void
    {
        $page = $this->page(['include_completed' => 1]);
        $this->assertSame(7, $page['totalRecordCount']);
        $this->assertCount(7, (array) $page['statusCounts']);
        $this->assertNotContains(99, array_column($page['Registrations'], 'AnmeldungID'));
        $this->assertSame([14], array_column($this->page(['include_completed' => 1, 'status' => 74])['Registrations'], 'AnmeldungID'));
        $this->assertSame(5, $this->page(['include_completed' => 0])['totalRecordCount']);
    }

    public function test_invalid_opt_in_is_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->page(['include_completed' => 'anything']);
    }
}

