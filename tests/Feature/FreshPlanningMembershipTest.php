<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\MobileSeasonScope;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\KeycloakSportRole;
use App\ClubUnio\Services\MemberAccessService;
use App\ClubUnio\Services\OwnerSupport;
use App\ClubUnio\Services\ParentAccessPolicy;
use App\ClubUnio\Services\PortalReadContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FreshPlanningMembershipTest extends TestCase
{
    private $db;

    private Account $actor;

    private Tenant $tenant;

    private Tenant $otherTenant;

    private MemberAccessService $access;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32)),
            'database.default' => 'clubunio',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-verein-oidc.invites_enabled' => true,
            'clubunio-verein-oidc.issuer' => 'https://issuer.example.invalid/realms/synthetic']);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        self::assertSame('sqlite', $this->db->getDriverName());
        self::assertSame(':memory:', $this->db->getDatabaseName());
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts (id integer PRIMARY KEY, active boolean, api_only boolean);
CREATE TABLE clubora.tenants (id integer PRIMARY KEY, slug text, name text);
CREATE TABLE clubora.tenant_accounts (tenant_id integer, account_id integer, role text, portal_enabled boolean, access_profile_id integer, PRIMARY KEY (tenant_id,account_id));
CREATE TABLE clubora.keycloak_account_links (id integer PRIMARY KEY, account_id integer, issuer text, subject text);
CREATE TABLE clubora.tenant_settings (tenant_id integer, area text, key text, encrypted_value text);
CREATE TABLE clubora.seasons (id integer PRIMARY KEY, tenant_id integer, legacy_id integer, name text, active boolean, starts_on text, ends_on text);
CREATE TABLE clubora.members (id integer PRIMARY KEY, tenant_id integer, status_id integer, archived_at text, exit_date text);
CREATE TABLE clubora.member_statuses (id integer PRIMARY KEY, tenant_id integer, active boolean, ends_membership boolean);
CREATE TABLE clubora.account_member_links (id integer PRIMARY KEY, tenant_id integer, account_id integer, member_id integer, kind text, state text);
CREATE TABLE clubora.teams (id integer PRIMARY KEY, tenant_id integer, active boolean);
CREATE TABLE clubora.team_seasons (id integer PRIMARY KEY, tenant_id integer, team_id integer, season_id integer, active boolean);
CREATE TABLE clubora.staff_functions (id integer PRIMARY KEY, tenant_id integer, active boolean, code text, name text);
CREATE TABLE clubora.team_staff (id integer PRIMARY KEY, tenant_id integer, member_id integer, team_season_id integer, staff_function_id integer, active boolean);
CREATE TABLE clubora.technical_leads (id integer PRIMARY KEY, tenant_id integer, member_id integer, team_season_id integer, active boolean);
INSERT INTO clubora.accounts VALUES (1,1,0),(2,1,0);
INSERT INTO clubora.tenants VALUES (1,'synthetic-own','Synthetic own'),(2,'synthetic-other','Synthetic other');
INSERT INTO clubora.tenant_accounts VALUES (1,1,'member',1,NULL);
INSERT INTO clubora.seasons VALUES
 (10,1,38,'Current',1,'2026-07-01','2027-06-30'),
 (38,1,37,'Previous',1,'2025-07-01','2026-06-30'),
 (20,2,38,'Foreign current',1,'2026-07-01','2027-06-30');
