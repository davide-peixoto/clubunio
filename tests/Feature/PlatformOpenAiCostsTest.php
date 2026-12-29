<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\PlatformOpenAiCosts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Crypt,DB,Http};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PlatformOpenAiCostsTest extends TestCase
{
    private Account $actor;
    private Tenant $tenant;
    private PlatformOpenAiCosts $service;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''],'app.url'=>'https://synthetic.example.test']);
        DB::purge('clubunio'); $db=DB::connection('clubunio'); $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id INTEGER PRIMARY KEY,active INTEGER,api_only INTEGER)',
            'platform_admins (account_id INTEGER PRIMARY KEY,active INTEGER)',
            'tenants (id INTEGER PRIMARY KEY,name TEXT)',
            'tenant_ai_connections (tenant_id INTEGER PRIMARY KEY,project_id TEXT,mode TEXT,revision INTEGER)',
            'platform_openai_costs_connection (id INTEGER PRIMARY KEY,encrypted_key TEXT,key_hash TEXT,enabled INTEGER,revision INTEGER,actor_id INTEGER,updated_at TEXT)',
            'platform_openai_cost_statements (id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,month TEXT,project_id TEXT,currency TEXT,total_usd TEXT,total_microusd INTEGER,has_credits INTEGER,fingerprint TEXT,snapshot TEXT,actor_id INTEGER,created_at TEXT)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $db->table('clubora.accounts')->insert([['id'=>1,'active'=>1,'api_only'=>0],['id'=>2,'active'=>1,'api_only'=>0]]);
        $db->table('clubora.platform_admins')->insert(['account_id'=>1,'active'=>1]);
        $db->table('clubora.tenants')->insert([['id'=>10,'name'=>'Synthetic'],['id'=>20,'name'=>'Other']]);
        $db->table('clubora.tenant_ai_connections')->insert(['tenant_id'=>10,'project_id'=>'proj_synthetic','mode'=>'clubunio','revision'=>1]);
        $this->actor=Account::findOrFail(1); $this->tenant=Tenant::findOrFail(10); $this->service=app(PlatformOpenAiCosts::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00','UTC'));
        Http::preventStrayRequests();
    }
    protected function tearDown(): void { $this->travelBack(); DB::purge('clubunio'); parent::tearDown(); }
    private function configure(): void { $this->service->save($this->actor,['admin_key'=>'sk-admin-synthetic_accounting_key','enabled'=>true,'revision'=>0]); }
    private function assertStatus(int $expected,callable $call): void
    {
        try { $call(); $this->fail('Expected accounting rejection'); } catch (HttpExceptionInterface $e) { $this->assertSame($expected,$e->getStatusCode()); }
    }
    private function page(array $items=[],string $month='2026-11'): array
    {
        $start=CarbonImmutable::createFromFormat('!Y-m',$month,'UTC'); $end=min($start->addMonth()->timestamp,now('UTC')->timestamp); $buckets=[];
        for ($time=$start->timestamp;$time<$end;$time+=86400) $buckets[]=['object'=>'bucket','start_time'=>$time,'end_time'=>min($time+86400,$end),'results'=>[]];
        foreach ($items as $i=>$amount) $buckets[0]['results'][]=['object'=>'organization.costs.result','project_id'=>'proj_synthetic',
            'line_item'=>'synthetic-'.$i,'amount'=>['value'=>$amount,'currency'=>'usd']];
        return ['object'=>'page','data'=>$buckets,'has_more'=>false,'next_page'=>null];
    }
    private function fake(array $page): void
    {
        Http::swap((new \Illuminate\Http\Client\Factory)->preventStrayRequests());
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic','name'=>'Private provider project']),
            'https://api.openai.com/v1/organization/costs*'=>Http::response($page)]);
    }
    public function test_dedicated_admin_secret_is_encrypted_masked_revisioned_and_never_falls_back(): void
    {
        $this->assertStatus(503,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        $this->assertStatus(422,fn ()=>$this->service->save($this->actor,['admin_key'=>'sk-proj-synthetic_not_admin','enabled'=>true,'revision'=>0]));
        $this->configure(); $summary=$this->service->summary($this->actor);
        $this->assertTrue($summary['key_present']); $this->assertSame(1,$summary['revision']);
        $this->assertStringNotContainsString('synthetic_accounting_key',json_encode($summary));
        $cipher=DB::connection('clubunio')->table('clubora.platform_openai_costs_connection')->value('encrypted_key');
        $this->assertNotSame('sk-admin-synthetic_accounting_key',$cipher);
        $this->assertSame('sk-admin-synthetic_accounting_key',Crypt::decryptString($cipher));
        $this->service->save($this->actor,['admin_key'=>'','enabled'=>false,'revision'=>1]);
        $this->assertStatus(409,fn ()=>$this->service->save($this->actor,['admin_key'=>'','enabled'=>true,'revision'=>1]));
        $this->assertStatus(503,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        Http::assertNothingSent();
    }
    public function test_decimal_credits_are_exact_and_aggregate_is_rounded_once(): void
    {
        $this->configure(); $page=$this->page(['0.100000000000000001','0.200000000000000002','-0.500000000000000004']);
        $raw=json_encode($page,JSON_THROW_ON_ERROR);
        foreach (['0.100000000000000001','0.200000000000000002','-0.500000000000000004'] as $value) $raw=str_replace('"'.$value.'"',$value,$raw);
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::response($raw,200,['Content-Type'=>'application/json'])]);
        $statement=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->assertSame('-0.200000000000000001',$statement->total_usd);
        $this->assertSame(-200000,$statement->total_microusd); $this->assertSame(1,$statement->has_credits);
        $this->assertStatus(409,fn ()=>$this->service->allocation($this->actor,10,'2026-11',$statement->id,1,0,'Reviewed net credit allocation'));
        $this->fake($this->page(['0.0000004','0.0000004']));
        $rounded=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->assertSame('0.0000008',$rounded->total_usd); $this->assertSame(1,$rounded->total_microusd);
    }
    public function test_provider_scientific_zero_and_full_precision_cancel_before_rounding(): void
    {
        $this->configure();
        $amounts=['0E-1000','-0.000E+9999','1.000000500000000000000000000000000000001','-1','-2e-39'];
        $raw=json_encode($this->page($amounts),JSON_THROW_ON_ERROR);
        foreach ($amounts as $value) $raw=str_replace('"'.$value.'"',$value,$raw);
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::response($raw,200,['Content-Type'=>'application/json'])]);
        $statement=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->assertSame('0.0000004'.str_repeat('9',32),$statement->total_usd);
        $this->assertSame(0,$statement->total_microusd);
        $this->assertSame(1,$statement->has_credits);
        foreach (['1e-65','1e9999','1e-9999','-1e10'] as $bad) {
            $this->fake($this->page([$bad]));
            $this->assertStatus(502,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        }
    }

    public function test_immutable_statement_repeats_deduplicate_and_scope_is_not_token_allocated(): void
    {
        $this->configure(); $this->fake($this->page(['2.5','-0.8']));
        $first=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $again=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->assertSame($first->id,$again->id); $this->assertSame('1.7',$first->total_usd);
        $snapshot=json_decode($first->snapshot,true);
        $this->assertTrue($snapshot['complete_month']); $this->assertTrue($snapshot['shared_project_allocation_required']);
        $this->assertFalse($snapshot['automatic_environment_allocation']);
        $this->assertStringNotContainsString('Private provider project',$first->snapshot);
        $this->assertCount(1,$this->service->statements($this->actor,10,'2026-11'));
        $this->assertStatus(409,fn ()=>$this->service->allocation($this->actor,10,'2026-11',$first->id,1700000,1,'Reviewed entire project charges'));
        $allocation=$this->service->allocation($this->actor,10,'2026-11',$first->id,1000000,200000,'Reviewed separate live and test invoices');
        $this->assertSame(500000,$allocation['unallocated_microusd']);
        Http::assertSent(fn ($r)=>str_contains($r->url(),'group_by=project_id&group_by=line_item') && str_contains($r->url(),'project_ids=proj_synthetic')
            && $r->hasHeader('Authorization','Bearer sk-admin-synthetic_accounting_key'));
        Http::assertNotSent(fn ($r)=>$r->method()!=='GET');
    }
    public function test_pagination_preserves_filters_and_collects_every_day_once(): void
    {
        $this->configure(); $whole=$this->page(['0.5']); $first=$whole; $second=$whole;
        $first['data']=array_slice($whole['data'],0,15); $first['has_more']=true; $first['next_page']='synthetic-cursor';
        $second['data']=array_slice($whole['data'],15);
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::sequence()->push($first)->push($second)]);
        $statement=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->assertSame('0.5',$statement->total_usd);
        Http::assertSent(fn ($r)=>str_contains($r->url(),'page=synthetic-cursor') && str_contains($r->url(),'project_ids=proj_synthetic')
            && str_contains($r->url(),'group_by=project_id&group_by=line_item') && str_contains($r->url(),'start_time=1793491200'));
        Http::assertSentCount(3);
    }

    public function test_provider_corrections_returning_to_an_older_amount_create_a_new_latest_observation(): void
    {
        $this->configure(); $this->fake($this->page(['3','-1']));
        $first=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->fake($this->page(['3','-0.5']));
        $changed=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->fake($this->page(['3','-1']));
        $restored=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->assertSame($first->fingerprint,$restored->fingerprint);
        $this->assertGreaterThan($changed->id,$restored->id);
        $this->assertSame(3,DB::connection('clubunio')->table('clubora.platform_openai_cost_statements')->count());
        $this->assertStatus(409,fn ()=>$this->service->allocation($this->actor,10,'2026-11',$changed->id,1000000,0,'Reviewed superseded provider snapshot'));
        $this->assertSame($restored->id,$this->service->fetch($this->actor,$this->tenant,'2026-11')->id);
        $dto=$this->service->statements($this->actor,10,'2026-11')[0];
        $this->assertTrue($dto->complete_month); $this->assertFalse(property_exists($dto,'snapshot'));
    }
    public function test_wrong_organization_project_fails_before_costs_and_empty_verified_project_is_explicit_zero(): void
    {
        $this->configure();
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_wrong'])]);
        $this->assertStatus(502,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        Http::assertSentCount(1);
        $this->fake(['object'=>'page','data'=>[],'has_more'=>false,'next_page'=>null]);
        $zero=$this->service->fetch($this->actor,$this->tenant,'2026-11');
        $this->assertSame('0',$zero->total_usd); $this->assertTrue(json_decode($zero->snapshot,true)['provider_empty']);
    }
    public function test_current_month_is_provisional_and_cannot_be_reconciled_as_closed(): void
    {
        $this->configure(); $this->fake($this->page(['0.1'],'2026-12'));
        $row=$this->service->fetch($this->actor,$this->tenant,'2026-12');
        $this->assertFalse(json_decode($row->snapshot,true)['complete_month']);
        $this->assertStatus(409,fn ()=>$this->service->allocation($this->actor,10,'2026-12',$row->id,0,0,'Reviewed provisional-only scope'));
    }
    public function test_provisional_costs_record_actual_contiguous_coverage_without_filling_gaps(): void
    {
        $this->configure();
        $page=$this->page(['0.75'],'2026-12');
        array_pop($page['data']); array_pop($page['data']);
        $this->fake($page);
        $row=$this->service->fetch($this->actor,$this->tenant,'2026-12');
        $snapshot=json_decode($row->snapshot,true);
        $this->assertFalse($snapshot['complete_month']);
        $this->assertSame($page['data'][7]['end_time'],$snapshot['end_time']);
        $this->assertSame(now('UTC')->timestamp,$snapshot['requested_end_time']);
        $this->assertSame(750000,$row->total_microusd);
        $this->assertStatus(409,fn ()=>$this->service->allocation($this->actor,10,'2026-12',$row->id,0,0,'Provisional cost coverage'));
        foreach ([0,4] as $index) {
            $gap=$page;
            array_splice($gap['data'],$index,1);
            $this->fake($gap);
            $this->assertStatus(502,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-12'));
        }
        $this->assertSame(1,DB::connection('clubunio')->table('clubora.platform_openai_cost_statements')->count());
    }

    public function test_foreign_currency_project_duplicate_rows_and_truncated_buckets_fail_closed(): void
    {
        $this->configure(); $base=$this->page(['1']); $cases=[];
        $v=$base; $v['data'][0]['results'][0]['amount']['currency']='eur'; $cases[]=$v;
        $v=$base; $v['data'][0]['results'][0]['project_id']='proj_foreign'; $cases[]=$v;
        $v=$base; $v['data'][0]['results'][]=$v['data'][0]['results'][0]; $cases[]=$v;
        $v=$base; $v['data'][]=$v['data'][0]; $cases[]=$v;
        $v=$base; array_pop($v['data']); $cases[]=$v;
        $v=$base; $v['data'][0]['end_time']=$v['data'][0]['start_time']+1; $cases[]=$v;
        $v=$base; $v['has_more']=true; $v['next_page']=null; $cases[]=$v;
        foreach ($cases as $page) { $this->fake($page); $this->assertStatus(502,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11')); }
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_openai_cost_statements')->count());
    }
    public function test_permission_or_credential_changes_during_reads_do_not_publish_a_statement(): void
    {
        $this->configure(); $page=$this->page(['1']);
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>function () use ($page) {
                DB::connection('clubunio')->table('clubora.platform_openai_costs_connection')->increment('revision');
                return Http::response($page);
            }]);
        $this->assertStatus(409,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_openai_cost_statements')->count());
        $this->assertStatus(403,fn ()=>$this->service->summary(Account::findOrFail(2)));
        request()->attributes->set('clubunio_impersonation',(object)[]);
        $this->assertStatus(403,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
    }
    public function test_costs_redirects_are_not_followed(): void
    {
        $this->configure();
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response([],302,['Location'=>'https://foreign.example.test'])]);
        $this->assertStatus(502,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        Http::assertSentCount(1);
    }
    public function test_partial_http_accounting_response_cannot_be_a_complete_statement(): void
    {
        $this->configure();
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::response($this->page(['1']),206)]);
        $this->assertStatus(502,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_openai_cost_statements')->count());
    }
    public function test_ambiguous_duplicate_json_keys_do_not_publish_accounting_evidence(): void
    {
        $this->configure();
        $raw=str_replace('"has_more":false','"has_more":false,"has_more":false',json_encode($this->page(['1'])));
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::response($raw,200,['Content-Type'=>'application/json'])]);
        $this->assertStatus(502,fn ()=>$this->service->fetch($this->actor,$this->tenant,'2026-11'));
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_openai_cost_statements')->count());
    }
    public function test_scheduler_disabled_missing_or_revoked_owner_never_calls_provider(): void
    {
        $this->artisan('clubunio:openai-costs-sync')->assertSuccessful(); Http::assertNothingSent();
        $this->configure(); DB::connection('clubunio')->table('clubora.platform_admins')->update(['active'=>0]);
        $this->artisan('clubunio:openai-costs-sync')->assertSuccessful(); Http::assertNothingSent();
    }
    public function test_scheduler_fetches_current_and_previous_month_with_readonly_requests(): void
    {
        $this->configure();
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::sequence()->push($this->page(['0.1'],'2026-12'))->push($this->page(['1'],'2026-11'))]);
        $this->artisan('clubunio:openai-costs-sync')->assertSuccessful();
        $this->assertSame(2,DB::connection('clubunio')->table('clubora.platform_openai_cost_statements')->count());
        Http::assertSentCount(4); Http::assertNotSent(fn ($r)=>$r->method()!=='GET');
    }
}
