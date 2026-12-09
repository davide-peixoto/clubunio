<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\{MobileExpenseIndex, MobileExpenseOptions};
use App\ClubUnio\Models\{Account, Expense, Member, Tenant};
use App\ClubUnio\Resources\{ExpenseFields, ExpenseResource};
use App\ClubUnio\Services\{ExpenseFilters, ExpenseService, MemberAccessService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Validator};
use Tests\TestCase;

final class ExpenseFiltersTest extends TestCase
{
    private $db;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-mobile.uploads_enabled' => false]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared('CREATE TABLE clubora.accounts (id integer PRIMARY KEY, active boolean, api_only boolean);
CREATE TABLE clubora.tenants (id integer PRIMARY KEY, name text, slug text);
CREATE TABLE clubora.tenant_accounts (tenant_id integer, account_id integer, role text, access_profile_id integer);
CREATE TABLE clubora.members (id integer PRIMARY KEY, tenant_id integer, first_name text, last_name text, company text);
CREATE TABLE clubora.teams (id integer PRIMARY KEY, tenant_id integer, name text, active boolean, laundry_allowance numeric);
CREATE TABLE clubora.team_seasons (id integer PRIMARY KEY, tenant_id integer, team_id integer, season_id integer, label text, active boolean);
CREATE TABLE clubora.seasons (id integer PRIMARY KEY, tenant_id integer, legacy_id integer, name text, active boolean, starts_on text, ends_on text);
CREATE TABLE clubora.tenant_settings (tenant_id integer, area text, key text, encrypted_value text);
CREATE TABLE clubora.expense_statuses (id integer PRIMARY KEY, tenant_id integer, code text, name text, active boolean);
CREATE TABLE clubora.expenses (id integer PRIMARY KEY, tenant_id integer, member_id integer, team_season_id integer, season_id integer, status_id integer, round_id integer, bank_account_id integer, active boolean, revision integer, notes text);
CREATE TABLE clubora.expense_rounds (id integer PRIMARY KEY, tenant_id integer, code text, name text, active boolean);
CREATE TABLE clubora.expense_types (id integer PRIMARY KEY, tenant_id integer, name text, active boolean, receipt_required boolean, amount_source text);
CREATE TABLE clubora.game_types (id integer PRIMARY KEY, tenant_id integer, code text, name text, active boolean);
CREATE TABLE clubora.banks (id integer PRIMARY KEY, tenant_id integer, name text, active boolean, clearing_number text);
CREATE TABLE clubora.team_staff (id integer PRIMARY KEY, tenant_id integer, team_season_id integer, member_id integer, active boolean);');
        $this->db->table('clubora.tenants')->insert(['id' => 1, 'name' => 'Fixture', 'slug' => 'fixture']);
        $this->tenant = Tenant::findOrFail(1);
        foreach ([1 => 'office', 2 => 'trainer', 3 => 'technical_lead', 4 => 'member'] as $id => $role) {
            $this->db->table('clubora.accounts')->insert(['id' => $id, 'active' => true, 'api_only' => false]);
            $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => $id, 'role' => $role]);
        }
        foreach ([10, 11, 12, 99] as $id) $this->db->table('clubora.members')->insert([
            'id' => $id, 'tenant_id' => $id === 99 ? 2 : 1, 'first_name' => 'Person '.$id, 'last_name' => 'Fixture']);
        foreach ([20, 21, 99] as $id) $this->db->table('clubora.teams')->insert([
            'id' => $id, 'tenant_id' => $id === 99 ? 2 : 1, 'name' => 'Team '.$id, 'active' => true]);
        foreach ([30, 31] as $id) $this->db->table('clubora.seasons')->insert([
            'id' => $id, 'tenant_id' => 1, 'name' => 'Season '.$id, 'active' => true]);
        foreach ([40 => [20, 30], 41 => [21, 30], 42 => [20, 31], 99 => [99, 30]] as $id => [$team, $season]) {
            $this->db->table('clubora.team_seasons')->insert(['id' => $id, 'tenant_id' => $id === 99 ? 2 : 1,
                'team_id' => $team, 'season_id' => $season, 'label' => 'Team season '.$id, 'active' => true]);
        }
        $this->db->table('clubora.tenant_settings')->insert(['tenant_id' => 1, 'area' => 'general', 'key' => 'SaisonID', 'encrypted_value' => Crypt::encryptString('30')]);
        $this->db->table('clubora.team_staff')->insert(['tenant_id' => 1, 'team_season_id' => 40, 'member_id' => 10, 'active' => true]);
        foreach ([50 => 'O', 51 => 'F'] as $id => $code) $this->db->table('clubora.expense_statuses')->insert([
            'id' => $id, 'tenant_id' => 1, 'code' => $code, 'name' => $code, 'active' => true]);
        foreach ([1 => [10, 40, 30, 50], 2 => [11, 40, 30, 50], 3 => [10, 41, 30, 51],
            4 => [12, 41, 30, 50], 5 => [10, 42, 31, 50], 6 => [99, 99, 30, 50], 7 => [12, 41, 30, 50]] as $id => [$member, $team, $season, $status]) {
            $this->db->table('clubora.expenses')->insert(['id' => $id, 'tenant_id' => $id === 6 ? 2 : 1,
                'member_id' => $member, 'team_season_id' => $team, 'season_id' => $season, 'status_id' => $status,
                'active' => $id !== 7, 'revision' => 1, 'notes' => 'unchanged']);
        }
        $access = \Mockery::mock(MemberAccessService::class);
        $access->shouldReceive('canEnter')->andReturn(true);
        $access->shouldReceive('represented')->andReturnUsing(fn ($actor) => Member::withoutGlobalScopes()->where('tenant_id', 1)->whereKey($actor->id === 4 ? -1 : 10));
        $access->shouldReceive('membership')->andReturnUsing(fn ($actor) => (object) ['role' => match ((int) $actor->id) { 3 => 'technical_lead', 5 => 'profile', default => 'trainer' }]);
        $access->shouldReceive('responsibleTeams')->andReturn([40]);
        $this->app->instance(MemberAccessService::class, $access);
        $service = \Mockery::mock(ExpenseService::class)->makePartial();
        $service->shouldReceive('readCapabilities')->andReturn([]);
        $this->app->instance(ExpenseService::class, $service);
        Http::preventStrayRequests(); Mail::fake();
    }

    private function base(int $actor = 1) {
        return app(ExpenseService::class)->visible(Account::findOrFail($actor), $this->tenant);
    }

    private function ids(array $filters, int $actor = 1): array {
        return app(ExpenseFilters::class)->apply($this->base($actor), 1, $filters)->orderBy('id')->pluck('id')->all();
    }

    public function test_person_and_both_team_keys_are_intersections_not_alternatives(): void
    {
        self::assertSame([1, 2, 3, 4, 5], $this->ids([]));
        self::assertSame([1, 3, 5], $this->ids(['member_id' => 10]));
        self::assertSame([1, 5], $this->ids(['member_id' => 10, 'team_id' => 20]));
        self::assertSame([1], $this->ids(['member_id' => 10, 'team_id' => 20, 'team_season_id' => 40, 'season_id' => 30]));
        self::assertSame([], $this->ids(['team_season_id' => 40, 'team_id' => 21]));
        self::assertSame([], $this->ids(['member_id' => 99]));
        self::assertSame([], $this->ids(['team_id' => 99]));
    }

    public function test_existing_person_and_technical_lead_visibility_is_not_widened(): void
    {
        self::assertSame([1, 3, 5], $this->ids([], 2));
        self::assertSame([], $this->ids(['member_id' => 11], 2));
        self::assertSame([2], $this->ids(['member_id' => 11, 'team_id' => 20], 3));
        self::assertSame([], $this->ids(['member_id' => 12], 3));
        self::assertSame([], $this->ids([], 4));
    }

    public function test_options_are_visible_only_and_independent_of_current_filter(): void
    {
        $filters = app(ExpenseFilters::class);
        self::assertSame([10], array_column($filters->options($this->base(2), 1)['members'], 'id'));
        self::assertSame([10, 11], array_column($filters->options($this->base(3), 1)['members'], 'id'));
        self::assertSame([], $filters->options($this->base(4), 1)['members']);
        $base = $this->base()->withSum('lines', 'amount');
        $before = $base->toSql(); $bindings = $base->getBindings();
        $options = $filters->options($base, 1);
        self::assertSame([20, 21], array_column($options['teams'], 'id'));
        self::assertNotContains(99, array_column($options['members'], 'id'));
        self::assertSame($bindings, $base->getBindings());
        self::assertSame($before, $base->toSql());
    }

    public function test_native_and_legacy_index_filter_before_total_and_pagination(): void
    {
        foreach ([false, true] as $native) {
            config(['clubunio-mobile.native_expenses_enabled' => $native]);
            $request = Request::create('/expense-fixture', 'GET', ['member_id' => 10, 'team_id' => 20, 'season_id' => 30, 'status' => 'O', 'limit' => 1]);
            $request->attributes->set('mobile.actor', Account::findOrFail(1));
            $request->attributes->set('mobile.tenant', $this->tenant);
            $this->app->instance('request', $request);
            $data = app(MobileExpenseIndex::class)->index($request)->getData(true)['data'];
            self::assertSame(1, $data['total']);
            self::assertSame([1], array_column($data['rows'], 'SpesenID'));
            $request->query->set('start', 1);
            self::assertSame([], app(MobileExpenseIndex::class)->index($request)->getData(true)['data']['rows']);
        }
        Http::assertNothingSent(); Mail::assertNothingSent();
        self::assertSame([1], $this->db->table('clubora.expenses')->distinct()->pluck('revision')->all());
    }

    public function test_mobile_season_scope_survives_filter_and_option_selection(): void
    {
        request()->attributes->set('mobile.season_scope', true);
        self::assertSame([1, 3], $this->ids([], 2));
        self::assertSame([], $this->ids(['season_id' => 31], 2));
        $options = app(ExpenseFilters::class)->options($this->base(2), 1);
        self::assertSame([30], array_column($options['seasons'], 'id'));
        self::assertSame([40, 41], array_column($options['team_seasons'], 'id'));
    }

    public function test_creation_options_are_not_replaced_by_wider_read_options(): void
    {
        foreach ([false, true] as $native) {
            config(['clubunio-mobile.native_expenses_enabled' => $native]);
            $request = request();
            $request->attributes->set('mobile.actor', Account::findOrFail(3));
            $request->attributes->set('mobile.tenant', $this->tenant);
            $data = app(MobileExpenseOptions::class)->index($request)->getData(true)['data'];
            self::assertSame([10], array_column($data['members'], 'id'));
            self::assertSame([10, 11], array_column($data['filters']['members'], 'id'));
            self::assertSame([40], array_column($data['teams'], 'id'));
        }
    }

    public function test_filter_validation_rejects_invalid_ids_and_overlong_search(): void
    {
        foreach (['member_id', 'team_season_id', 'team_id', 'season_id'] as $field) {
            foreach ([-1, 0, 'wrong', [1]] as $value) self::assertTrue(Validator::make([$field => $value], ExpenseFilters::rules())->fails());
        }
        self::assertTrue(Validator::make(['q' => str_repeat('x', 121)], ExpenseFilters::rules())->fails());
        self::assertFalse(Validator::make(['q' => '', 'member_id' => null], ExpenseFilters::rules())->fails());
    }

    public function test_search_groups_cannot_escape_person_or_tenant_scope(): void
    {
        self::assertSame([1], $this->ids(['member_id' => 10, 'team_id' => 20, 'q' => 'season 40']));
        self::assertSame([], $this->ids(['member_id' => 10, 'q' => 'Person 11']));
        self::assertSame([], $this->ids(['q' => 'Person 99']));
        self::assertSame([], $this->ids(['q' => '%']));
    }

    public function test_prepared_public_api_adapter_preserves_authorized_query_and_existing_filters(): void
    {
        $adapter = app(\App\ClubUnio\Services\ExpenseApiFilters::class);
        $rows = $adapter->apply($this->base(2), 1, ['filters' => ['member_id' => 10, 'team_id' => 20,
            'team_season_id' => 40, 'season_id' => 30, 'status_id' => 50, 'active' => true], 'search' => 'season 40'])->pluck('id')->all();
        self::assertSame([1], $rows);
        self::assertSame([], $adapter->apply($this->base(2), 1, ['filters' => ['member_id' => 11]])->pluck('id')->all());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $adapter->apply($this->base(), 1, ['filters' => ['tenant_id' => 2]]);
    }

    public function test_web_filters_preserve_existing_names_and_saved_view_validation(): void
    {
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('clubunio'));
        $this->actingAs(Account::findOrFail(1), 'clubunio');
        \Filament\Facades\Filament::setTenant($this->tenant);
        $host = \Mockery::mock(\Filament\Tables\Contracts\HasTable::class)->shouldIgnoreMissing();
        $table = \Filament\Tables\Table::make($host)->filters([
            \Filament\Tables\Filters\TernaryFilter::make('active'),
            \Filament\Tables\Filters\SelectFilter::make('season'),
            \Filament\Tables\Filters\SelectFilter::make('status_id'),
        ]);
        ExpenseFields::filterTable($table, fn () => $this->base(2));
        self::assertSame(['active', 'season', 'status_id', 'member_id', 'team_season_id', 'team_id'], array_keys($table->getFilters()));
        self::assertSame([10], array_keys($table->getFilter('member_id')->getOptions()));
        $probe = new ExpenseSavedViewProbe;
        $probe->fixtureTable = $table;
        $state = ['version' => 1, 'filters' => ['member_id' => ['value' => 10], 'team_season_id' => ['value' => 40],
            'team_id' => ['value' => 20], 'season' => ['value' => 30], 'status_id' => ['value' => 50]],
            'search' => 'Fixture', 'columns' => []];
        self::assertSame($state, $probe->check($state));
        $state['filters']['member_id']['value'] = 99;
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $probe->check($state);
    }

    public function test_parent_v1_integration_filters_and_search_keep_fresh_token_profile_authorization(): void
    {
        $this->db->unprepared('CREATE TABLE clubora.account_roles (code text, active boolean);
CREATE TABLE clubora.access_profiles (id integer PRIMARY KEY, tenant_id integer, active boolean, permissions text);
CREATE TABLE clubora.api_integrations (id integer PRIMARY KEY, tenant_id integer, account_id integer, access_profile_id integer, active boolean, scopes text);
CREATE TABLE clubora.api_access_tokens (id integer PRIMARY KEY, tokenable_id integer, tokenable_type text, abilities text, expires_at text, revoked_at text);');
        $this->db->table('clubora.accounts')->insert(['id' => 5, 'active' => true, 'api_only' => true]);
        $this->db->table('clubora.account_roles')->insert(['code' => 'profile', 'active' => true]);
        $this->db->table('clubora.access_profiles')->insert(['id' => 60, 'tenant_id' => 1, 'active' => true, 'permissions' => json_encode(['expenses.view'])]);
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => 1, 'account_id' => 5, 'role' => 'profile', 'access_profile_id' => 60]);
        $this->db->table('clubora.api_integrations')->insert(['id' => 70, 'tenant_id' => 1, 'account_id' => 5, 'access_profile_id' => 60, 'active' => true, 'scopes' => json_encode(['expenses:read'])]);
        $this->db->table('clubora.api_access_tokens')->insert(['id' => 80, 'tokenable_id' => 70,
            'tokenable_type' => \App\ClubUnio\Models\ApiIntegration::class, 'abilities' => json_encode(['expenses:read']), 'expires_at' => now()->addHour()->toIso8601String()]);
        $context = new \App\ClubUnio\Api\ApiContext(Account::findOrFail(5), $this->tenant,
            (new \App\ClubUnio\Models\ApiIntegration)->forceFill(['id' => 70]),
            (new \App\ClubUnio\Models\ApiAccessToken)->forceFill(['id' => 80]));
        $api = new \App\ClubUnio\Api\Modules\WorkflowApiModules;
        self::assertContains('team_id', $api->definitions()['expenses']['filter_fields']);
        $result = $api->list($context, 'expenses', ['filters' => ['member_id' => 10, 'team_id' => 20, 'season_id' => 30, 'status_id' => 50, 'active' => true], 'search' => 'season 40', 'per_page' => 1]);
        self::assertSame([1], array_column($result['data'], 'id'));
        self::assertFalse($result['meta']['has_more']);
        self::assertSame([], $api->list($context, 'expenses', ['filters' => ['member_id' => 99]])['data']);
        self::assertSame([], $api->list($context, 'expenses', ['search' => str_repeat('x', 200)])['data']);
        $this->db->table('clubora.api_access_tokens')->where('id', 80)->update(['revoked_at' => now()->toIso8601String()]);
        try { $api->list($context, 'expenses'); self::fail('Revoked token must fail'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { self::assertSame(403, $error->getStatusCode()); }
        $this->db->table('clubora.api_access_tokens')->where('id', 80)->update(['revoked_at' => null]);
        $this->db->table('clubora.access_profiles')->where('id', 60)->update(['permissions' => '[]']);
        try { $api->list($context, 'expenses'); self::fail('Revoked profile must fail'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { self::assertSame(403, $error->getStatusCode()); }
        Http::assertNothingSent();
    }
}

final class ExpenseSavedViewProbe extends \Livewire\Component
{
    use \App\ClubUnio\Resources\Concerns\HasSavedViews;
    public \Filament\Tables\Table $fixtureTable;
    public function getTable(): \Filament\Tables\Table { return $this->fixtureTable; }
    protected function viewQuery() { return null; }
    public function check(array $state): array { return $this->checkedViewState($state); }
}
