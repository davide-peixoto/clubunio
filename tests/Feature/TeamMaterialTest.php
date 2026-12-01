<?php

namespace Tests\Feature;

use App\ClubUnio\Mobile\MobileTeamsData;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\MaterialReceipt;
use App\ClubUnio\Models\TeamMaterial;
use App\ClubUnio\Models\TeamMaterialEvent;
use App\ClubUnio\Models\TeamMaterialHandover;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Resources\TeamMaterialResource;
use App\ClubUnio\Services\BackofficeReadContext;
use App\ClubUnio\Services\MaterialReceiptService;
use App\ClubUnio\Services\MaterialReturnService;
use App\ClubUnio\Services\ModulePermissionService;
use App\ClubUnio\Services\ParentAccessPolicy;
use App\ClubUnio\Services\TeamMaterialAccess;
use App\ClubUnio\Services\TeamMaterialLookups;
use App\ClubUnio\Services\TeamMaterialService;
use App\Livewire\ClubUnio\TeamMaterialCarryover;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TeamMaterialTest extends TestCase
{
    private Tenant $club;

    private Account $office;

    private Account $trainer;

    private TeamMaterialService $service;

    private array $denied = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-team-material.enabled' => true, 'clubunio-team-material.tenant_ids' => [71], 'clubunio-verein-oidc.invites_enabled' => false]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants(id INTEGER PRIMARY KEY,name TEXT,slug TEXT,default_locale TEXT)',
            'accounts(id INTEGER PRIMARY KEY,username TEXT,display_name TEXT,active INTEGER,api_only INTEGER,password TEXT,revision INTEGER)',
            'tenant_accounts(id INTEGER PRIMARY KEY,tenant_id INTEGER,account_id INTEGER,role TEXT,portal_enabled INTEGER,access_profile_id INTEGER)',
            'members(id INTEGER PRIMARY KEY,tenant_id INTEGER,first_name TEXT,last_name TEXT,company TEXT,member_number TEXT,legacy_id INTEGER,birth_date TEXT,archived_at TEXT,exit_date TEXT,status_id INTEGER)',
            'member_statuses(id INTEGER PRIMARY KEY,tenant_id INTEGER,ends_membership INTEGER)',
            'account_member_links(id INTEGER PRIMARY KEY,tenant_id INTEGER,account_id INTEGER,member_id INTEGER,kind TEXT,state TEXT)',
            'teams(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,name TEXT)',
            'seasons(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,name TEXT,legacy_id INTEGER,starts_on TEXT,ends_on TEXT)',
            'team_seasons(id INTEGER PRIMARY KEY,tenant_id INTEGER,team_id INTEGER,season_id INTEGER,active INTEGER,label TEXT)',
            'team_staff(id INTEGER PRIMARY KEY,tenant_id INTEGER,team_season_id INTEGER,member_id INTEGER,active INTEGER)',
            'team_players(id INTEGER PRIMARY KEY,tenant_id INTEGER,team_season_id INTEGER,member_id INTEGER,active INTEGER)',
            'technical_leads(id INTEGER PRIMARY KEY,tenant_id INTEGER,team_season_id INTEGER,member_id INTEGER,active INTEGER)',
            'tenant_settings(id INTEGER PRIMARY KEY,tenant_id INTEGER,area TEXT,key TEXT,encrypted_value TEXT)',
            'material_receipt_statuses(id INTEGER PRIMARY KEY,tenant_id INTEGER,code TEXT,active INTEGER)',
            'material_receipts(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,member_id INTEGER,title TEXT,handover_on TEXT,note TEXT,items TEXT,state TEXT,revision INTEGER,created_by INTEGER,issued_by INTEGER,confirmed_by INTEGER,cancelled_by INTEGER,issued_at TEXT,confirmed_at TEXT,cancelled_at TEXT,snapshot TEXT,snapshot_hash TEXT,confirmation_name TEXT,confirmation_kind TEXT,confirmation_text TEXT,cancellation_reason TEXT,created_at TEXT,updated_at TEXT)',
            'material_returns(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,receipt_id INTEGER,position INTEGER,quantity INTEGER,returned_on TEXT,condition TEXT,booking_key TEXT,recorded_by INTEGER,recorded_name TEXT)',
            'object_changes(id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,actor_id INTEGER,object_type TEXT,object_id INTEGER,before_value TEXT,after_value TEXT)',
        ] as $ddl) {
            $db->statement('CREATE TABLE clubora.'.$ddl);
        }
        // Exercise the exact new DDL, adapting only PostgreSQL syntax/schema references for SQLite.
        $migration = require base_path('database/clubunio/2026_11_30_020050_team_material.php');
        $sql = preg_replace('/REVOKE ALL.*?;/s', '', $migration->sql());
        $sql = str_replace(['bigint GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY', 'REFERENCES clubora.'], ['INTEGER PRIMARY KEY AUTOINCREMENT', 'REFERENCES '], $sql);
        $sql = str_replace('CREATE INDEX team_material_events_history ON clubora.team_material_events', 'CREATE INDEX clubora.team_material_events_history ON team_material_events', $sql);
        $this->assertStringNotContainsString('PDO', $migration->sql());
        $db->unprepared($sql);
        $db->table('clubora.tenants')->insert(['id' => 71, 'slug' => 'synthetic', 'name' => 'Synthetic club', 'default_locale' => 'de']);
        foreach ([1 => 'office', 2 => 'trainer', 3 => 'member', 4 => 'technical_lead', 5 => 'member'] as $id => $role) {
            $db->table('clubora.accounts')->insert(['id' => $id, 'username' => 'synthetic'.$id, 'display_name' => 'Synthetic '.$id, 'active' => true, 'api_only' => false, 'revision' => 1]);
            $db->table('clubora.tenant_accounts')->insert(['id' => $id, 'tenant_id' => 71, 'account_id' => $id, 'role' => $role, 'portal_enabled' => true]);
            $db->table('clubora.members')->insert(['id' => $id, 'tenant_id' => 71, 'first_name' => 'Synthetic', 'last_name' => (string) $id, 'birth_date' => '2000-01-01']);
            $db->table('clubora.account_member_links')->insert(['tenant_id' => 71, 'account_id' => $id, 'member_id' => $id, 'kind' => 'self', 'state' => 'approved']);
        }
        $db->table('clubora.member_statuses')->insert(['id' => 1, 'tenant_id' => 71, 'ends_membership' => true]);
        foreach ([10, 20] as $team) {
            $db->table('clubora.teams')->insert(['id' => $team, 'tenant_id' => 71, 'active' => true, 'name' => 'Synthetic '.$team]);
        }
        foreach ([100, 200] as $season) {
            $db->table('clubora.seasons')->insert(['id' => $season, 'tenant_id' => 71, 'active' => true, 'name' => (string) $season]);
        }
        foreach ([[11, 10, 100], [12, 10, 200], [21, 20, 100]] as [$id, $team, $season]) {
            $db->table('clubora.team_seasons')->insert(['id' => $id, 'tenant_id' => 71, 'team_id' => $team, 'season_id' => $season, 'active' => true, 'label' => 'Synthetic '.$id]);
        }
        $db->table('clubora.team_staff')->insert(['tenant_id' => 71, 'team_season_id' => 11, 'member_id' => 2, 'active' => true]);
        $db->table('clubora.technical_leads')->insert(['tenant_id' => 71, 'team_season_id' => 11, 'member_id' => 4, 'active' => true]);
        $db->table('clubora.team_players')->insert(['tenant_id' => 71, 'team_season_id' => 11, 'member_id' => 3, 'active' => true]);
        $db->table('clubora.tenant_settings')->insert(['tenant_id' => 71, 'area' => 'general', 'key' => 'SaisonID', 'encrypted_value' => Crypt::encryptString('100')]);
        foreach (['draft', 'issued', 'confirmed', 'cancelled'] as $state) {
            $db->table('clubora.material_receipt_statuses')->insert(['tenant_id' => 71, 'code' => $state, 'active' => true]);
        }
        $this->club = Tenant::findOrFail(71);
        $this->office = Account::findOrFail(1);
        $this->trainer = Account::findOrFail(2);
        $permissions = \Mockery::mock(new ModulePermissionService);
        $permissions->shouldReceive('allows')->andReturnUsing(fn ($actor, $tenant, $module, $function) => $actor->id === 1 && $module === 'team_material' && ! in_array($function, $this->denied));
        $this->instance(ModulePermissionService::class, $permissions);
        // PostgreSQL's parental-age SQL is outside this SQLite fixture; no parent delegation is granted.
        $parents = \Mockery::mock(new ParentAccessPolicy);
        $parents->shouldReceive('scope')->andReturnUsing(fn ($q) => $q->whereRaw('1=0'));
        $parents->shouldReceive('scopeDocumentSigning')->andReturnUsing(fn ($q) => $q->whereRaw('1=0'));
        $this->instance(ParentAccessPolicy::class, $parents);
        $reads = $this->mock(BackofficeReadContext::class);
        $reads->shouldReceive('tenantsFor')->andReturn(null);
        $reads->shouldReceive('withoutSnapshot')->andReturnUsing(fn ($f) => $f());
        $reads->shouldReceive('duringRender')->andReturnUsing(fn ($f) => $f());
        $reads->shouldReceive('permissionCache')->andReturn(null);
        Date::setTestNow('2026-11-30 12:00:00 Europe/Zurich');
        Http::preventStrayRequests();
        Mail::fake();
        $this->service = app(TeamMaterialService::class);
        foreach (['category', 'condition'] as $kind) {
            app(TeamMaterialLookups::class)->save($this->office, $this->club, $kind, null,
                ['revision' => 0, 'code' => 'standard', 'name_de' => 'Standard', 'name_en' => 'Standard', 'active' => true]);
        }
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    private function values(array $extra = []): array
    {
        return array_replace(['revision' => 0, 'category_id' => 1, 'condition_id' => 1, 'article' => 'Synthetic kit', 'quantity' => 4, 'size' => 'M', 'number' => '7', 'note' => '', 'responsible_member_id' => 2], $extra);
    }

    private function material(array $extra = []): TeamMaterial
    {
        return $this->service->save($this->trainer, $this->club, 11, null, $this->values($extra));
    }

    private function command(TeamMaterial $material, string $op, array $extra = [], ?Account $actor = null): array
    {
        return $this->service->act($actor ?? $this->trainer, $this->club, 11, $material->id, $op, array_replace([
            'revision' => $material->fresh()->revision, 'command_key' => (string) Str::uuid(), 'quantity' => 1, 'date' => '2026-11-30', 'reason' => 'Synthetic reason'], $extra));
    }

    private function denied(callable $callback, int $status = 403): void
    {
        try {
            $callback();
            $this->fail('Expected denial');
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        } catch (ModelNotFoundException $e) {
            $this->assertSame(404, $status);
        }
    }

    public function test_full_handover_confirmation_partial_return_loss_replacement_and_immutable_receipt(): void
    {
        $m = $this->material();
        $issued = $this->command($m, 'issue', ['quantity' => 3, 'member_id' => 3]);
        $h = $issued['handovers']->first();
        $receipt = MaterialReceipt::findOrFail($h['receipt_id']);
        $snapshot = $receipt->snapshot;
        $hash = $receipt->snapshot_hash;
        $this->assertSame(1, $issued['available']);
        app(MaterialReceiptService::class)->transition(Account::find(3), $this->club, $receipt->id, $receipt->revision, 'confirm', ['accepted' => true]);
        $this->command($m, 'damage', ['handover_id' => $h['id']]);
        $returned = $this->command($m, 'return', ['handover_id' => $h['id'], 'condition' => 'Used']);
        $this->assertSame(2, $returned['available']);
        $lost = $this->command($m, 'loss', ['handover_id' => $h['id']]);
        $this->assertSame(1, $lost['outstanding']);
        $this->assertSame(3, $lost['effective_quantity']);
        $this->denied(fn () => $this->command($m, 'return', ['handover_id' => $h['id'], 'quantity' => 2, 'condition' => 'Used']), 409);
        $this->denied(fn () => app(MaterialReturnService::class)->book($this->trainer, $this->club, $receipt->id, 1,
            ['quantity' => 1, 'returned_on' => '2026-11-30', 'condition' => 'Used'], (string) Str::uuid()));
        $replaced = $this->command($m, 'replacement');
        $this->assertSame(4, $replaced['effective_quantity']);
        $this->assertSame(3, $replaced['available']);
        $this->command($m, 'return', ['handover_id' => $h['id'], 'condition' => 'Used']);
        $this->assertSame(0, $this->service->balances($m)['outstanding']);
        $this->assertSame($snapshot, $receipt->fresh()->snapshot);
        $this->assertSame($hash, $receipt->fresh()->snapshot_hash);
        $this->assertSame('confirmed', $receipt->fresh()->state);
        $this->denied(fn () => $this->service->save($this->trainer, $this->club, 11, $m->id, $this->values(['revision' => $m->fresh()->revision, 'quantity' => 5])), 409);
        $this->assertSame(7, TeamMaterialEvent::where('team_material_id', $m->id)->count());
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_team_tenant_tl_parent_current_season_and_membership_boundaries(): void
    {
        $access = app(TeamMaterialAccess::class);
        $this->assertTrue($access->allows($this->trainer, $this->club, 11));
        $this->assertTrue($access->allows(Account::find(4), $this->club, 11));
        $this->assertFalse($access->allows($this->trainer, $this->club, 12));
        $this->assertFalse($access->allows($this->trainer, $this->club, 21));
        $other = (new Tenant)->forceFill(['id' => 72]);
        $this->assertFalse($access->allows($this->office, $other, 11));
        $db = DB::connection('clubunio');
        $db->table('clubora.account_member_links')->where('account_id', 2)->update(['kind' => 'parent']);
        $this->assertFalse($access->allows($this->trainer, $this->club, 11));
        $db->table('clubora.account_member_links')->where('account_id', 2)->update(['kind' => 'self']);
        $db->table('clubora.members')->where('id', 2)->update(['exit_date' => '2026-11-30']);
        $this->assertFalse($access->allows($this->trainer, $this->club, 11));
        $db->table('clubora.members')->where('id', 2)->update(['exit_date' => null, 'status_id' => 1]);
        $this->assertFalse($access->allows($this->trainer, $this->club, 11));
        $db->table('clubora.members')->where('id', 2)->update(['status_id' => null]);
        foreach (['teams' => 10, 'seasons' => 100, 'team_seasons' => 11] as $table => $id) {
            $db->table('clubora.'.$table)->where('id', $id)->update(['active' => false]);
            $this->assertFalse($access->allows($this->trainer, $this->club, 11));
            $db->table('clubora.'.$table)->where('id', $id)->update(['active' => true]);
        }
        config(['clubunio-team-material.enabled' => false]);
        $this->assertFalse($access->allows($this->office, $this->club, 11));
    }

    public function test_revisions_duplicate_idempotency_and_permission_revocation(): void
    {
        $m = $this->material();
        try {
            $this->material(['article' => ' SYNTHETIC   kit ']);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('article', $e->errors());
        }
        $key = (string) Str::uuid();
        $data = ['quantity' => 1, 'member_id' => 3, 'command_key' => $key, 'revision' => 1];
        $first = $this->command($m, 'issue', $data);
        $second = $this->command($m, 'issue', $data);
        $this->assertSame($first['revision'], $second['revision']);
        $this->assertSame(1, MaterialReceipt::count());
        $this->denied(fn () => $this->command($m, 'issue', array_replace($data, ['quantity' => 2])), 409);
        try {
            $this->command($m, 'loss', ['revision' => 1]);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('revision', $e->errors());
        }
        $this->denied = ['issue'];
        $this->denied(fn () => $this->command($m, 'issue', ['member_id' => 3], $this->office));
        $this->denied(fn () => $this->command($m, 'issue', ['member_id' => 5]), 404);
        $this->assertSame(1, MaterialReceipt::count());
    }

    public function test_carryover_preview_staleness_duplicates_and_no_receipt_copy(): void
    {
        $m = $this->material();
        $this->command($m, 'issue', ['member_id' => 3]);
        $preview = $this->service->preview($this->office, $this->club, 11, 12);
        $this->assertSame('open_handovers', $preview['rows'][0]['blocked']);
        $h = $this->service->balances($m)['handovers']->first();
        $this->command($m, 'return', ['handover_id' => $h['id'], 'condition' => 'Used']);
        $this->denied(fn () => $this->service->carryover($this->office, $this->club, 11, 12, $preview['token']), 409);
        $preview = $this->service->preview($this->office, $this->club, 11, 12);
        $result = $this->service->carryover($this->office, $this->club, 11, 12, $preview['token']);
        $this->assertCount(1, $result['created']);
        $copy = TeamMaterial::findOrFail($result['created'][0]);
        $this->assertNull($copy->responsible_member_id);
        $this->assertSame(4, $copy->quantity);
        $this->assertSame($m->id, (int) $copy->copied_from_id);
        $this->assertCount(0, $this->service->balances($copy)['handovers']);
        $this->assertSame('duplicate', $this->service->preview($this->office, $this->club, 11, 12)['rows'][0]['blocked']);
        $this->denied(fn () => $this->service->carryover($this->office, $this->club, 11, 12, $preview['token']), 409);
        $this->denied(fn () => $this->service->preview($this->office, $this->club, 11, 21), 422);
    }

    public function test_lookup_revision_locale_deactivation_and_audit(): void
    {
        $lookups = app(TeamMaterialLookups::class);
        $id = $lookups->save($this->office, $this->club, 'category', null, ['revision' => 0, 'code' => 'balls', 'name_de' => 'Bälle', 'name_en' => 'Balls', 'active' => true]);
        app()->setLocale('en');
        $this->assertSame('Balls', $lookups->options($this->club, 'category')[$id]);
        $this->denied(fn () => $lookups->save($this->trainer, $this->club, 'category', $id, []));
        $lookups->save($this->office, $this->club, 'category', $id, ['revision' => 1, 'code' => 'balls', 'name_de' => 'Bälle', 'name_en' => 'Balls', 'active' => false]);
        $this->assertArrayNotHasKey($id, $lookups->options($this->club, 'category'));
        $this->denied(fn () => $this->material(['category_id' => $id]), 409);
        $this->assertGreaterThan(0, DB::connection('clubunio')->table('clubora.object_changes')->count());
    }

    public function test_filament_table_actions_and_lookup_livewire_render_and_save(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->actingAs($this->office, 'clubunio');
        Filament::setTenant($this->club);
        $m = $this->material();
        Livewire::test(TeamMaterialTableHarness::class)->assertSuccessful()->assertCanSeeTableRecords([$m])
            ->callTableAction('issue', $m, data: ['revision' => 1, 'command_key' => (string) Str::uuid(), 'quantity' => 1,
                'date' => '2026-11-30', 'reason' => 'Synthetic web handover', 'member_id' => 3])->assertHasNoErrors();
        $this->assertSame(1, MaterialReceipt::count());
        Livewire::test(\App\Livewire\ClubUnio\TeamMaterialLookups::class)->assertSuccessful()
            ->set('form.code', 'synthetic')->set('form.name_de', 'Test')->set('form.name_en', 'Test')->call('save')->assertHasNoErrors();
        $this->assertCount(2, app(TeamMaterialLookups::class)->options($this->club, 'category'));
        Livewire::test(TeamMaterialCarryover::class)->assertSuccessful()->set('source', 11)->set('target', 12)
            ->call('review')->assertHasNoErrors()->assertSee(trans('team_material.open_handovers'));
    }

    public function test_navigation_stops_at_the_first_accessible_team(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->actingAs($this->office, 'clubunio');
        Filament::setTenant($this->club);
        $db = DB::connection('clubunio');
        $db->enableQueryLog();
        $db->flushQueryLog();
        $this->assertTrue(TeamMaterialResource::canViewAny());
        $teamReads = collect($db->getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'team_seasons'));
        $this->assertCount(2, $teamReads); // IDs once, then exactly one fresh authorization.
        $db->disableQueryLog();
        config(['clubunio-team-material.enabled' => false]);
        $this->assertFalse(TeamMaterialResource::canViewAny());
    }

    public function test_bulk_team_scope_matches_fresh_record_access_and_revocation(): void
    {
        $access = app(TeamMaterialAccess::class);
        foreach ([$this->office, $this->trainer, Account::findOrFail(3), Account::findOrFail(4)] as $actor) {
            foreach (TeamMaterialAccess::FUNCTIONS as $operation) {
                $expected = array_values(array_filter([11, 12, 21], fn ($id) => $access->allows($actor, $this->club, $id, $operation)));
                $this->assertSame($expected, $access->teams($actor, $this->club, $operation)->orderBy('id')->pluck('id')->all());
            }
        }
        DB::connection('clubunio')->table('clubora.team_staff')->update(['active' => false]);
        $this->assertSame([], $access->teams($this->trainer, $this->club)->pluck('id')->all());
        $this->denied[] = 'create';
        $this->assertSame([], $access->teams($this->office, $this->club, 'create')->pluck('id')->all());
        request()->attributes->set('clubunio_impersonation', true);
        $this->assertSame([], $access->teams($this->office, $this->club, 'issue')->pluck('id')->all());
        $this->assertSame([11, 12, 21], $access->teams($this->office, $this->club)->orderBy('id')->pluck('id')->all());
    }

    public function test_material_team_choices_have_bounded_queries_for_large_clubs(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->actingAs($this->office, 'clubunio');
        Filament::setTenant($this->club);
        $db = DB::connection('clubunio');
        for ($id = 1000; $id < 1420; $id++) {
            $db->table('clubora.team_seasons')->insert(['id' => $id, 'tenant_id' => 71, 'team_id' => 10, 'season_id' => 100, 'active' => true, 'label' => 'Synthetic '.$id]);
        }
        $db->enableQueryLog();
        $db->flushQueryLog();
        $this->assertCount(423, TeamMaterialResource::teams('create'));
        $queries = $db->getQueryLog();
        $db->disableQueryLog();
        $this->assertLessThan(15, count($queries));
        $this->assertCount(1, array_filter($queries, fn ($q) => str_contains($q['query'], 'team_seasons')));
        $this->assertSame([11], array_keys(TeamMaterialResource::teams('view', [11, 99999])));
    }

    public function test_actual_granular_profile_issue_does_not_require_material_create_or_documents_grants(): void
    {
        $m = $this->material();
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.account_roles(code TEXT,active INTEGER)');
        $db->statement('CREATE TABLE clubora.access_profiles(id INTEGER,tenant_id INTEGER,active INTEGER,permissions TEXT)');
        $db->table('clubora.account_roles')->insert(['code' => 'profile', 'active' => true]);
        $db->table('clubora.access_profiles')->insert(['id' => 1, 'tenant_id' => 71, 'active' => true, 'permissions' => json_encode(['team_material.view', 'team_material.issue'])]);
        $db->table('clubora.accounts')->insert(['id' => 6, 'username' => 'synthetic-profile', 'display_name' => 'Synthetic profile', 'active' => true, 'api_only' => false]);
        $db->table('clubora.tenant_accounts')->insert(['id' => 6, 'tenant_id' => 71, 'account_id' => 6, 'role' => 'profile', 'access_profile_id' => 1]);
        $this->instance(ModulePermissionService::class, new ModulePermissionService);
        $profile = Account::findOrFail(6);
        $access = app(TeamMaterialAccess::class);
        $this->assertTrue($access->allows($profile, $this->club, 11, 'issue'));
        foreach (['create', 'return', 'loss', 'damage', 'replacement', 'catalogs'] as $op) {
            $this->assertFalse($access->allows($profile, $this->club, 11, $op));
        }
        $this->command($m, 'issue', ['member_id' => 3], $profile);
        $this->assertSame(1, MaterialReceipt::count());
        $db->table('clubora.access_profiles')->update(['permissions' => json_encode(['team_material.view'])]);
        $this->denied(fn () => $this->command($m, 'issue', ['member_id' => 3], $profile));
    }

    public function test_disabled_receipt_status_rolls_back_entire_handover(): void
    {
        $m = $this->material();
        DB::connection('clubunio')->table('clubora.material_receipt_statuses')->where('code', 'issued')->update(['active' => false]);
        $this->denied(fn () => $this->command($m, 'issue', ['member_id' => 3]), 409);
        $this->assertSame(0, MaterialReceipt::count());
        $this->assertSame(0, TeamMaterialHandover::count());
        $this->assertSame(1, $m->fresh()->revision);
    }

    public function test_my_teams_server_capability_is_scoped_and_defaults_closed(): void
    {
        $data = app(MobileTeamsData::class);
        $request = Request::create('/synthetic', 'GET');
        $staff = $data->summaries($request, $this->trainer, $this->club)['Teams'];
        $this->assertTrue($staff[0]['material_allowed']);
        $member = $data->summaries($request, Account::findOrFail(3), $this->club)['Teams'];
        $this->assertFalse($member[0]['material_allowed']);
        config(['clubunio-team-material.enabled' => false]);
        $this->assertFalse($data->summaries($request, $this->trainer, $this->club)['Teams'][0]['material_allowed']);
    }
}

class TeamMaterialTableHarness extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return TeamMaterialResource::table($table->query(TeamMaterialResource::getEloquentQuery()));
    }

    public function render()
    {
        return '<div>{{ $this->table }}<x-filament-actions::modals /></div>';
    }
}
