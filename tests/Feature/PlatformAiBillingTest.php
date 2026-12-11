<?php

namespace Tests\Feature;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\PlatformAiBilling;
use Illuminate\Support\Facades\{DB, Http};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PlatformAiBillingTest extends TestCase
{
    private Account $actor;
    private PlatformAiBilling $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-owner-erpnext.enabled' => true, 'clubunio-owner-erpnext.origin' => 'https://owner-erp.example.test',
            'clubunio-owner-erpnext.namespace' => 'synthetic', 'clubunio-owner-erpnext.api_key' => 'synthetic_key',
            'clubunio-owner-erpnext.api_secret' => 'synthetic_secret', 'clubunio-ai-billing.erpnext_drafts_enabled' => true,
            'clubunio-ai-billing.erpnext_company' => 'Synthetic Company', 'clubunio-ai-billing.erpnext_item_code' => 'AI-USAGE']);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'accounts (id integer primary key,active boolean,api_only boolean)',
            'platform_admins (account_id integer primary key,active boolean)',
            'tenant_accounts (tenant_id integer,account_id integer,role text)',
            'tenants (id integer primary key,name text)',
            'platform_changes (id integer primary key,actor_id integer,tenant_id integer,action text,details text)',
            'tenant_ai_usage (id text primary key,tenant_id integer,task text,feature text,mode text,project_id text,model text,state text,reserved_microusd integer,actual_microusd integer,input_tokens integer,output_tokens integer,search_calls integer,created_at text)',
            'tenant_ai_stores (id integer primary key,tenant_id integer,state text,usage_bytes integer)',
            'platform_ai_tariffs (id integer primary key,tenant_id integer,revision integer,effective_month text,currency text,markup_bps integer,included_microusd integer,fx_chf_per_usd_ppm integer,fx_source text,actor_id integer,reason text,created_at text,unique(tenant_id,revision),unique(tenant_id,effective_month))',
            'platform_ai_reconciliations (id integer primary key,tenant_id integer,month text,provider_reference text,evidence_sha256 text,usage_microusd integer,storage_microusd integer,snapshot text,fingerprint text,actor_id integer,reason text,created_at text,unique(tenant_id,month))',
            'platform_ai_billing_previews (id integer primary key,tenant_id integer,month text,tariff_id integer,reconciliation_id integer,currency text,total_minor integer,snapshot text,fingerprint text,actor_id integer,created_at text,unique(tenant_id,month))',
            'platform_ai_invoice_deliveries (preview_id integer primary key,tenant_id integer,origin text,reference text,customer_id text,company text,item_code text,status text,lease_id text,invoice_id text,actor_id integer,created_at text,updated_at text)',
            'platform_erpnext_customers (tenant_id integer primary key,origin text,reference text,customer_id text,status text)',
        ] as $definition) $db->statement('CREATE TABLE clubora.'.$definition);
        $db->table('clubora.accounts')->insert([['id' => 1, 'active' => true, 'api_only' => false], ['id' => 2, 'active' => true, 'api_only' => false]]);
        $db->table('clubora.platform_admins')->insert(['account_id' => 1, 'active' => true]);
        $db->table('clubora.tenants')->insert([['id' => 10, 'name' => 'Synthetic One'], ['id' => 20, 'name' => 'Synthetic Two']]);
        $db->table('clubora.platform_erpnext_customers')->insert(['tenant_id' => 10, 'origin' => 'https://owner-erp.example.test',
            'reference' => 'clubunio:owner:synthetic:tenant:10', 'customer_id' => 'CUSTOMER-10', 'status' => 'linked']);
        $this->actor = Account::findOrFail(1);
        $this->service = app(PlatformAiBilling::class);
        $this->travelTo(now()->setDate(2026, 12, 10));
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function usage(string $id, array $changes = []): void
    {
        DB::connection('clubunio')->table('clubora.tenant_ai_usage')->insert($changes + ['id' => $id, 'tenant_id' => 10,
            'task' => 'assistant', 'feature' => 'assistant', 'mode' => 'clubunio', 'project_id' => 'proj_synthetic',
            'model' => 'synthetic', 'state' => 'completed', 'reserved_microusd' => 3000000, 'actual_microusd' => 2000000,
            'input_tokens' => 100, 'output_tokens' => 20, 'search_calls' => 1, 'created_at' => '2026-11-20 12:00:00']);
    }

    private function tariff(array $changes = []): int
    {
        return $this->service->saveTariff($this->actor, 10, $changes + ['revision' => 0, 'effective_month' => '2026-11',
            'markup_bps' => 2500, 'included_microusd' => 1000000, 'fx_chf_per_usd_ppm' => 900000,
            'fx_source' => 'Synthetic reviewed rate', 'reason' => 'Synthetic tariff evidence']);
    }

    private function reconciliation(array $changes = []): int
    {
        return $this->service->reconcile($this->actor, 10, $changes + ['month' => '2026-11', 'provider_reference' => 'Synthetic invoice November',
            'evidence_sha256' => str_repeat('a', 64), 'usage_ids' => ['one'], 'usage_microusd' => 3000000,
            'storage_microusd' => 2000000, 'storage_reviewed' => true, 'provider_invoice_reviewed' => true,
            'environment_allocation_reviewed' => true, 'reason' => 'Synthetic reviewed invoice']);
    }

    private function preview(): object
    {
        $tariff = $this->tariff(); $reconciliation = $this->reconciliation();
        $id = $this->service->preview($this->actor, 10, ['month' => '2026-11', 'tariff_id' => $tariff,
            'reconciliation_id' => $reconciliation, 'reason' => 'Synthetic monthly preview']);
        return DB::connection('clubunio')->table('clubora.platform_ai_billing_previews')->where('id', $id)->first();
    }

    private function assertStatus(int $status, callable $action): void
    {
        try { $action(); $this->fail('Expected rejection'); }
        catch (HttpException $e) { $this->assertSame($status, $e->getStatusCode()); }
    }

    public function test_report_separates_estimates_reserves_own_keys_and_legacy_attribution(): void
    {
        $this->usage('one');
        $this->usage('uncertain', ['state' => 'attention', 'actual_microusd' => null]);
        $this->usage('own', ['mode' => 'own', 'feature' => null]);
        $this->usage('other', ['tenant_id' => 20]);
        DB::connection('clubunio')->table('clubora.tenant_ai_stores')->insert(['tenant_id' => 10, 'state' => 'ready', 'usage_bytes' => 12345]);
        $report = $this->service->report($this->actor, 10, '2026-11');
        $this->assertCount(2, $report['groups']);
        $this->assertSame(2000000, $report['groups'][0]['estimated_microusd']);
        $this->assertSame(3000000, $report['groups'][0]['reserved_microusd']);
        $this->assertSame('legacy_unattributed', $report['groups'][1]['feature']);
        $this->assertSame(12345, $report['storage_last_observed_bytes']);
        $this->assertFalse($report['storage_is_monthly_cost']);
        $this->assertSame(['tariff_required', 'provider_reconciliation_required'], $report['readiness']);
        $this->assertCount(2, $this->service->dashboard($this->actor, '2026-11'));
        Http::assertNothingSent();
    }

    public function test_estimates_alone_never_create_billable_preview(): void
    {
        $this->usage('one'); $tariff = $this->tariff();
        $this->assertStatus(409, fn () => $this->service->preview($this->actor, 10, ['month' => '2026-11', 'tariff_id' => $tariff,
            'reconciliation_id' => 1, 'reason' => 'Synthetic preview attempt']));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_ai_billing_previews')->count());
    }

    public function test_reconciliation_excludes_other_clubs_own_keys_and_uncertain_calls(): void
    {
        $this->usage('one'); $this->usage('two', ['tenant_id' => 20]); $this->usage('own', ['mode' => 'own']);
        $this->usage('uncertain', ['state' => 'attention']);
        foreach (['two', 'own', 'uncertain'] as $id) $this->assertStatus(409, fn () => $this->reconciliation(['usage_ids' => ['one', $id]]));
        $id = $this->reconciliation();
        $this->assertSame($id, $this->reconciliation());
        $this->assertStatus(409, fn () => $this->reconciliation(['storage_microusd' => 3000000]));
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.platform_ai_reconciliations')->count());
    }

    public function test_month_must_be_closed_and_evidence_reviewed(): void
    {
        $this->assertStatus(409, fn () => $this->reconciliation(['month' => '2026-12']));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->reconciliation(['provider_invoice_reviewed' => false]);
    }

    public function test_tariff_rounding_is_integer_based_and_price_is_versioned(): void
    {
        $amounts = $this->service->calculate(5000000, ['markup_bps' => 2500, 'included_microusd' => 1000000, 'fx_chf_per_usd_ppm' => 900000]);
        $this->assertSame(450, $amounts['total_minor']);
        $this->assertSame(5000000, $amounts['selling_microusd']);
        $this->assertSame(0, $amounts['margin_microusd']);
        $this->tariff();
        $this->assertStatus(409, fn () => $this->tariff(['effective_month' => '2026-12']));
        $this->tariff(['revision' => 1, 'effective_month' => '2026-12', 'markup_bps' => 5000]);
        $this->assertSame(1, (int) $this->service->report($this->actor, 10, '2026-11')['tariff']->revision);
        $this->assertSame(2, (int) $this->service->report($this->actor, 10, '2026-12')['tariff']->revision);
        $this->assertSame(2, $this->service->report($this->actor, 10, '2026-11')['tariff_revision']);
    }

    public function test_preview_retry_is_idempotent_and_late_usage_blocks_stale_month(): void
    {
        $this->usage('one'); $preview = $this->preview();
        $id = $this->service->preview($this->actor, 10, ['month' => '2026-11', 'tariff_id' => $preview->tariff_id,
            'reconciliation_id' => $preview->reconciliation_id, 'reason' => 'Synthetic retry preview']);
        $this->assertSame((int) $preview->id, $id);
        $this->assertSame(450, (int) $preview->total_minor);
        $this->assertStatus(409, fn () => $this->tariff(['revision' => 1, 'effective_month' => '2026-10']));
        $this->usage('late');
        $this->assertSame(['usage_changed'], $this->service->report($this->actor, 10, '2026-11')['readiness']);
        $this->assertStatus(409, fn () => $this->service->preview($this->actor, 10, ['month' => '2026-11', 'tariff_id' => $preview->tariff_id,
            'reconciliation_id' => $preview->reconciliation_id, 'reason' => 'Synthetic stale preview']));
    }

    private function draftInput(object $preview): array
    {
        return ['confirmed' => true, 'expected_fingerprint' => $preview->fingerprint, 'description' => 'Synthetic AI usage November', 'reason' => 'Synthetic operator confirmation'];
    }

    private function remoteInvoice(object $preview): array
    {
        return ['name' => 'DRAFT-1', 'docstatus' => 0, 'customer' => 'CUSTOMER-10', 'company' => 'Synthetic Company',
            'currency' => 'CHF', 'custom_clubunio_owner_reference' => 'clubunio:owner:synthetic:ai:'.$preview->id,
            'items' => [['item_code' => 'AI-USAGE', 'qty' => 1, 'rate' => '4.50', 'amount' => '4.50']]];
    }

    public function test_invoice_is_owner_erp_draft_only_and_retry_never_duplicates(): void
    {
        $this->usage('one'); $preview = $this->preview(); $invoice = $this->remoteInvoice($preview);
        Http::fake(function ($request) use ($invoice) {
            if (str_contains($request->url(), '/Customer/')) return Http::response(['data' => ['custom_clubunio_owner_reference' => 'clubunio:owner:synthetic:tenant:10']]);
            if ($request->method() === 'GET') return Http::response(['data' => []]);
            $this->assertSame(0, $request['docstatus']); $this->assertSame('CUSTOMER-10', $request['customer']);
            return Http::response(['data' => $invoice]);
        });
        $result = $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview));
        $this->assertSame('drafted', $result->status);
        $this->assertSame('DRAFT-1', $result->invoice_id);
        $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview));
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/method/') || !str_starts_with($r->url(), 'https://owner-erp.example.test/'));
    }

    public function test_uncertain_invoice_post_is_never_automatically_repeated(): void
    {
        $this->usage('one'); $preview = $this->preview();
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/Customer/')) return Http::response(['data' => ['custom_clubunio_owner_reference' => 'clubunio:owner:synthetic:tenant:10']]);
            if ($request->method() === 'GET') return Http::response(['data' => []]);
            return Http::response([], 504);
        });
        $this->assertStatus(502, fn () => $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview)));
        $this->assertSame('attention', DB::connection('clubunio')->table('clubora.platform_ai_invoice_deliveries')->value('status'));
        $this->assertStatus(409, fn () => $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview)));
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST'));
    }

    public function test_cross_tenant_invoice_and_destination_changes_are_blocked(): void
    {
        $this->usage('one'); $preview = $this->preview();
        $this->assertStatus(404, fn () => $this->service->sendDraft($this->actor, 20, $preview->id, $this->draftInput($preview)));
        config(['clubunio-owner-erpnext.origin' => 'https://different.example.test']);
        $this->assertStatus(409, fn () => $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview)));
        Http::assertNothingSent();
    }

    public function test_uncertain_invoice_can_be_linked_after_reference_lookup_without_posting_again(): void
    {
        $this->usage('one'); $preview = $this->preview();
        DB::connection('clubunio')->table('clubora.platform_ai_invoice_deliveries')->insert(['preview_id' => $preview->id, 'tenant_id' => 10,
            'origin' => 'https://owner-erp.example.test', 'reference' => 'clubunio:owner:synthetic:ai:'.$preview->id, 'customer_id' => 'CUSTOMER-10',
            'company' => 'Synthetic Company', 'item_code' => 'AI-USAGE', 'status' => 'attention', 'actor_id' => 1, 'updated_at' => now()]);
        $invoice = $this->remoteInvoice($preview);
        Http::fake(function ($request) use ($invoice) {
            if (str_contains($request->url(), '/Customer/')) return Http::response(['data' => ['custom_clubunio_owner_reference' => 'clubunio:owner:synthetic:tenant:10']]);
            return Http::response(['data' => str_contains($request->url(), '/DRAFT-1') ? $invoice : [['name' => 'DRAFT-1']]]);
        });
        $result = $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview));
        $this->assertSame('drafted', $result->status);
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
    }

    public function test_remote_submitted_invoice_or_changed_amount_is_not_accepted_as_matching_draft(): void
    {
        $this->usage('one'); $preview = $this->preview();
        $invoice = $this->remoteInvoice($preview); $invoice['docstatus'] = 1;
        Http::fake(function ($request) use ($invoice) {
            if (str_contains($request->url(), '/Customer/')) return Http::response(['data' => ['custom_clubunio_owner_reference' => 'clubunio:owner:synthetic:tenant:10']]);
            return Http::response(['data' => str_contains($request->url(), '/DRAFT-1') ? $invoice : [['name' => 'DRAFT-1']]]);
        });
        $this->assertStatus(409, fn () => $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview)));
        $this->assertSame('attention', DB::connection('clubunio')->table('clubora.platform_ai_invoice_deliveries')->value('status'));
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
    }

    public function test_own_project_storage_is_not_implicitly_passed_through_and_external_ledger_is_separate(): void
    {
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.mobile_ai_work (tenant_id integer,provider text,operation text,state text,actual_microusd integer,reserved_microusd integer,created_at text)');
        $db->table('clubora.mobile_ai_work')->insert([
            ['tenant_id' => 10, 'provider' => 'azure_openai', 'operation' => 'correct', 'state' => 'succeeded', 'actual_microusd' => 250000, 'reserved_microusd' => 1000000, 'created_at' => '2026-11-20 12:00:00'],
            ['tenant_id' => 10, 'provider' => 'openai', 'operation' => 'correct', 'state' => 'succeeded', 'actual_microusd' => 250000, 'reserved_microusd' => 1000000, 'created_at' => '2026-11-20 12:00:00'],
            ['tenant_id' => 10, 'provider' => 'openai_receipt', 'operation' => 'expense_ocr', 'state' => 'succeeded', 'actual_microusd' => 250000, 'reserved_microusd' => 0, 'created_at' => '2026-11-20 12:00:00'],
            ['tenant_id' => 10, 'provider' => 'openai_training', 'operation' => 'training_generate', 'state' => 'succeeded', 'actual_microusd' => 250000, 'reserved_microusd' => 0, 'created_at' => '2026-11-20 12:00:00'],
        ]);
        $report = $this->service->report($this->actor, 10, '2026-11');
        $this->assertCount(1, $report['external_provider_groups']);
        $this->assertFalse($report['external_provider_groups'][0]['billable']);
        $this->assertSame(250000, $report['external_provider_groups'][0]['estimated_microusd']);
        $this->assertStatus(409, fn () => $this->reconciliation(['usage_ids' => [], 'usage_microusd' => 0, 'storage_microusd' => 1000000]));
    }

    public function test_role_revocation_and_disabled_drafts_fail_before_external_requests(): void
    {
        $this->usage('one'); $preview = $this->preview();
        config(['clubunio-ai-billing.erpnext_drafts_enabled' => false]);
        $this->assertStatus(503, fn () => $this->service->sendDraft($this->actor, 10, $preview->id, $this->draftInput($preview)));
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->assertStatus(403, fn () => $this->service->report($this->actor, 10, '2026-11'));
        $this->assertStatus(403, fn () => $this->tariff());
        Http::assertNothingSent();
    }

    public function test_club_admin_report_is_tenant_scoped_and_hides_operator_evidence_and_tariffs(): void
    {
        config(['clubunio-tenant-ai.enabled' => true]);
        $this->usage('one'); $preview = $this->preview();
        $db = DB::connection('clubunio');
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 10, 'account_id' => 2, 'role' => 'admin']);
        $clubAdmin = Account::findOrFail(2);
        $report = $this->service->clubReport($clubAdmin, Tenant::findOrFail(10), '2026-11');
        $this->assertSame(['total_minor' => 450, 'currency' => 'CHF', 'month' => '2026-11'], $report['preview']);
        foreach (['tariff', 'reconciliation', 'delivery', 'fingerprint', 'reconciliation_scope'] as $key) $this->assertArrayNotHasKey($key, $report);
        $this->assertStringNotContainsString('Synthetic reviewed invoice', json_encode($report));
        $this->assertStatus(403, fn () => $this->service->clubReport($clubAdmin, Tenant::findOrFail(20), '2026-11'));
        $db->table('clubora.tenant_accounts')->update(['role' => 'trainer']);
        $this->assertStatus(403, fn () => $this->service->clubReport($clubAdmin, Tenant::findOrFail(10), '2026-11'));
    }

    public function test_billing_rejects_both_impersonation_contexts_before_writes_or_provider_calls(): void
    {
        request()->attributes->set('clubunio_impersonation',(object)['target_id'=>2]);
        $this->assertStatus(403,fn ()=>$this->tariff());
        $this->assertStatus(403,fn ()=>$this->service->report($this->actor,10,'2026-11'));
        request()->attributes->remove('clubunio_impersonation');
        $this->withSession([\App\ClubUnio\Services\ImpersonationService::KEY=>['synthetic'=>true]]);
        request()->setLaravelSession($this->app['session.store']);
        $this->assertStatus(403,fn ()=>$this->tariff());
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.platform_ai_tariffs')->count());
        Http::assertNothingSent();
    }

    public function test_azure_receipt_ledger_is_not_mislabelled_as_chat_or_mirrored_openai_usage(): void
    {
        $db=DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.mobile_ai_work (tenant_id integer,provider text,operation text,state text,actual_microusd integer,reserved_microusd integer,created_at text)');
        $db->table('clubora.mobile_ai_work')->insert(['tenant_id'=>10,'provider'=>'azure_document_intelligence','operation'=>'expense_ocr',
            'state'=>'succeeded','actual_microusd'=>250000,'reserved_microusd'=>1000000,'created_at'=>'2026-11-20 12:00:00']);
        $groups=$this->service->report($this->actor,10,'2026-11')['external_provider_groups'];
        $this->assertCount(1,$groups);
        $this->assertSame('expense_ocr',$groups[0]['feature']);
        $this->assertFalse($groups[0]['billable']);
    }

    public function test_actual_provider_statement_binds_reconciliation_and_newer_costs_block_invoice_dispatch(): void
    {
        $db=DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.tenant_ai_connections (tenant_id INTEGER PRIMARY KEY,project_id TEXT,mode TEXT,revision INTEGER)');
        $db->statement('CREATE TABLE clubora.platform_openai_costs_connection (id INTEGER PRIMARY KEY,encrypted_key TEXT,key_hash TEXT,enabled INTEGER,revision INTEGER,actor_id INTEGER,updated_at TEXT)');
        $db->statement('CREATE TABLE clubora.platform_openai_cost_statements (id INTEGER PRIMARY KEY AUTOINCREMENT,tenant_id INTEGER,month TEXT,project_id TEXT,currency TEXT,total_usd TEXT,total_microusd INTEGER,has_credits INTEGER,fingerprint TEXT,snapshot TEXT,actor_id INTEGER,created_at TEXT)');
        $db->table('clubora.tenant_ai_connections')->insert(['tenant_id'=>10,'project_id'=>'proj_synthetic','mode'=>'clubunio','revision'=>1]);
        $costs=app(\App\ClubUnio\Services\PlatformOpenAiCosts::class);
        $costs->save($this->actor,['admin_key'=>'sk-admin-synthetic_accounting_key','enabled'=>true,'revision'=>0]);
        $start=\Carbon\CarbonImmutable::parse('2026-11-01','UTC')->timestamp; $buckets=[];
        for ($day=0;$day<30;$day++) $buckets[]=['object'=>'bucket','start_time'=>$start+$day*86400,'end_time'=>$start+($day+1)*86400,'results'=>[]];
        $buckets[0]['results'][]=['object'=>'organization.costs.result','project_id'=>'proj_synthetic','line_item'=>'usage-and-storage','amount'=>['value'=>'5','currency'=>'usd']];
        $page=['object'=>'page','data'=>$buckets,'has_more'=>false,'next_page'=>null];
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::response($page)]);
        $statement=$costs->fetch($this->actor,Tenant::findOrFail(10),'2026-11');
        $this->usage('one');
        $reconciliation=$this->reconciliation(['provider_statement_id'=>$statement->id,'provider_reference'=>null,'evidence_sha256'=>null,
            'allocation_reason'=>'Reviewed actual provider charges and separate test allocation']);
        $bound=$db->table('clubora.platform_ai_reconciliations')->where('id',$reconciliation)->first();
        $this->assertSame($statement->fingerprint,$bound->evidence_sha256);
        $this->assertSame($statement->id,json_decode($bound->snapshot,true)['provider_statement']['id']);
        $tariff=$this->tariff();
        $previewId=$this->service->preview($this->actor,10,['month'=>'2026-11','tariff_id'=>$tariff,'reconciliation_id'=>$reconciliation,'reason'=>'Reviewed actual monthly allocation']);
        $preview=$db->table('clubora.platform_ai_billing_previews')->where('id',$previewId)->first();
        $page['data'][0]['results'][0]['amount']['value']='4.5';
        Http::swap((new \Illuminate\Http\Client\Factory)->preventStrayRequests());
        Http::fake(['https://api.openai.com/v1/organization/projects/proj_synthetic'=>Http::response(['id'=>'proj_synthetic']),
            'https://api.openai.com/v1/organization/costs*'=>Http::response($page)]);
        $costs->fetch($this->actor,Tenant::findOrFail(10),'2026-11');
        $this->assertContains('provider_statement_changed',$this->service->report($this->actor,10,'2026-11')['readiness']);
        $this->assertStatus(409,fn ()=>$this->service->sendDraft($this->actor,10,$previewId,$this->draftInput($preview)));
        $this->assertSame(0,$db->table('clubora.platform_ai_invoice_deliveries')->count());
        Http::assertNotSent(fn ($request)=>str_contains($request->url(),'owner-erp.example.test'));
    }
}
