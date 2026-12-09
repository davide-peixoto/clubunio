<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\AccountingConnections;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AdmissionContributionService;
use App\ClubUnio\Services\BexioInvoiceImportService;
use App\ClubUnio\Services\BexioInvoiceTransferService;
use App\ClubUnio\Services\BexioSandboxDispatchService;
use App\ClubUnio\Services\BexioSandboxRecipientService;
use App\ClubUnio\Services\ModulePermissionService;
use App\ClubUnio\Services\SyncWorkService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AccountingFrameworkTransferEntryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-integration-platform.enabled' => true, 'clubunio-accounting-framework.enabled' => true]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY,accounting_provider TEXT);INSERT INTO clubora.tenants VALUES(10,'bexio');CREATE TABLE clubora.erpnext_invoice_transfers(tenant_id INTEGER,invoice_id INTEGER);CREATE TABLE clubora.bexio_sandbox_dispatches(id INTEGER PRIMARY KEY,tenant_id INTEGER,kind TEXT,invoice_id INTEGER,state TEXT);CREATE TABLE clubora.invoices(id INTEGER PRIMARY KEY,tenant_id INTEGER,active INTEGER,legacy_id INTEGER,bexio_invoice_id TEXT,revision INTEGER,workflow_status_id INTEGER);INSERT INTO clubora.invoices VALUES(7,10,1,NULL,NULL,3,1);CREATE TABLE clubora.invoice_workflow_statuses(id INTEGER PRIMARY KEY,tenant_id INTEGER,code TEXT);INSERT INTO clubora.invoice_workflow_statuses VALUES(1,10,'released');");
        $this->mock(BexioInvoiceImportService::class)->shouldReceive('assertWritable')->andReturnNull();
        $this->app->instance(ModulePermissionService::class, new class {
            public function authorize(Account $actor, Tenant $tenant, string $module, string $ability): void {}
        });
        $this->mock(AdmissionContributionService::class)->shouldReceive('assertInvoice')->andReturnNull();
        $this->mock(BexioSandboxDispatchService::class)->shouldReceive('authorize')->andReturnNull();
        $this->app->instance(AccountingConnections::class, new class {
            public function assertBound(Tenant $tenant, string $provider): void { abort(409, 'missing_or_stale_accounting_binding'); }
        });
        Http::preventStrayRequests();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    public function test_direct_and_queued_bexio_entries_require_binding_before_new_write(): void
    {
        $this->mock(SyncWorkService::class)->shouldNotReceive('run');
        $this->mock(BexioSandboxRecipientService::class)->shouldNotReceive('prepare');
        foreach (['transfer', 'transferNow'] as $method) {
            try { app(BexioInvoiceTransferService::class)->$method(new Account, Tenant::findOrFail(10), 7, 3); $this->fail('Framework binding bypassed'); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { $this->assertSame('missing_or_stale_accounting_binding', $error->getMessage()); }
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')->count());
        Http::assertNothingSent();
    }

    public function test_framework_disabled_keeps_existing_queued_entry_behavior(): void
    {
        config(['clubunio-accounting-framework.enabled' => false]);
        $result = (object) ['state' => 'pending'];
        $this->mock(SyncWorkService::class)->shouldReceive('run')->once()->andReturn($result);
        $this->assertSame($result, app(BexioInvoiceTransferService::class)->transfer(new Account, Tenant::findOrFail(10), 7, 3));
    }

    public function test_historical_reconciliation_does_not_require_new_binding(): void
    {
        DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')->insert(['id' => 1, 'tenant_id' => 10, 'kind' => 'invoice', 'invoice_id' => 7, 'state' => 'uncertain']);
        app(BexioSandboxDispatchService::class)->shouldReceive('reconcile')->once()->andReturnNull();
        $result = app(BexioInvoiceTransferService::class)->transferNow(new Account, Tenant::findOrFail(10), 7, 3);
        $this->assertSame('uncertain', $result->state);
        Http::assertNothingSent();
    }
}
