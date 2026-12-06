<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{TeamOrderSettings, TeamPresentationOrder};
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TeamPresentationOrderTest extends TestCase
{
    private Tenant $tenant;
    private Account $actor;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'], 'cache.default' => 'array']);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts(id integer primary key,active integer,api_only integer);
CREATE TABLE clubora.tenants(id integer primary key,name text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.teams(id integer primary key,tenant_id integer,name text,active integer);
CREATE TABLE clubora.tenant_settings(id integer primary key,tenant_id integer,area text,key text,label text,value_type text,enabled integer,is_secret integer,encrypted_value text,created_at text,updated_at text);
CREATE TABLE clubora.setting_changes(id integer primary key,tenant_id integer,setting_id integer,actor_id integer);
SQL);
        $db->table('clubora.accounts')->insert(['id' => 1, 'active' => 1, 'api_only' => 0]);
        $db->table('clubora.tenants')->insert([['id' => 4, 'name' => 'Synthetic'], ['id' => 5, 'name' => 'Other']]);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 4, 'account_id' => 1, 'role' => 'admin']);
        foreach (['Verwaltung', 'FF-11', 'D7b', '1te Mannschaft', 'D7a', 'FF-14', 'Senioren 50+', 'Ba-Junioren'] as $index => $name) {
            $db->table('clubora.teams')->insert(['id' => $index + 1, 'tenant_id' => 4, 'name' => $name, 'active' => 1]);
        }
        $db->table('clubora.teams')->insert(['id' => 99, 'tenant_id' => 5, 'name' => 'Foreign', 'active' => 1]);
        $this->tenant = Tenant::findOrFail(4); $this->actor = Account::findOrFail(1);
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    public function test_staff_priority_uses_semantic_role_and_preserves_authorization_metadata(): void
    {
        $rows = [];
        foreach (['ASSISTANT_TRAINER', 'MEDIC', 'TRAINER'] as $index => $code) {
            $rows[] = ['TeamStaffID' => $index + 1, 'IsTrainer' => $code !== 'MEDIC',
                'StaffDisplayPriority' => TeamPresentationOrder::staffPriority((object) ['code' => $code])];
        }
        usort($rows, [TeamPresentationOrder::class, 'compareStaff']);
        $this->assertSame([3, 1, 2], array_column($rows, 'TeamStaffID'));
        $this->assertTrue($rows[1]['IsTrainer']);
        $this->assertSame(1, TeamPresentationOrder::staffPriority((object) ['name' => 'Assistentstrainer']));
        $this->assertSame(2, TeamPresentationOrder::staffPriority((object) ['code' => 'GOALKEEPER', 'name' => 'Goalie-Trainer']));
        $this->assertLessThan(0, TeamPresentationOrder::compareStaff(['Nachname' => 'Alpha'], ['Nachname' => 'Zulu']));
    }

    public function test_automatic_order_and_manual_order_are_tenant_scoped_with_audited_reset(): void
    {
        $settings = app(TeamOrderSettings::class);
        $snapshot = $settings->snapshot($this->tenant);
        $this->assertSame([4, 8, 6, 5, 3, 2, 7, 1], array_column($snapshot['teams'], 'id'));
        $ids = array_reverse(array_column($snapshot['teams'], 'id'));
        $settings->save($this->actor, $this->tenant, ['version' => $snapshot['version'], 'automatic' => false, 'ids' => $ids]);
        $this->assertSame($ids, array_column($settings->snapshot($this->tenant)['teams'], 'id'));
        $this->assertSame(array_flip($ids), $settings->positions($this->tenant));
        $this->assertSame([], $settings->positions(Tenant::findOrFail(5)));
        $stored = DB::connection('clubunio')->table('clubora.tenant_settings')->first();
        $this->assertSame($ids, json_decode(Crypt::decryptString($stored->encrypted_value), true));
        $snapshot = $settings->snapshot($this->tenant);
        $settings->save($this->actor, $this->tenant, ['version' => $snapshot['version'], 'automatic' => false, 'ids' => $ids]);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.setting_changes')->count());
        $settings->save($this->actor, $this->tenant, ['version' => $snapshot['version'], 'automatic' => true, 'ids' => []]);
        $this->assertTrue($settings->snapshot($this->tenant)['automatic']);
        $this->assertSame(2, DB::connection('clubunio')->table('clubora.setting_changes')->count());
    }

    public function test_only_fresh_admin_or_office_memberships_can_manage_order(): void
    {
        foreach (['admin' => true, 'office' => true, 'trainer' => false, 'technical_lead' => false, 'member' => false, 'profile' => false] as $role => $allowed) {
            DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role' => $role]);
            $this->assertSame($allowed, app(TeamOrderSettings::class)->canManage($this->actor, $this->tenant), $role);
        }
        DB::connection('clubunio')->table('clubora.tenant_accounts')->update(['role' => 'admin']);
        DB::connection('clubunio')->table('clubora.accounts')->update(['api_only' => 1]);
        $this->assertFalse(app(TeamOrderSettings::class)->canManage($this->actor, $this->tenant));
        DB::connection('clubunio')->table('clubora.accounts')->update(['api_only' => 0, 'active' => 0]);
        $this->assertFalse(app(TeamOrderSettings::class)->canManage($this->actor, $this->tenant));
    }

    public function test_invalid_or_foreign_or_incomplete_order_never_writes(): void
    {
        $settings = app(TeamOrderSettings::class);
        $version = $settings->snapshot($this->tenant)['version'];
        foreach ([[1, 1], [99], range(1, 7)] as $ids) {
            try { $settings->save($this->actor, $this->tenant, ['version' => $version, 'automatic' => false, 'ids' => $ids]); $this->fail('Invalid order accepted'); }
            catch (ValidationException) { $this->assertSame(0, DB::connection('clubunio')->table('clubora.tenant_settings')->count()); }
        }
    }

    public function test_concurrent_new_team_requires_reloading_and_new_teams_append_after_manual_order(): void
    {
        $settings = app(TeamOrderSettings::class);
        $snapshot = $settings->snapshot($this->tenant);
        $ids = array_column($snapshot['teams'], 'id');
        $settings->save($this->actor, $this->tenant, ['version' => $snapshot['version'], 'automatic' => false, 'ids' => $ids]);
        $snapshot = $settings->snapshot($this->tenant);
        DB::connection('clubunio')->table('clubora.teams')->insert(['id' => 10, 'tenant_id' => 4, 'name' => '2te Mannschaft', 'active' => 1]);
        $this->assertSame([...$ids, 10], array_column($settings->snapshot($this->tenant)['teams'], 'id'));
        try { $settings->save($this->actor, $this->tenant, ['version' => $snapshot['version'], 'automatic' => true, 'ids' => []]); $this->fail('Stale order accepted'); }
        catch (HttpException $e) { $this->assertSame(409, $e->getStatusCode()); }
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.setting_changes')->count());
    }

    public function test_generic_settings_editor_cannot_bypass_order_validation(): void
    {
        $settings = app(TeamOrderSettings::class);
        $snapshot = $settings->snapshot($this->tenant);
        $settings->save($this->actor, $this->tenant, ['version' => $snapshot['version'], 'automatic' => false,
            'ids' => array_column($snapshot['teams'], 'id')]);
        $id = DB::connection('clubunio')->table('clubora.tenant_settings')->value('id');
        try { app(\App\ClubUnio\Services\SettingsService::class)->update($this->actor, $this->tenant, $id, '[99]'); $this->fail('Generic update accepted'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.setting_changes')->count());
    }

    public function test_backend_order_action_builds_a_translated_reorderable_form(): void
    {
        foreach (['de' => 'Teamreihenfolge in der App', 'en' => 'Team order in the app'] as $locale => $label) {
            app()->setLocale($locale);
            $action = \App\ClubUnio\Resources\TeamOrderAction::make();
            $this->assertSame($label, $action->getLabel());
            $component = new class extends \Livewire\Component implements \Filament\Schemas\Contracts\HasSchemas {
                use \Filament\Schemas\Concerns\InteractsWithSchemas;
            };
            $schema = $action->getSchema(\Filament\Schemas\Schema::make($component));
            $this->assertCount(3, $schema->getComponents(withHidden: true));
        }
    }

    public function test_summary_metadata_keeps_stable_paging_and_does_not_fetch_rosters(): void
    {
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.seasons(id integer primary key,tenant_id integer,legacy_id integer,name text,active integer,starts_on text,ends_on text);
CREATE TABLE clubora.team_seasons(id integer primary key,tenant_id integer,team_id integer,season_id integer,label text,active integer);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer);
CREATE TABLE clubora.team_staff(tenant_id integer,team_season_id integer,member_id integer,active integer);
CREATE TABLE clubora.team_players(tenant_id integer,team_season_id integer,member_id integer,active integer);
SQL);
        $db->table('clubora.seasons')->insert(['id' => 10, 'tenant_id' => 4, 'name' => 'Current', 'active' => 1]);
        $db->table('clubora.tenant_settings')->insert(['tenant_id' => 4, 'area' => 'general', 'key' => 'SaisonID', 'encrypted_value' => Crypt::encryptString('10')]);
        foreach ([1, 4] as $id) $db->table('clubora.team_seasons')->insert(['id' => $id * 10, 'tenant_id' => 4, 'team_id' => $id, 'season_id' => 10, 'label' => 'Team '.$id, 'active' => 1]);
        $db->table('clubora.members')->insert(['id' => 11, 'tenant_id' => 4]);
        $db->table('clubora.team_players')->insert(['tenant_id' => 4, 'team_season_id' => 40, 'member_id' => 11, 'active' => 1]);
        // Represented-member policy is independently covered by parent access tests;
        // this fixture checks the actual summary query/DTO using its scoped builder.
        $this->app->instance(\App\ClubUnio\Services\MemberAccessService::class, new class extends \App\ClubUnio\Services\MemberAccessService {
            public function canEnter(Account $actor, Tenant $tenant): bool { return true; }
            public function represented(Account $actor, Tenant $tenant, bool $ownOnly = false, string $right = 'legacy'): \Illuminate\Database\Eloquent\Builder
            { return \App\ClubUnio\Models\Member::withoutGlobalScopes()->where('tenant_id', $tenant->id); }
        });
        $queries = []; $db->listen(function ($query) use (&$queries) { $queries[] = $query->sql; });
        $data = app(\App\ClubUnio\Mobile\MobileTeamsData::class);
        $first = $data->summaries(\Illuminate\Http\Request::create('/teams', 'GET', ['recperpage' => 1]), $this->actor, $this->tenant);
        $second = $data->summaries(\Illuminate\Http\Request::create('/teams', 'GET', ['start' => 1, 'recperpage' => 1]), $this->actor, $this->tenant);
        $this->assertSame(2, $first['totalRecordCount']);
        $this->assertSame(10, $first['Teams'][0]['TeamSaisonID']);
        $this->assertFalse($first['Teams'][0]['IsOwnTeam']);
        $this->assertSame(40, $second['Teams'][0]['TeamSaisonID']);
        $this->assertTrue($second['Teams'][0]['IsOwnTeam']);
        $this->assertGreaterThan($second['Teams'][0]['DisplayOrder'], $first['Teams'][0]['DisplayOrder']);
        $this->assertFalse((bool) array_filter($queries, fn ($sql) => str_contains($sql, 'select * from "clubora"."team_players"') || str_contains($sql, 'select * from "clubora"."team_staff"')));
    }
}