INSERT INTO clubora.member_statuses VALUES (1,1,1,0),(2,2,1,0);
INSERT INTO clubora.members VALUES (101,1,1,NULL,NULL),(201,2,2,NULL,NULL);
INSERT INTO clubora.account_member_links VALUES (1,1,1,101,'self','approved'),(2,2,2,201,'self','approved');
INSERT INTO clubora.teams VALUES (1,1,1),(2,2,1);
INSERT INTO clubora.team_seasons VALUES (100,1,1,10,1),(101,1,1,38,1),(200,2,2,20,1);
INSERT INTO clubora.staff_functions VALUES (1,1,1,' TRAINER ','Synthetic function'),(2,2,1,'TRAINER','Synthetic foreign function');
SQL);
        foreach ([1, 2] as $tenant) {
            $this->db->table('clubora.tenant_settings')->insert(['tenant_id' => $tenant, 'area' => 'general',
                'key' => 'SaisonID', 'encrypted_value' => Crypt::encryptString('38')]);
        }
        $this->actor = Account::findOrFail(1);
        $this->tenant = Tenant::findOrFail(1);
        $this->otherTenant = Tenant::findOrFail(2);
        $this->access = app(MemberAccessService::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Europe/Zurich'));
        $this->bindPostRequest();
        self::assertFalse(app(OwnerSupport::class)->active());
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function bindPostRequest(): Request
    {
        $request = Request::create('/planning/synthetic-membership', 'POST');
        $this->app->instance('request', $request);

        return $request;
    }

    private function link(int $account = 1, ?string $issuer = null): int
    {
        return $this->db->table('clubora.keycloak_account_links')->insertGetId(['account_id' => $account,
            'issuer' => $issuer ?? config('clubunio-verein-oidc.issuer'), 'subject' => 'synthetic-'.$account]);
    }

    private function staff(array $extra = []): int
    {
        return $this->db->table('clubora.team_staff')->insertGetId($extra + ['tenant_id' => 1, 'member_id' => 101,
            'team_season_id' => 100, 'staff_function_id' => 1, 'active' => true]);
    }

    private function lead(array $extra = []): int
    {
        return $this->db->table('clubora.technical_leads')->insertGetId($extra + ['tenant_id' => 1, 'member_id' => 101,
            'team_season_id' => 100, 'active' => true]);
    }

    private function baseRole(string $role): void
    {
        $this->db->table('clubora.tenant_accounts')->where('tenant_id', 1)->where('account_id', 1)->update(['role' => $role]);
    }

    /** Only the membership call is measured; all fixture and season reads stay outside the budget. */
    private function expectRole(?string $role, ?int $queryCount = null, ?Tenant $tenant = null): ?object
    {
        $tenant ??= $this->tenant;
        $stored = $this->db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', 1)->first();
        if ($queryCount !== null) {
            app(MobileSeasonScope::class)->current($tenant);
            $this->db->flushQueryLog();
            $this->db->enableQueryLog();
        }
        try {
            $actual = $this->access->membership($this->actor, $tenant);
        } finally {
            if ($queryCount !== null) {
                $queries = $this->db->getQueryLog();
                $this->db->disableQueryLog();
                $this->db->flushQueryLog();
            }
        }
        if ($queryCount !== null) {
            self::assertCount($queryCount, $queries);
            foreach ($queries as $query) {
                self::assertMatchesRegularExpression('/^select\s/i', $query['query']);
            }
            if ($queryCount === 2) {
                self::assertStringContainsString('case when exists(', strtolower($queries[1]['query']));
            }
        }
        if ($role === null) {
            self::assertNull($actual);
        } else {
            self::assertNotNull($actual);
            self::assertNotNull($stored);
            $stored->role = $role;
            self::assertSame((array) $stored, (array) $actual);
            self::assertSame(['tenant_id', 'account_id', 'role', 'portal_enabled', 'access_profile_id'], array_keys((array) $actual));
            self::assertObjectNotHasProperty('clubunio_oidc_linked', $actual);
        }

        return $actual;
    }

    public function test_database_account_state_and_membership_revocation_override_a_stale_actor(): void
    {
        $this->expectRole('member', 1);
        $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
        self::assertTrue($this->actor->active);
        $this->expectRole(null, 1);
        $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => true]);
        $this->actor->active = false;
        $this->expectRole('member', 1);
        $this->actor->active = true;
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->delete();
        $this->expectRole(null, 1);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 1,
            'role' => 'office', 'portal_enabled' => false, 'access_profile_id' => 41]);
        $this->expectRole('office', 1);
    }

    public function test_no_membership_or_assignment_leaks_across_tenants_or_accounts(): void
    {
        $this->link(2);
        $this->baseRole('technical_lead');
        $this->expectRole('technical_lead', 1);
        $this->expectRole(null, 1, $this->otherTenant);
        $this->link();
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 2, 'account_id' => 1,
            'role' => 'trainer', 'portal_enabled' => true]);
        $this->staff(['tenant_id' => 2, 'member_id' => 201, 'team_season_id' => 200, 'staff_function_id' => 2]);
        $this->lead(['tenant_id' => 2, 'member_id' => 201, 'team_season_id' => 200]);
        $this->expectRole('member', 2, $this->otherTenant);
        $this->staff(['member_id' => 201]);
        $this->staff(['tenant_id' => 2]);
        $this->staff(['team_season_id' => 200]);
        $this->staff(['staff_function_id' => 2]);
        $this->lead(['tenant_id' => 2]);
        $this->lead(['member_id' => 201]);
        $this->expectRole('member', 2);
        $this->db->table('clubora.account_member_links')->insert(['tenant_id' => 1, 'account_id' => 2,
            'member_id' => 101, 'kind' => 'self', 'state' => 'approved']);
        $this->expectRole('member', 2);
    }

    public function test_profile_and_broad_base_roles_keep_all_membership_fields_even_for_api_only_accounts(): void
    {
        $this->link();
        $this->staff();
        $this->lead();
        foreach ([false, true] as $apiOnly) {
            $this->db->table('clubora.accounts')->where('id', 1)->update(['api_only' => $apiOnly]);
            foreach (['admin', 'office', 'profile'] as $role) {
                $this->baseRole($role);
                $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['portal_enabled' => false, 'access_profile_id' => 41]);
                $result = $this->expectRole($role, 1);
                self::assertSame((array) $result, (array) app(KeycloakSportRole::class)->effective($this->actor, $this->tenant, $result));
            }
            $this->baseRole('member');
            $result = $this->expectRole('technical_lead', 2);
            self::assertSame((array) $result, (array) app(KeycloakSportRole::class)->effective($this->actor, $this->tenant, $result));
        }
        // This function returns membership facts, not a new portal/API-entry authorization.
        self::assertFalse($this->actor->api_only);
    }

    public function test_invites_off_does_not_require_an_issuer_table_or_rewrite_stored_sport_roles(): void
    {
        config(['clubunio-verein-oidc.invites_enabled' => false]);
        $this->db->statement('DROP TABLE clubora.keycloak_account_links');
        foreach (['member', 'trainer', 'technical_lead'] as $role) {
            $this->baseRole($role);
            $result = $this->expectRole($role, 1);
            self::assertSame((array) $result, (array) app(KeycloakSportRole::class)->effective($this->actor, $this->tenant, $result));
        }
    }

    public function test_issuer_link_changes_are_seen_on_each_call_and_wrong_issuer_keeps_base_role(): void
    {
        $this->baseRole('technical_lead');
        $this->staff();
        $id = $this->link(1, 'https://wrong-issuer.example.invalid');
        $this->expectRole('technical_lead', 1);
        $this->db->table('clubora.keycloak_account_links')->where('id', $id)->update(['issuer' => config('clubunio-verein-oidc.issuer')]);
        $this->expectRole('trainer', 2);
        $this->db->table('clubora.keycloak_account_links')->where('id', $id)->delete();
        $this->expectRole('technical_lead', 1);
    }

    public function test_trainer_requires_current_active_assignment_team_and_qualified_active_function(): void
    {
        $this->link();
        $staff = $this->staff();
        self::assertSame(10, app(MobileSeasonScope::class)->current($this->tenant)->id);
        $this->expectRole('trainer', 2);
        foreach ([['team_staff', $staff], ['team_seasons', 100], ['teams', 1], ['staff_functions', 1]] as [$table, $id]) {
            $this->db->table('clubora.'.$table)->where('id', $id)->update(['active' => false]);
            $this->expectRole('member', 2);
            $this->db->table('clubora.'.$table)->where('id', $id)->update(['active' => true]);
            $this->expectRole('trainer', 2);
        }
        $this->db->table('clubora.team_staff')->where('id', $staff)->update(['team_season_id' => 101]);
        $this->expectRole('member', 2);
        $this->db->table('clubora.team_staff')->where('id', $staff)->update(['team_season_id' => 100]);
        $this->db->table('clubora.staff_functions')->where('id', 1)->update(['code' => 'OTHER', 'name' => 'Not a trainer']);
        $this->expectRole('member', 2);
        foreach ([' trainer ', ' assistant_trainer ', ' trainer_assistant '] as $code) {
            $this->db->table('clubora.staff_functions')->where('id', 1)->update(['code' => $code]);
            $this->expectRole('trainer', 2);
        }
        foreach ([' Trainer ', ' Assistenztrainer '] as $name) {
            $this->db->table('clubora.staff_functions')->where('id', 1)->update(['code' => 'OTHER', 'name' => $name]);
            $this->expectRole('trainer', 2);
        }
    }

    public function test_technical_lead_has_priority_but_inactive_or_old_lead_assignments_do_not(): void
    {
        $this->link();
        $this->staff();
        $lead = $this->lead();
        $this->expectRole('technical_lead', 2);
        $this->db->table('clubora.technical_leads')->where('id', $lead)->update(['active' => false]);
        $this->expectRole('trainer', 2);
        $this->db->table('clubora.technical_leads')->where('id', $lead)->update(['active' => true, 'team_season_id' => 101]);
        $this->expectRole('trainer', 2);
        $this->db->table('clubora.technical_leads')->where('id', $lead)->update(['team_season_id' => 100]);
        $this->db->table('clubora.staff_functions')->where('id', 1)->update(['active' => false]);
        $this->expectRole('technical_lead', 2);
        $this->db->table('clubora.technical_leads')->where('id', $lead)->delete();
        $this->expectRole('member', 2);
    }

    public function test_self_link_member_status_archive_and_exit_changes_are_fresh_within_one_post(): void
    {
        $this->link();
        $this->staff();
        $request = request();
        $request->attributes->set(PortalReadContext::class.':1:membership:1', (object) ['role' => 'admin']);
        $this->expectRole('trainer', 2);
        foreach ([['state' => 'revoked'], ['state' => 'pending'], ['kind' => 'parent']] as $change) {
            $this->db->table('clubora.account_member_links')->where('id', 1)->update($change);
            $this->expectRole('member', 2);
            $this->db->table('clubora.account_member_links')->where('id', 1)->update(['kind' => 'self', 'state' => 'approved']);
            $this->expectRole('trainer', 2);
        }
        $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => true]);
        $this->expectRole('member', 2);
        $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => false]);
        $this->expectRole('trainer', 2);
        foreach ([['archived_at' => '2026-12-01 08:00:00'], ['exit_date' => '2026-12-01'], ['exit_date' => '2026-11-30']] as $change) {
            $this->db->table('clubora.members')->where('id', 101)->update($change);
            $this->expectRole('member', 2);
            $this->db->table('clubora.members')->where('id', 101)->update(['archived_at' => null, 'exit_date' => null]);
            $this->expectRole('trainer', 2);
        }
        $this->db->table('clubora.members')->where('id', 101)->update(['exit_date' => '2026-12-02']);
        $this->expectRole('trainer', 2);
        $this->db->table('clubora.account_member_links')->where('id', 1)->delete();
        $this->expectRole('member', 2);
        self::assertSame($request, request());
        self::assertTrue(request()->isMethod('POST'));
    }

    public function test_function_assignment_and_base_role_removals_are_not_cached_between_post_calls(): void
    {
        $this->link();
        $staff = $this->staff();
        $this->expectRole('trainer', 2);
        $function = $this->db->table('clubora.staff_functions')->where('id', 1)->first();
        $this->db->table('clubora.staff_functions')->where('id', 1)->delete();
        $this->expectRole('member', 2);
        $this->db->table('clubora.staff_functions')->insert((array) $function);
        $this->expectRole('trainer', 2);
        $assignment = $this->db->table('clubora.team_staff')->where('id', $staff)->first();
        $this->db->table('clubora.team_staff')->where('id', $staff)->delete();
        $this->expectRole('member', 2);
        $this->db->table('clubora.team_staff')->insert((array) $assignment);
        $this->expectRole('trainer', 2);
        foreach (['profile', 'office', 'admin'] as $role) {
            $this->baseRole($role);
            $this->expectRole($role, 1);
        }
        foreach (['member', 'trainer', 'technical_lead'] as $role) {
            $this->baseRole($role);
            $this->expectRole('trainer', 2);
        }
    }

    public function test_encrypted_current_season_is_reloaded_for_the_next_post_and_missing_config_stays_closed(): void
    {
        $this->link();
        $this->staff(['team_season_id' => 101]);
        $this->expectRole('member', 2);
        $this->db->table('clubora.tenant_settings')->where('tenant_id', 1)->update(['encrypted_value' => Crypt::encryptString('37')]);
        $this->bindPostRequest();
        self::assertSame(38, app(MobileSeasonScope::class)->current($this->tenant)->id);
        $this->expectRole('trainer', 2);
        $this->db->table('clubora.tenant_settings')->where('tenant_id', 1)->delete();
        $this->bindPostRequest();
        $this->expectRole('member', 2);
    }

    public function test_direct_fresh_membership_and_public_effective_keep_the_same_role_policy_and_public_fields(): void
    {
        $this->link();
        $this->staff();
        $stored = $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->first();
        $before = (array) $stored;
        $roles = app(KeycloakSportRole::class);
        foreach (['trainer', 'technical_lead', 'member'] as $expected) {
            if ($expected === 'technical_lead') {
                $this->lead();
            }
            if ($expected === 'member') {
                $this->db->table('clubora.team_staff')->delete();
                $this->db->table('clubora.technical_leads')->delete();
            }
            $effective = $roles->effective($this->actor, $this->tenant, $stored);
            $fresh = $roles->freshMembership($this->actor, $this->tenant);
            self::assertSame($expected, $fresh->role);
            self::assertSame((array) $effective, (array) $fresh);
            self::assertSame($before, (array) $stored);
            self::assertObjectNotHasProperty('clubunio_oidc_linked', $fresh);
        }
    }

    private function personalSelfQuery(bool $signers, ?Tenant $tenant = null)
    {
        $this->closeParentBranch();

        return $signers ? $this->access->documentSigners($this->actor, $tenant ?? $this->tenant)
            : $this->access->represented($this->actor, $tenant ?? $this->tenant, true);
    }

    private function closeParentBranch(): void
    {
        // Isolate self-link authorization; real canonical-parent privacy is covered separately.
        app()->instance(ParentAccessPolicy::class, new class
        {
            public function scopeDocumentSigning($query, string $link, string $member): void
            {
                $query->whereRaw('1=0');
            }

            public function scope($query, string $link, string $member, string $right = 'legacy', bool $documentSigning = false): void
            {
                $query->whereRaw('1=0');
            }
        });
    }

    private function expectPersonalIds($query, array $ids): void
    {
        $this->db->flushQueryLog();
        $this->db->enableQueryLog();
        try {
            $actual = $query->orderBy('clubora.members.id')->pluck('clubora.members.id')->all();
        } finally {
            $queries = $this->db->getQueryLog();
            $this->db->disableQueryLog();
            $this->db->flushQueryLog();
        }
        self::assertSame($ids, $actual);
        self::assertCount(1, $queries);
        self::assertStringContainsString('personal_membership', $queries[0]['query']);
        self::assertStringContainsString('personal_account', $queries[0]['query']);
    }

    public function test_personal_self_queries_defer_the_fresh_active_account_gate_until_sql_execution(): void
    {
        foreach ([false, true] as $signers) {
            $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => true]);
            $this->db->flushQueryLog();
            $this->db->enableQueryLog();
            $query = $this->personalSelfQuery($signers);
            self::assertCount(0, $this->db->getQueryLog());
            $this->db->disableQueryLog();
            $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
            self::assertTrue($this->actor->active);
            $this->expectPersonalIds($query, []);
            $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => true]);
            $this->expectPersonalIds($query, [101]);
        }
    }

    public function test_built_personal_self_queries_observe_profile_switch_and_deleted_membership_immediately(): void
    {
        $this->link();
        $this->staff();
        foreach ([false, true] as $signers) {
            $query = $this->personalSelfQuery($signers);
            $this->expectPersonalIds($query, [101]);
            $this->baseRole('profile');
            $this->expectPersonalIds($query, []);
            $this->baseRole('member');
            $this->expectPersonalIds($query, [101]);
            $membership = $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->first();
            $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->delete();
            $this->expectPersonalIds($query, []);
            $this->db->table('clubora.tenant_accounts')->insert((array) $membership);
            $this->expectPersonalIds($query, [101]);
        }
    }

    public function test_personal_self_queries_never_use_foreign_tenant_membership_or_other_account_links(): void
    {
        $this->db->table('clubora.account_member_links')->insert(['tenant_id' => 1, 'account_id' => 1,
            'member_id' => 201, 'kind' => 'self', 'state' => 'approved']);
        foreach ([false, true] as $signers) {
            $this->expectPersonalIds($this->personalSelfQuery($signers), [101]);
            $this->expectPersonalIds($this->personalSelfQuery($signers, $this->otherTenant), []);
        }
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 2, 'account_id' => 1,
            'role' => 'member', 'portal_enabled' => true]);
        foreach ([false, true] as $signers) {
            $this->expectPersonalIds($this->personalSelfQuery($signers, $this->otherTenant), []);
        }
    }

    public function test_personal_self_queries_keep_approved_link_and_active_member_filters_without_role_reads(): void
    {
        // If personal reads accidentally invoke freshMembership, this missing issuer table exposes it.
        $this->db->statement('DROP TABLE clubora.keycloak_account_links');
        foreach ([false, true] as $signers) {
            $query = $this->personalSelfQuery($signers);
            $this->expectPersonalIds($query, [101]);
            $this->db->table('clubora.account_member_links')->where('id', 1)->update(['state' => 'revoked']);
            $this->expectPersonalIds($query, []);
            $this->db->table('clubora.account_member_links')->where('id', 1)->update(['state' => 'approved']);
            $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => true]);
            $this->expectPersonalIds($query, []);
            $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => false]);
            $this->expectPersonalIds($query, [101]);
        }
    }

    private function expectWriteEnter(bool $expected, ?Tenant $tenant = null): void
    {
        self::assertFalse(request()->isMethod('GET'));
        $this->db->flushQueryLog();
        $this->db->enableQueryLog();
        try {
            $actual = $this->access->canEnter($this->actor, $tenant ?? $this->tenant);
        } finally {
            $queries = $this->db->getQueryLog();
            $this->db->disableQueryLog();
            $this->db->flushQueryLog();
        }
        self::assertSame($expected, $actual);
        self::assertCount(1, $queries);
        self::assertStringContainsString('entry_membership', $queries[0]['query']);
        self::assertStringContainsString('entry_account', $queries[0]['query']);
    }

    public function test_post_entry_matches_the_original_get_gate_for_self_only_role_classes(): void
    {
        $this->closeParentBranch();
        $this->link();
        $this->staff();
        $this->lead();
        $self = (array) $this->db->table('clubora.account_member_links')->where('id', 1)->first();
        $cases = [
            ['profile', true, true, true, false],
            ['member', false, true, true, false],
            ['member', true, false, true, false],
            ['member', true, true, true, true],
            ['member', true, true, false, false],
            ['admin', false, false, true, true],
            ['office', false, false, true, true],
            ['trainer', true, true, true, true],
            ['technical_lead', true, true, true, true],
        ];
        foreach ([false, true] as $invites) {
            config(['clubunio-verein-oidc.invites_enabled' => $invites]);
            foreach ($cases as [$role, $portal, $hasSelf, $active, $expected]) {
                $this->baseRole($role);
                $this->db->table('clubora.tenant_accounts')->where('tenant_id', 1)->where('account_id', 1)->update(['portal_enabled' => $portal]);
                $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => $active]);
                $this->db->table('clubora.account_member_links')->where('id', 1)->delete();
                if ($hasSelf) {
                    $this->db->table('clubora.account_member_links')->insert($self);
                }
                $this->bindPostRequest();
                $this->expectWriteEnter($expected);
                $get = Request::create('/planning/synthetic-membership', 'GET');
                $this->app->instance('request', $get);
                self::assertSame($expected, $this->access->canEnter($this->actor, $this->tenant),
                    'GET/POST disagreement for '.$role.' with invites '.(int) $invites);
            }
        }
        self::assertTrue($this->actor->active);
    }

    public function test_post_entry_revocations_take_effect_each_call_without_a_separate_membership_read(): void
    {
        $this->closeParentBranch();
        $this->link();
        $this->staff();
        $request = request();
        $this->expectWriteEnter(true);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['portal_enabled' => false]);
        $this->expectWriteEnter(false);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['portal_enabled' => true]);
        $this->expectWriteEnter(true);
        $this->baseRole('profile');
        $this->expectWriteEnter(false);
        $this->baseRole('member');
        $this->expectWriteEnter(true);
        $this->db->table('clubora.account_member_links')->where('id', 1)->update(['state' => 'revoked']);
        $this->expectWriteEnter(false);
        $this->db->table('clubora.account_member_links')->where('id', 1)->update(['state' => 'approved']);
        $this->expectWriteEnter(true);
        $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => true]);
        $this->expectWriteEnter(false);
        $this->db->table('clubora.member_statuses')->where('id', 1)->update(['ends_membership' => false]);
        $this->expectWriteEnter(true);
        $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => false]);
        self::assertTrue($this->actor->active);
        $this->expectWriteEnter(false);
        $this->db->table('clubora.accounts')->where('id', 1)->update(['active' => true]);
        $this->expectWriteEnter(true);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->delete();
        $this->expectWriteEnter(false);
        $this->expectWriteEnter(false, $this->otherTenant);
        self::assertSame($request, request());
    }
}
