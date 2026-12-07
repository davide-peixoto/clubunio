<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\AccountingAdapter;
use App\ClubUnio\Integrations\Accounting\AccountingAdapterRegistry;
use App\ClubUnio\Models\{Account, Expense, Invoice, Tenant};
use App\ClubUnio\Resources\ErpNextDocumentActions;
use App\ClubUnio\Resources\InvoiceResource\Pages\ViewInvoice;
use App\ClubUnio\Services\{BexioInvoiceTransferService, ErpNextExpenseTransferService, ErpNextInvoiceTransferService};
use Filament\Facades\Filament;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

final class AccountingAdapterUiDelegationTest extends TestCase
{
    private object $registry;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'], 'clubunio-accounting-framework.enabled' => false]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY,accounting_provider TEXT);INSERT INTO clubora.tenants VALUES(42,'erpnext');CREATE TABLE clubora.erpnext_invoice_transfers(tenant_id INTEGER,invoice_id INTEGER,state TEXT);");
        Filament::setCurrentPanel(Filament::getPanel('clubunio'));
        $this->actingAs((new Account)->forceFill(['id' => 12, 'active' => true]), 'clubunio');
        Filament::setTenant(Tenant::findOrFail(42));
        $this->registry = new class {
            public int $calls = 0;
            public function forTenant(Tenant $tenant): AccountingAdapter { $this->calls++; return (new AccountingAdapterRegistry)->forTenant($tenant); }
        };
        $this->app->instance(AccountingAdapterRegistry::class, $this->registry);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    public function test_erpnext_first_invoice_action_delegates_through_registry_with_same_revision(): void
    {
        $invoice = (new Invoice)->forceFill(['id' => 77, 'tenant_id' => 42, 'revision' => 3]);
        $this->mock(ErpNextInvoiceTransferService::class)->shouldReceive('transfer')->once()
            ->withArgs(fn ($actor, $tenant, $id, $revision) => $actor->id === 12 && $tenant->id === 42 && $id === 77 && $revision === 3)
            ->andReturn((object) ['state' => 'pending']);
        $action = ErpNextDocumentActions::invoice(fn () => $invoice)[0];
        $this->assertTrue($action->isConfirmationRequired());
        ($action->getActionFunction())();
        $this->assertSame(1, $this->registry->calls);
        Http::assertNothingSent();
    }

    public function test_erpnext_existing_invoice_resume_and_expense_keep_original_service(): void
    {
        DB::connection('clubunio')->table('clubora.erpnext_invoice_transfers')->insert(['tenant_id' => 42, 'invoice_id' => 77, 'state' => 'pending']);
        $invoice = (new Invoice)->forceFill(['id' => 77, 'tenant_id' => 42, 'revision' => 3]);
        $expense = (new Expense)->forceFill(['id' => 88, 'tenant_id' => 42, 'revision' => 4]);
        $this->mock(ErpNextInvoiceTransferService::class)->shouldReceive('transfer')->once()->andReturn((object) ['state' => 'pending']);
        $this->mock(ErpNextExpenseTransferService::class)->shouldReceive('transfer')->once()->andReturn((object) ['state' => 'pending']);
        (ErpNextDocumentActions::invoice(fn () => $invoice)[0]->getActionFunction())();
        (ErpNextDocumentActions::expense(fn () => $expense)[0]->getActionFunction())();
        $this->assertSame(0, $this->registry->calls);
        Http::assertNothingSent();
    }

    public function test_bexio_handler_retains_form_wrapper_and_passes_confirmed_revision_to_adapter(): void
    {
        DB::connection('clubunio')->table('clubora.tenants')->update(['accounting_provider' => 'bexio']);
        $page = new ViewInvoice;
        $page->record = (new Invoice)->forceFill(['id' => 77, 'tenant_id' => 42, 'revision' => 2]);
        $this->mock(BexioInvoiceTransferService::class)->shouldReceive('transfer')->once()
            ->withArgs(fn ($actor, $tenant, $id, $revision) => $actor->id === 12 && $tenant->id === 42 && $id === 77 && $revision === 3)
            ->andThrow(new \Symfony\Component\HttpKernel\Exception\HttpException(409));
        $actions = collect((new \ReflectionMethod(ViewInvoice::class, 'getHeaderActions'))->invoke($page));
        $action = $actions->first(fn ($action) => $action->getName() === 'sendBexio');
        ($action->getActionFunction())(['revision' => 3]);
        $this->assertSame(1, $this->registry->calls);
        Http::assertNothingSent();
    }
}
