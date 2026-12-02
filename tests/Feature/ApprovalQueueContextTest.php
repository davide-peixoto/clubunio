<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, BusReservation, Expense, Tenant};
use App\ClubUnio\Services\{ApprovalQueue, BusReservationService, ExpenseService, WorkspaceAccess};
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Isolate projection tests from role setup; the existing domain query still scopes rows. */
class ApprovalQueueContextHarness extends ApprovalQueue
{
    public function kinds(Account $actor, Tenant $tenant): array
    {
        return array_combine(['expense','change','bus','pitch'],array_map(fn ($kind) => trans('workspace.kind_'.$kind),['expense','change','bus','pitch']));
    }
}

class ApprovalQueueContextTest extends TestCase
{
    private Account $actor;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:'],'cache.default'=>'array']);
        DB::purge('clubunio'); $db = DB::connection('clubunio'); $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id integer primary key,slug text,name text);
CREATE TABLE clubora.accounts(id integer primary key,display_name text,active integer);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,member_number integer,legacy_id integer,company text,first_name text,last_name text);
CREATE TABLE clubora.teams(id integer primary key,tenant_id integer,name text);
CREATE TABLE clubora.seasons(id integer primary key,tenant_id integer,name text);
CREATE TABLE clubora.team_seasons(id integer primary key,tenant_id integer,team_id integer,season_id integer,label text);
CREATE TABLE clubora.expense_statuses(id integer primary key,tenant_id integer,code text);
CREATE TABLE clubora.expenses(id integer primary key,tenant_id integer,legacy_id integer,member_id integer,team_season_id integer,season_id integer,status_id integer,active integer,revision integer,notes text,created_at text);
CREATE TABLE clubora.expense_lines(id integer primary key,tenant_id integer,expense_id integer,active integer,amount numeric,notes text,opponent text);
CREATE TABLE clubora.object_changes(id integer primary key,tenant_id integer,object_type text,object_id integer,actor_id integer,before_value text,after_value text);
CREATE TABLE clubora.member_change_requests(id integer primary key,tenant_id integer,member_id integer,requested_by integer,state text,created_at text,revision integer);
CREATE TABLE clubora.bus_reservations(id integer primary key,tenant_id integer,member_id integer,team_season_id integer,bus_id integer,status text,starts_at text,ends_at text,location text,created_at text,revision integer);
CREATE TABLE clubora.buses(id integer primary key,tenant_id integer,name text);
CREATE TABLE clubora.training_options(id integer primary key,tenant_id integer,name text,category text,code text);
CREATE TABLE clubora.pitch_requests(id integer primary key,tenant_id integer,team_season_id integer,field_id integer,requester_account_id integer,opponent text,date text,starts_at text,duration_minutes integer,status text,created_at text,revision integer);
SQL);
        $db->table('clubora.tenants')->insert(['id'=>4,'slug'=>'qa','name'=>'QA']);
        $db->table('clubora.accounts')->insert([['id'=>1,'display_name'=>'Creator <test>','active'=>1],['id'=>2,'display_name'=>'Foreign secret','active'=>1]]);
        $db->table('clubora.tenant_accounts')->insert([['tenant_id'=>4,'account_id'=>1,'role'=>'office'],['tenant_id'=>5,'account_id'=>2,'role'=>'office']]);
        $db->table('clubora.members')->insert([['id'=>1,'tenant_id'=>4,'first_name'=>'Synthetic','last_name'=>'Owner'],['id'=>2,'tenant_id'=>5,'first_name'=>'Foreign','last_name'=>'Secret']]);
        $db->table('clubora.teams')->insert([['id'=>1,'tenant_id'=>4,'name'=>'Women A'],['id'=>2,'tenant_id'=>5,'name'=>'Foreign team']]);
        $db->table('clubora.seasons')->insert([['id'=>1,'tenant_id'=>4,'name'=>'2026/2027'],['id'=>2,'tenant_id'=>5,'name'=>'Foreign season']]);
        $db->table('clubora.team_seasons')->insert([['id'=>1,'tenant_id'=>4,'team_id'=>1,'season_id'=>1,'label'=>'Women A / 2026/2027'],['id'=>2,'tenant_id'=>5,'team_id'=>2,'season_id'=>2,'label'=>'Foreign team']]);
        $db->table('clubora.expense_statuses')->insert(['id'=>1,'tenant_id'=>4,'code'=>'F']);
        $db->table('clubora.expenses')->insert(['id'=>914,'tenant_id'=>4,'legacy_id'=>602,'member_id'=>1,'team_season_id'=>1,'season_id'=>1,'status_id'=>1,'active'=>1,'revision'=>3,'created_at'=>'2026-12-02T12:30:00+00:00']);
        $db->table('clubora.expense_lines')->insert([['id'=>1,'tenant_id'=>4,'expense_id'=>914,'active'=>1,'amount'=>10.25],['id'=>2,'tenant_id'=>4,'expense_id'=>914,'active'=>1,'amount'=>2.10],['id'=>3,'tenant_id'=>4,'expense_id'=>914,'active'=>0,'amount'=>999],['id'=>4,'tenant_id'=>5,'expense_id'=>914,'active'=>1,'amount'=>9999]]);
        $db->table('clubora.object_changes')->insert(['id'=>1,'tenant_id'=>4,'object_type'=>'expenses','object_id'=>914,'actor_id'=>1,'before_value'=>null,'after_value'=>json_encode(['member_id'=>1,'team_season_id'=>1])]);
        $this->actor = (new Account)->forceFill(['id'=>1,'active'=>true]); $this->tenant = Tenant::findOrFail(4);
        Filament::setCurrentPanel(Filament::getPanel('clubunio')); Filament::setTenant($this->tenant,isQuiet:true);
        $this->mock(ExpenseService::class)->shouldReceive('visible')->andReturnUsing(fn () => Expense::where('tenant_id',4)->where('member_id',1));
        $this->mock(BusReservationService::class)->shouldReceive('visible')->andReturnUsing(fn () => BusReservation::where('tenant_id',4));
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }
    public static function locales(): array { return [['de'],['en']]; }
    private function row(string $kind): array { return app(ApprovalQueueContextHarness::class)->rows($this->actor,$this->tenant,$kind,1)['rows'][0]; }
    private function facts(array $row): array { return array_column($row['facts'],'value','label'); }

    #[DataProvider('locales')]
    public function test_expenses_show_owner_team_season_creator_and_only_active_owned_amounts(string $locale): void
    {
        app()->setLocale($locale); $row = $this->row('expense'); $facts = $this->facts($row);
        self::assertStringContainsString('Synthetic Owner',$row['title']);
        self::assertSame(trans('workspace.expense_id',['id'=>602]),$row['label']);
        self::assertSame('Women A',$facts[trans('workspace.team')]); self::assertSame('2026/2027',$facts[trans('workspace.season')]);
        self::assertSame('CHF 12.35',$facts[trans('workspace.amount')]);
        self::assertSame('Creator <test>',$facts[trans('workspace.created_by')]); self::assertSame('02.12.2026 13:30',$facts[trans('workspace.created_at')]);
        self::assertStringNotContainsString('Foreign',json_encode($row));
    }

    public function test_missing_creator_is_not_assumed_to_be_the_member_or_the_latest_editor(): void
    {
        DB::connection('clubunio')->table('clubora.object_changes')->update(['before_value'=>'{}']);
        self::assertSame(trans('workspace.not_recorded'),$this->facts($this->row('expense'))[trans('workspace.created_by')]);
    }

    public function test_missing_lines_are_not_presented_as_a_zero_total_but_a_real_zero_line_is(): void
    {
        $db = DB::connection('clubunio'); $db->table('clubora.expense_lines')->where('tenant_id',4)->update(['active'=>0]);
        self::assertSame(trans('workspace.no_active_lines'),$this->facts($this->row('expense'))[trans('workspace.amount')]);
        $db->table('clubora.expense_lines')->where('id',1)->update(['active'=>1,'amount'=>0]);
        self::assertSame('CHF 0.00',$this->facts($this->row('expense'))[trans('workspace.amount')]);
    }

    public function test_pitch_and_bus_show_their_own_team_season_period_resource_and_requester(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.training_options')->insert(['id'=>1,'tenant_id'=>4,'name'=>'Court A','category'=>'field','code'=>'A']);
        $db->table('clubora.pitch_requests')->insert(['id'=>1,'tenant_id'=>4,'team_season_id'=>1,'field_id'=>1,'requester_account_id'=>1,'opponent'=>'Visitors','date'=>'2030-12-02','starts_at'=>'18:00:00','duration_minutes'=>90,'status'=>'pending']);
        $pitch = $this->facts($this->row('pitch')); self::assertSame('Court A',$pitch[trans('workspace.resource')]);
        self::assertSame('02.12.2030 19:30',$pitch[trans('workspace.end')]); self::assertSame('Creator <test>',$pitch[trans('workspace.created_by')]);
        $db->table('clubora.buses')->insert(['id'=>1,'tenant_id'=>4,'name'=>'Minibus']);
        $db->table('clubora.bus_reservations')->insert(['id'=>1,'tenant_id'=>4,'member_id'=>1,'team_season_id'=>1,'bus_id'=>1,'status'=>'ANGEFRAGT','starts_at'=>'2030-12-02T10:00:00+00:00','ends_at'=>'2030-12-02T12:00:00+00:00','location'=>'Basel']);
        $db->table('clubora.object_changes')->insert(['id'=>2,'tenant_id'=>4,'object_type'=>'bus_reservations','object_id'=>1,'actor_id'=>1,'after_value'=>'{"action":"create"}']);
        $bus = $this->facts($this->row('bus')); self::assertSame('Minibus',$bus[trans('workspace.resource')]);
        self::assertSame('Women A',$bus[trans('workspace.team')]); self::assertSame('2026/2027',$bus[trans('workspace.season')]);
        self::assertSame('Creator <test>',$bus[trans('workspace.created_by')]);
    }

    public function test_changes_show_the_member_and_requester_not_an_unrelated_team(): void
    {
        DB::connection('clubunio')->table('clubora.member_change_requests')->insert(['id'=>1,'tenant_id'=>4,'member_id'=>1,'requested_by'=>1,'state'=>'pending']);
        $row = $this->row('change'); $facts = $this->facts($row);
        self::assertStringContainsString('Synthetic Owner',$row['title']); self::assertSame('Creator <test>',$facts[trans('workspace.created_by')]);
        self::assertArrayNotHasKey(trans('workspace.team'),$facts);
    }

    public function test_malformed_foreign_references_do_not_leak_other_club_labels(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.expenses')->where('id',914)->update(['team_season_id'=>2,'season_id'=>2]);
        $db->table('clubora.object_changes')->update(['actor_id'=>2]);
        $row = $this->row('expense'); $facts = $this->facts($row);
        self::assertSame(trans('workspace.not_recorded'),$facts[trans('workspace.team')]);
        self::assertSame(trans('workspace.not_recorded'),$facts[trans('workspace.season')]);
        self::assertSame(trans('workspace.not_recorded'),$facts[trans('workspace.created_by')]);
        self::assertStringNotContainsString('Foreign',json_encode($row));
    }

    public function test_context_query_count_does_not_grow_per_queue_row(): void
    {
        $db = DB::connection('clubunio'); $db->enableQueryLog(); $db->flushQueryLog(); $this->row('expense'); $one = count($db->getQueryLog());
        for ($i=1;$i<=15;$i++) $db->table('clubora.expenses')->insert(['id'=>914+$i,'tenant_id'=>4,'member_id'=>1,'team_season_id'=>1,'season_id'=>1,'status_id'=>1,'active'=>1]);
        $db->flushQueryLog(); $result = app(ApprovalQueueContextHarness::class)->rows($this->actor,$this->tenant,'expense',1);
        self::assertCount(10,$result['rows']); self::assertSame($one,count($db->getQueryLog()));
        $next = app(ApprovalQueueContextHarness::class)->rows($this->actor,$this->tenant,'expense',999); self::assertSame(2,$next['page']);
    }

    public function test_real_queue_denies_access_before_loading_context(): void
    {
        $this->mock(WorkspaceAccess::class)->shouldReceive('allowed')->andReturn(false);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(ApprovalQueue::class)->rows($this->actor,$this->tenant,'expense',1);
    }

    #[DataProvider('locales')]
    public function test_entry_renders_translated_context_and_escapes_user_values(string $locale): void
    {
        app()->setLocale($locale);
        $html = view('clubunio.workspace.approval-entry',['row'=>$this->row('expense'),'kind'=>'expense'])->render();
        self::assertStringContainsString('Creator &lt;test&gt;',$html); self::assertStringNotContainsString('Creator <test>',$html);
        self::assertStringContainsString('Women A',$html); self::assertStringContainsString('2026/2027',$html);
        self::assertStringContainsString('CHF 12.35',$html); self::assertStringContainsString(trans('workspace.season'),$html);
        self::assertStringNotContainsString('workspace.',$html);
        self::assertStringContainsString('select(914)',$html); self::assertStringNotContainsString('#914',$html);
    }
}
