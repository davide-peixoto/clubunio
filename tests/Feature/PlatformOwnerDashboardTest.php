<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{PlatformOperations,PlatformOwnerDashboard};
use Illuminate\Support\Facades\{DB,Http,Mail};
use Tests\TestCase;

final class PlatformOwnerDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],
            'clubunio-platform-oidc.enabled'=>false,'clubunio-platform-oidc.legacy_allowed'=>true,
            'clubunio-verein-oidc.enabled'=>false,'clubunio-security.enabled'=>false,'clubunio-support.enabled'=>false]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        Mail::fake();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts (id integer PRIMARY KEY, username text, display_name text, active integer, api_only integer);
CREATE TABLE clubora.platform_admins (account_id integer, active integer);
CREATE TABLE clubora.tenants (id integer PRIMARY KEY, name text);
CREATE TABLE clubora.platform_changes (id integer PRIMARY KEY,actor_id integer,tenant_id integer,action text,details text,created_at text);
CREATE TABLE clubora.platform_operation_records (id integer PRIMARY KEY,actor_id integer,tenant_id integer,environment text,kind text,status text,title text,evidence text,observed_at text,valid_until text,amount_minor integer,currency text,period_month text,created_at text);
INSERT INTO clubora.accounts VALUES (1,'owner@example.test','Synthetic Owner',1,0),(2,'admin@example.test','Club admin',1,0);
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(1,'Synthetic A'),(2,'Synthetic B');
ALTER TABLE clubora.accounts ADD COLUMN preferred_locale text;
ALTER TABLE clubora.accounts ADD COLUMN updated_at text;
SQL);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    public function test_missing_measurements_are_not_reported_as_zero_or_healthy(): void
    {
        $snapshot = app(PlatformOwnerDashboard::class)->snapshot();
        $this->assertSame(2, $snapshot['tenants']);
        $this->assertNull($snapshot['api']);
        $this->assertNull($snapshot['sync_errors']);
        $this->assertNull($snapshot['tickets_open']);
        $this->assertNull($snapshot['members']);
    }

    public function test_api_window_percentile_error_rate_and_platform_ticket_scope(): void
    {
        $db=DB::connection('clubunio');
        $db->unprepared('CREATE TABLE clubora.api_audit(id integer PRIMARY KEY,status integer,duration_ms integer,created_at text); CREATE TABLE clubora.support_tickets(audience text,status text);');
        foreach (range(1,20) as $id) $db->table('clubora.api_audit')->insert(['id'=>$id,'status'=>$id===20?500:200,'duration_ms'=>$id*10,'created_at'=>now()]);
        $db->table('clubora.api_audit')->insert(['id'=>21,'status'=>500,'duration_ms'=>9999,'created_at'=>now()->subDays(8)]);
        $db->table('clubora.support_tickets')->insert([['audience'=>'platform','status'=>'open'],['audience'=>'club','status'=>'open'],['audience'=>'platform','status'=>'waiting']]);
        $snapshot=app(PlatformOwnerDashboard::class)->snapshot(7);
        $this->assertSame(20,$snapshot['api']['requests']);
        $this->assertEquals(5,$snapshot['api']['error_percent']);
        $this->assertSame(190,$snapshot['api']['p95_ms']);
        $this->assertSame(1,$snapshot['tickets_open']);
        $this->assertSame(1,$snapshot['tickets_waiting']);
    }

    private function evidence(array $extra=[]): array
    {
        return $extra+['environment'=>'dev','kind'=>'restore','status'=>'ok','title'=>'Synthetic restore',
            'evidence'=>'Isolated recovery verification completed.','observed_at'=>now()->subHours(2)->toIso8601String(),
            'valid_until'=>now()->addDay()->toIso8601String()];
    }

    public function test_records_are_audited_and_stale_evidence_does_not_look_healthy(): void
    {
        $ops=app(PlatformOperations::class);
        $ops->record(Account::findOrFail(1),$this->evidence(['tenant_id'=>1,'valid_until'=>now()->subHour()->toIso8601String()]));
        $records=$ops->records('dev',1);
        $this->assertSame('stale',$records[0]->effective_status);
        $this->assertCount(0,$ops->records('stage'));
        $this->assertCount(0,$ops->records('dev',2));
        $this->assertSame('operations.record',DB::connection('clubunio')->table('clubora.platform_changes')->value('action'));
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_club_admin_cannot_record_platform_evidence(): void
    {
        try { app(PlatformOperations::class)->record(Account::findOrFail(2),$this->evidence()); $this->fail('Non platform admin accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_operation_records')->count());
    }

    public function test_cost_totals_keep_currencies_months_and_environments_separate(): void
    {
        $ops=app(PlatformOperations::class);
        foreach ([['CHF',1000,'dev'],['EUR',2000,'dev'],['CHF',9000,'prod']] as [$currency,$amount,$environment]) {
            $ops->record(Account::findOrFail(1),$this->evidence(['kind'=>'cost','currency'=>$currency,'amount_minor'=>$amount,'period_month'=>now()->format('Y-m-01'),'environment'=>$environment]));
        }
        $totals=collect($ops->costs('dev'))->pluck('total_minor','currency')->all();
        $this->assertEquals(['CHF'=>1000,'EUR'=>2000],$totals);
    }

    public function test_revoked_owner_cannot_write_and_validation_rejects_future_observation(): void
    {
        try { app(PlatformOperations::class)->record(Account::findOrFail(1),$this->evidence(['observed_at'=>now()->addHour()->toIso8601String()])); $this->fail('Future observation accepted'); }
        catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('observed_at',$e->errors()); }
        $actor=Account::findOrFail(1);
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>0]);
        try { app(PlatformOperations::class)->record($actor,$this->evidence()); $this->fail('Revoked owner accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
    }

    public function test_owner_pages_render_in_both_languages_and_escape_operational_evidence(): void
    {
        app(PlatformOperations::class)->record(Account::findOrFail(1),$this->evidence(['title'=>'<script>bad()</script>']));
        foreach (['de'=>'Owner-Cockpit','en'=>'Owner cockpit'] as $locale=>$heading) {
            $actor=Account::findOrFail(1);
            $actor->forceFill(['preferred_locale'=>$locale])->save();
            $this->actingAs($actor,'clubunio')->get('/platform/owner')->assertOk()->assertSee($heading)->assertDontSee('platform_owner.',false);
            $this->get('/platform/operations')->assertOk()->assertSee('&lt;script&gt;bad()&lt;/script&gt;',false)
                ->assertDontSee('<script>bad()</script>',false)->assertDontSee('platform_owner.',false);
        }
    }

    public function test_platform_language_switch_updates_only_the_authenticated_owner(): void
    {
        $actor=Account::findOrFail(1);
        $this->actingAs($actor,'clubunio')->post('/platform/language',['locale'=>'en'])->assertRedirect();
        $this->assertSame('en',$actor->fresh()->preferred_locale);
        $this->assertNull(Account::findOrFail(2)->preferred_locale);
        $this->get('/platform/owner')->assertOk()->assertSee('Owner cockpit');
    }
}
