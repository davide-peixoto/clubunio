<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioInvoiceImportService;
use App\ClubUnio\Services\BexioInvoiceImportWorkService;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\SyncWorkService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BexioInvoiceImportWorkTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    private Account $actor;

    private BexioInvoiceImportWorkService $work;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-bexio-invoices.allow_reads' => true, 'clubunio-bexio-invoices.automatic' => false]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $this->db->unprepared(<<<'SQL'
CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY,slug TEXT,name TEXT,accounting_provider TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.accounts(id INTEGER PRIMARY KEY,username TEXT,display_name TEXT,password TEXT,active INTEGER,api_only INTEGER,created_at TEXT,updated_at TEXT);
CREATE TABLE clubora.tenant_accounts(tenant_id INTEGER,account_id INTEGER,role TEXT);
CREATE TABLE clubora.sync_work_items(id INTEGER PRIMARY KEY,tenant_id INTEGER,operation TEXT,object_id INTEGER,deduplication_key TEXT,
 connection_hash TEXT,encrypted_payload TEXT,created_by INTEGER,state TEXT DEFAULT 'pending',revision INTEGER DEFAULT 1,
 attempts INTEGER DEFAULT 0,lease_token TEXT,lease_until TEXT,error_code TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE clubora.sync_work_events(id INTEGER PRIMARY KEY,work_item_id INTEGER,actor_id INTEGER,event TEXT,code TEXT,encrypted_note TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE clubora.bexio_invoice_imports(id INTEGER PRIMARY KEY,tenant_id INTEGER,connection_hash TEXT,state TEXT,
 document_nr TEXT,remote_id TEXT,contact_id TEXT,contact_number TEXT,attention_code TEXT,observed_at TEXT);
SQL);
        $this->tenant = Tenant::create(['slug' => 'synthetic', 'name' => 'Synthetic Club', 'accounting_provider' => 'bexio']);
        $this->actor = new Account;
        $this->actor->forceFill(['active' => true, 'api_only' => false, 'username' => 'synthetic@example.invalid'])->save();
        $this->db->table('clubora.tenant_accounts')->insert(['tenant_id' => $this->tenant->id, 'account_id' => $this->actor->id, 'role' => 'admin']);
        $this->mock(BexioSandboxFixtureService::class, function ($mock) {
            $mock->shouldReceive('optionalConnectionHash', 'connectionHash')->andReturn('bound-test-connection');
        });
        $this->work = app(BexioInvoiceImportWorkService::class);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function importResult(array $values): array
    {
        return $values + ['run_id' => 1, 'state' => 'completed', 'complete' => true, 'cursor' => 0,
            'pages' => 1, 'error_code' => null, 'imported' => 0, 'updated' => 0, 'preserved' => 0, 'attention_total' => 0];
    }

    public function test_archived_invoice_ownership_remains_tenant_scoped(): void
    {
        $this->db->statement('CREATE TABLE clubora.invoices(id integer primary key, tenant_id integer, active boolean)');
        $this->db->table('clubora.invoices')->insert([
            ['id' => 51, 'tenant_id' => $this->tenant->id, 'active' => false],
            ['id' => 52, 'tenant_id' => $this->tenant->id + 1, 'active' => false],
        ]);
        $this->mock(BexioInvoiceImportService::class)->shouldReceive('providerOwned')->once()
            ->withArgs(fn ($tenant, $id) => $tenant->id === $this->tenant->id && $id === 51)->andReturnFalse();
        $this->assertFalse($this->work->providerOwned($this->actor, $this->tenant, 51));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->work->providerOwned($this->actor, $this->tenant, 52);
    }

    public function test_queuing_is_idempotent_while_pending_and_does_not_call_provider(): void
    {
        $id = $this->work->request($this->actor, $this->tenant);
        $this->assertSame($id, $this->work->request($this->actor, $this->tenant));
        $this->assertSame(1, app(SyncWorkService::class)->table()->count());
        $this->assertFalse($this->work->runOne());
        Http::assertNothingSent();
    }

    public function test_committed_partial_batch_queues_continuation_and_finishes_current_job(): void
    {
        $this->mock(BexioInvoiceImportService::class, fn ($mock) => $mock->shouldReceive('run')->once()
            ->withArgs(fn ($actor, $tenant, $hash, $size, $pages) => $hash === 'bound-test-connection' && $size === 10 && $pages === 1)
            ->andReturn($this->importResult(['state' => 'pending', 'complete' => false, 'cursor' => 10])));
        $id = $this->work->request($this->actor, $this->tenant);
        $result = app(SyncWorkService::class)->runInvoiceImport($this->actor, $this->tenant, $id);
        $this->assertSame(10, $result['cursor']);
        $this->assertSame('succeeded', app(SyncWorkService::class)->table()->find($id)->state);
        $this->assertSame(1, app(SyncWorkService::class)->table()->where('state', 'pending')->count());
        Http::assertNothingSent();
    }

    public function test_failed_page_is_attention_and_does_not_create_a_new_job(): void
    {
        $this->mock(BexioInvoiceImportService::class, fn ($mock) => $mock->shouldReceive('run')->once()
            ->andReturn($this->importResult(['state' => 'attention', 'complete' => false, 'pages' => 0, 'error_code' => 'read_or_page_failed'])));
        $id = $this->work->request($this->actor, $this->tenant);
        app(SyncWorkService::class)->runInvoiceImport($this->actor, $this->tenant, $id);
        $this->assertSame(1, app(SyncWorkService::class)->table()->count());
        $this->assertSame('attention', app(SyncWorkService::class)->table()->find($id)->state);
        $this->assertSame('invoice_import_attention', app(SyncWorkService::class)->table()->find($id)->error_code);
    }

    public function test_attention_is_paginated_and_scoped_to_current_club_and_connection(): void
    {
        for ($i = 1; $i <= 23; $i++) {
            $this->db->table('clubora.bexio_invoice_imports')->insert(['id' => $i,
                'tenant_id' => $this->tenant->id, 'connection_hash' => 'bound-test-connection', 'state' => 'attention', 'document_nr' => 'Synthetic '.$i]);
        }
        $this->db->table('clubora.bexio_invoice_imports')->insert(['tenant_id' => 999, 'connection_hash' => 'bound-test-connection', 'state' => 'attention', 'document_nr' => 'Foreign']);
        $this->db->table('clubora.bexio_invoice_imports')->insert(['tenant_id' => $this->tenant->id, 'connection_hash' => 'different-company', 'state' => 'attention', 'document_nr' => 'Different']);
        $page = $this->work->attention($this->actor, $this->tenant, 2);
        $this->assertSame(23, $page->total());
        $this->assertCount(3, $page->items());
        $this->assertSame('Synthetic 3', $page->items()[0]->document_nr);
    }

    public function test_revoked_role_or_foreign_club_cannot_start_import(): void
    {
        $other = Tenant::create(['slug' => 'other', 'name' => 'Other', 'accounting_provider' => 'bexio']);
        $this->assertFalse($this->work->available($this->actor, $other));
        $this->db->table('clubora.tenant_accounts')->update(['role' => 'trainer']);
        $this->assertFalse($this->work->available($this->actor, $this->tenant));
        $this->expectException(HttpException::class);
        $this->work->request($this->actor, $this->tenant);
    }
}
