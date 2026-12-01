<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\MaterialInventoryAccess;
use Illuminate\Support\Facades\{DB, Event, Http, Mail, Notification, Queue};
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Independent small boundary fixture: no provider mocks stand in for inventory business logic. */
class MaterialInventoryBoundaryTest extends TestCase
{
    private Tenant $tenant;
    private Account $admin;
    private MaterialInventoryAccess $access;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-verein-oidc.invites_enabled' => false, 'clubunio-team-material.enabled' => false]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants(id INTEGER PRIMARY KEY,name TEXT,slug TEXT)',
            'accounts(id INTEGER PRIMARY KEY,username TEXT,display_name TEXT,active INTEGER,api_only INTEGER)',
            'tenant_accounts(id INTEGER PRIMARY KEY,tenant_id INTEGER,account_id INTEGER,role TEXT,portal_enabled INTEGER,access_profile_id INTEGER)',
            'account_roles(code TEXT,active INTEGER)',
            'access_profiles(id INTEGER PRIMARY KEY,tenant_id INTEGER,permissions TEXT,active INTEGER)',
            'mobile_module_options(id INTEGER PRIMARY KEY,tenant_id INTEGER,key TEXT,active INTEGER)',
            'inventory_cutovers(tenant_id INTEGER PRIMARY KEY,enabled INTEGER)',
            'inventory_commands(id INTEGER PRIMARY KEY,tenant_id INTEGER)',
            'inventory_locations(id INTEGER PRIMARY KEY,tenant_id INTEGER,kind TEXT,team_season_id INTEGER,member_id INTEGER)',
            'members(id INTEGER PRIMARY KEY,tenant_id INTEGER,archived_at TEXT,exit_date TEXT,status_id INTEGER,birth_date TEXT)',
            'member_statuses(id INTEGER PRIMARY KEY,tenant_id INTEGER,ends_membership INTEGER)',
            'account_member_links(id INTEGER PRIMARY KEY,tenant_id INTEGER,account_id INTEGER,member_id INTEGER,kind TEXT,state TEXT,source TEXT)',
            'team_seasons(id INTEGER PRIMARY KEY,tenant_id INTEGER)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $db->table('clubora.tenants')->insert([
            ['id' => 71, 'name' => 'Synthetic', 'slug' => 'material-boundary'],
            ['id' => 72, 'name' => 'Synthetic other', 'slug' => 'material-foreign'],
        ]);
        $db->table('clubora.accounts')->insert(['id' => 1, 'username' => 'synthetic@example.invalid', 'display_name' => 'Synthetic', 'active' => true, 'api_only' => false]);
        $db->table('clubora.tenant_accounts')->insert(['id' => 1, 'tenant_id' => 71, 'account_id' => 1, 'role' => 'admin', 'portal_enabled' => true]);
        $db->table('clubora.account_roles')->insert(['code' => 'profile', 'active' => true]);
        $db->table('clubora.mobile_module_options')->insert(['tenant_id' => 71, 'key' => 'Material', 'active' => true]);
        $db->table('clubora.inventory_cutovers')->insert(['tenant_id' => 71, 'enabled' => true]);
        $db->table('clubora.inventory_locations')->insert([
            ['id' => 10, 'tenant_id' => 71, 'kind' => 'warehouse'],
            ['id' => 20, 'tenant_id' => 72, 'kind' => 'warehouse'],
        ]);
        $this->tenant = Tenant::findOrFail(71);
        $this->admin = Account::findOrFail(1);
        $this->access = app(MaterialInventoryAccess::class);
        request()->setMethod('POST');
        Http::fake(fn () => throw new \LogicException('Unexpected outbound request'));
        Http::preventStrayRequests();
        Mail::fake(); Queue::fake(); Event::fake(); Notification::fake();
    }

    public function test_admin_locations_are_tenant_scoped_even_for_writes(): void
    {
        $this->assertTrue($this->access->capabilities($this->admin, $this->tenant)['chief']);
        $this->assertSame([10], $this->access->locationIds($this->admin, $this->tenant));
        $this->assertSame([10], $this->access->locationIds($this->admin, $this->tenant, true));
        $this->assertFalse($this->access->canEnter($this->admin, Tenant::findOrFail(72)));
        $this->expectException(HttpException::class);
        try {
            $this->access->locationIds($this->admin, Tenant::findOrFail(72), true);
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_stale_admin_instance_cannot_survive_revoked_membership(): void
    {
        $this->assertTrue($this->access->canEnter($this->admin, $this->tenant));
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('id', 1)->delete();
        $this->assertFalse($this->access->canEnter($this->admin, $this->tenant));
        $this->assertFalse($this->access->capabilities($this->admin, $this->tenant)['transfer']);
    }

    public function test_disabled_or_api_only_account_has_no_capabilities(): void
    {
        foreach ([['active' => false], ['active' => true, 'api_only' => true]] as $values) {
            DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update($values);
            $this->assertNotContains(true, $this->access->capabilities($this->admin, $this->tenant));
        }
    }

    public function test_effective_sport_role_is_consulted_without_granting_global_inventory_rights(): void
    {
        DB::connection('clubunio')->table('clubora.tenant_accounts')->where('id', 1)->update(['role' => 'trainer']);
        // Keycloak only recomputes sport roles, never downgrades a stored administrator.
        // Substitute this permission helper only; the actual Access implementation must consult it.
        $roles = \Mockery::mock(new \App\ClubUnio\Services\KeycloakSportRole);
        $roles->shouldReceive('effective')->once()->withArgs(fn ($actor, $tenant, $membership) =>
            $actor->id === 1 && $tenant->id === 71 && $membership->role === 'trainer')
            ->andReturn((object) ['tenant_id' => 71, 'account_id' => 1, 'role' => 'member', 'portal_enabled' => true, 'access_profile_id' => null]);
        $this->instance(\App\ClubUnio\Services\KeycloakSportRole::class, $roles);
        $this->assertNotContains(true, $this->access->capabilities($this->admin, $this->tenant, scoped: false));
    }

    public function test_personal_view_is_allowed_without_global_or_other_member_access(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.tenant_accounts')->where('id', 1)->update(['role' => 'member']);
        $db->table('clubora.members')->insert([
            ['id' => 31, 'tenant_id' => 71, 'birth_date' => '1990-01-01'],
            ['id' => 32, 'tenant_id' => 71, 'birth_date' => '1990-01-01'],
        ]);
        $db->table('clubora.account_member_links')->insert(['tenant_id' => 71, 'account_id' => 1, 'member_id' => 31,
            'kind' => 'self', 'state' => 'approved', 'source' => 'synthetic']);
        $db->table('clubora.inventory_locations')->insert([
            ['id' => 11, 'tenant_id' => 71, 'kind' => 'member', 'member_id' => 31],
            ['id' => 12, 'tenant_id' => 71, 'kind' => 'member', 'member_id' => 32],
        ]);
        // PostgreSQL age expressions are outside this SQLite boundary fixture; no parent authority is granted.
        $parents = \Mockery::mock(new \App\ClubUnio\Services\ParentAccessPolicy);
        $parents->shouldReceive('scope')->andReturnUsing(fn ($query) => $query->whereRaw('1=0'));
        $this->instance(\App\ClubUnio\Services\ParentAccessPolicy::class, $parents);
        $caps = $this->access->capabilities($this->admin, $this->tenant);
        $this->assertTrue($caps['view']);
        foreach (['chief', 'manage', 'transfer', 'inventory', 'dispose', 'season_close'] as $right) $this->assertFalse($caps[$right]);
        $this->assertNotContains(true, $this->access->capabilities($this->admin, $this->tenant, scoped: false));
        $this->assertSame([11], $this->access->locationIds($this->admin, $this->tenant));
        $this->assertSame([], $this->access->locationIds($this->admin, $this->tenant, write: true));
    }

    public function test_impersonation_never_grants_material_writes(): void
    {
        request()->attributes->set('clubunio_impersonation', (object) ['tenant_id' => 71, 'target_id' => 1]);
        $capabilities = $this->access->capabilities($this->admin, $this->tenant);
        $this->assertTrue($capabilities['view']);
        foreach (['chief', 'manage', 'transfer', 'inventory', 'dispose', 'season_close'] as $key) $this->assertFalse($capabilities[$key]);
    }

    public function test_profile_from_foreign_tenant_cannot_grant_material_rights(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.access_profiles')->insert(['id' => 3, 'tenant_id' => 72, 'active' => true,
            'permissions' => json_encode(['material_inventory.view', 'material_inventory.manage', 'material_inventory.dispose'])]);
        $db->table('clubora.tenant_accounts')->where('id', 1)->update(['role' => 'profile', 'access_profile_id' => 3]);
        $this->assertNotContains(true, $this->access->capabilities($this->admin, $this->tenant));
    }

    public function test_profile_revocation_is_observed_without_recreating_actor(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.access_profiles')->insert(['id' => 3, 'tenant_id' => 71, 'active' => true,
            'permissions' => json_encode(['material_inventory.view', 'material_inventory.manage', 'material_inventory.dispose'])]);
        $db->table('clubora.tenant_accounts')->where('id', 1)->update(['role' => 'profile', 'access_profile_id' => 3]);
        $this->assertTrue($this->access->capabilities($this->admin, $this->tenant)['dispose']);
        $db->table('clubora.access_profiles')->where('id', 3)->update(['active' => false]);
        $this->assertNotContains(true, $this->access->capabilities($this->admin, $this->tenant));
    }

    public function test_legacy_guard_is_scoped_to_migrated_enabled_tenant(): void
    {
        $this->assertTrue($this->access->ready());
        $this->access->guardLegacy(Tenant::findOrFail(72));
        $this->expectException(HttpException::class);
        try {
            $this->access->guardLegacy($this->tenant);
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_turning_off_mobile_module_does_not_reopen_legacy_writes(): void
    {
        DB::connection('clubunio')->table('clubora.mobile_module_options')->where('tenant_id', 71)->update(['active' => false]);
        $this->assertTrue($this->access->enabled($this->tenant));
        $this->expectException(HttpException::class);
        try {
            $this->access->guardLegacy($this->tenant);
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_legacy_team_material_entry_point_cannot_open_an_independent_stock_ledger(): void
    {
        $this->expectException(HttpException::class);
        try {
            app(\App\ClubUnio\Services\TeamMaterialService::class)->save($this->admin, $this->tenant, 11, null, ['revision' => 0]);
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_manual_receipt_creation_cannot_bypass_the_unified_movement(): void
    {
        $this->expectException(HttpException::class);
        try {
            app(\App\ClubUnio\Services\MaterialReceiptService::class)->save($this->admin, $this->tenant, null, [
                'revision' => 0, 'member_id' => 3, 'title' => 'Synthetic bypass', 'handover_on' => '2026-12-01',
                'items' => [['description' => 'Synthetic kit', 'quantity' => 1]],
            ]);
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            throw $error;
        }
    }

    public function test_native_gate_accepts_only_exact_runtime_identity(): void
    {
        require_once base_path('tools/material-inventory-native-qa.php');
        foreach (['dev' => 'https://dev.clubunio.ch', 'stage' => 'https://stage.clubunio.com'] as $target => $url) {
            \MaterialInventoryNativeQa::assertTarget($target, 'pgsql', 'clubunio_'.$target, 'clubunio_'.$target.'_app', 'clubunio.tenants', $url);
            $this->addToAssertionCount(1);
        }
    }

    #[DataProvider('rejectedNativeIdentities')]
    public function test_native_gate_rejects_unsafe_targets(array $identity): void
    {
        require_once base_path('tools/material-inventory-native-qa.php');
        $this->expectException(\LogicException::class);
        \MaterialInventoryNativeQa::assertTarget(...$identity);
    }

    public static function rejectedNativeIdentities(): array
    {
        $valid = ['dev', 'pgsql', 'clubunio_dev', 'clubunio_dev_app', 'clubunio.tenants', 'https://dev.clubunio.ch'];
        $cases = [];
        foreach ([0 => ['prod', 'DEV', ''], 1 => ['sqlite'], 2 => ['clubunio_prod', 'clubunio_stage'],
            3 => ['postgres', 'userunio', 'clubunio_stage_app'], 4 => ['clubora.tenants', 'public.tenants'],
            5 => ['https://clubunio.com', 'https://stage.clubunio.com', 'https://dev.clubunio.ch.evil.invalid']] as $position => $values) {
            foreach ($values as $value) {
                $candidate = $valid;
                $candidate[$position] = $value;
                $cases[] = [$candidate];
            }
        }
        return $cases;
    }
    public function test_production_qa_requires_explicit_review_and_exact_identity(): void
    {
        require_once base_path('tools/material-inventory-native-qa.php');
        \MaterialInventoryNativeQa::assertTarget('prod', 'pgsql', 'clubunio_prod', 'clubunio_prod_app', 'clubunio.tenants', 'https://app.clubunio.com', true);
        $this->expectException(\LogicException::class);
        \MaterialInventoryNativeQa::assertTarget('prod', 'pgsql', 'clubunio_prod', 'clubunio_prod_app', 'clubunio.tenants', 'https://stage.clubunio.com', true);
    }
}
