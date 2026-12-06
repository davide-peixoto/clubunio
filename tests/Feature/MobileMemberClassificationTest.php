<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{MobileMemberData, MobileMemberDirectoryData};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\MemberAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MobileMemberClassificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'], 'cache.default' => 'array']);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts(id integer primary key,active integer,api_only integer);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,first_name text,last_name text,email text,mobile text,city text,status_id integer,type_id integer);
CREATE TABLE clubora.member_statuses(id integer primary key,tenant_id integer,name text);
CREATE TABLE clubora.member_types(id integer primary key,tenant_id integer,name text);
CREATE TABLE clubora.account_member_links(tenant_id integer,account_id integer,state text,kind text);
SQL);
        $db->table('clubora.accounts')->insert(['id' => 1, 'active' => 1, 'api_only' => 0]);
        $this->app->instance(MemberAccessService::class, new class extends MemberAccessService {
            public string $role = 'admin';
            public function membership(Account $actor, Tenant $tenant): ?object { return (object) ['role' => $this->role]; }
            public function canEnter(Account $actor, Tenant $tenant): bool { return true; }
        });
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    public function test_only_admin_and_office_can_edit_even_when_other_roles_have_module_grants(): void
    {
        $db = DB::connection('clubunio');
        // Keep real full module permissions for the actor; the separate role gate must still deny other roles.
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 4, 'account_id' => 1, 'role' => 'admin']);
        $actor = Account::findOrFail(1); $tenant = new Tenant; $tenant->forceFill(['id' => 4]);
        foreach (['admin' => true, 'office' => true, 'trainer' => false, 'technical_lead' => false, 'member' => false, 'profile' => false] as $role => $allowed) {
            app(MemberAccessService::class)->role = $role;
            $this->assertSame($allowed, app(MobileMemberData::class)->canEditClassification($actor, $tenant), $role);
        }
        app(MemberAccessService::class)->role = 'admin';
        $actor->api_only = true;
        $this->assertFalse(app(MobileMemberData::class)->canEditClassification($actor, $tenant));
    }

    public function test_directory_returns_labels_without_leaking_foreign_lookup_rows_or_using_per_member_queries(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 4, 'account_id' => 1, 'role' => 'admin']);
        $db->table('clubora.member_statuses')->insert([['id' => 1, 'tenant_id' => 4, 'name' => 'Active'], ['id' => 2, 'tenant_id' => 5, 'name' => 'Foreign status']]);
        $db->table('clubora.member_types')->insert([['id' => 1, 'tenant_id' => 4, 'name' => 'Junior'], ['id' => 2, 'tenant_id' => 5, 'name' => 'Foreign type']]);
        foreach (range(1, 10) as $id) $db->table('clubora.members')->insert(['id' => $id, 'tenant_id' => 4, 'first_name' => 'Synthetic', 'last_name' => (string) $id, 'status_id' => $id === 1 ? 2 : 1, 'type_id' => $id === 1 ? 2 : 1]);
        $actor = Account::findOrFail(1); $tenant = new Tenant; $tenant->forceFill(['id' => 4]);
        $queries = []; $db->listen(function ($q) use (&$queries) { $queries[] = $q->sql; });
        $rows = app(MobileMemberDirectoryData::class)->index(Request::create('/members', 'GET'), $actor, $tenant)['Members'];
        $this->assertCount(10, $rows);
        $this->assertNull($rows[0]['StatusText']);
        $this->assertNull($rows[0]['MitgliederartText']);
        $this->assertSame('Active', $rows[1]['StatusText']);
        $this->assertSame('Junior', $rows[1]['MitgliederartText']);
        $this->assertCount(1, array_filter($queries, fn ($sql) => str_contains($sql, '"member_statuses"')));
        $this->assertCount(1, array_filter($queries, fn ($sql) => str_contains($sql, '"member_types"')));
    }
}
