<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\InvoicePaymentService;
use App\ClubUnio\Models\BexioBalance;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Services\InvoiceTaxService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class InvoicePaymentSimulationTest extends TestCase
{
    private function invoice(string $code = 'O'): Invoice
    {
        $invoice = new Invoice;
        $invoice->forceFill(['id' => 7, 'tenant_id' => 10, 'active' => true, 'revision' => 2, 'workflow_status_id' => null, 'bexio_invoice_id' => null]);
        $status = new class extends Model {};
        $status->forceFill(['tenant_id' => 10, 'code' => $code]);
        $invoice->setRelation('status', $status)->setRelation('bexioBalance', null)->setRelation('workflowStatus', null);

        return $invoice;
    }

    private function connection(): IntegrationConnection
    {
        $row = new IntegrationConnection;
        $row->forceFill(['id' => 3, 'tenant_id' => 10, 'provider' => 'stripe', 'mode' => 'simulation', 'status' => 'ready']);

        return $row;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'], 'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora; CREATE TABLE clubora.integration_connections(id integer primary key,tenant_id integer,provider text,mode text,status text); CREATE TABLE clubora.integration_payment_attempts(id integer primary key,tenant_id integer,connection_id integer,invoice_id integer,reference text,amount_minor integer,currency text,provider text,status text,created_at text,updated_at text,UNIQUE(tenant_id,connection_id,reference));");
        $this->mock(InvoiceTaxService::class)->shouldReceive('summary')->andReturn(['total_cents' => 12345]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    public function test_stable_simulation_does_not_mutate_invoice_or_send_http(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $invoice = $this->invoice();
        $before = $invoice->getAttributes();
        $service = app(InvoicePaymentService::class);
        $one = $service->simulate($invoice);
        $two = $service->simulate($invoice);
        $this->assertSame($one['reference'], $two['reference']);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertNull($one['checkout_url']);
        $this->assertSame('simulation', $one['mode']);
        $this->assertSame(12345, $one['amount_minor']);
        $this->assertSame($before, $invoice->getAttributes());
        Http::assertNothingSent();
    }

    public function test_paid_cancelled_inactive_and_unconfirmed_partial_are_not_payable(): void
    {
        $service = app(InvoicePaymentService::class);
        foreach (['paid', 'cancelled'] as $status) {
            $this->assertFalse($service->metadata($this->invoice($status))['eligible']);
        }
        $invoice = $this->invoice();
        $invoice->active = false;
        $this->assertFalse($service->metadata($invoice)['eligible']);
        $invoice = $this->invoice();
        $invoice->bexio_invoice_id = 123;
        $this->assertFalse($service->metadata($invoice)['available']);
    }

    public function test_foreign_balance_and_status_are_rejected(): void
    {
        $service = app(InvoicePaymentService::class);
        $invoice = $this->invoice();
        $invoice->status->tenant_id = 20;
        $this->assertFalse($service->metadata($invoice)['eligible']);
        $invoice = $this->invoice('16');
        $balance = new BexioBalance;
        $balance->forceFill(['tenant_id' => 20, 'remaining_cents' => 500]);
        $invoice->setRelation('bexioBalance', $balance);
        $this->assertFalse($service->metadata($invoice)['available']);
    }

    public function test_no_connection_is_visible_but_fails_closed_for_checkout(): void
    {

        $service = app(InvoicePaymentService::class);
        $this->assertSame('not_configured', $service->metadata($this->invoice())['reason']);
        try {
            $service->simulate($this->invoice());
            $this->fail('Missing connection accepted');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_partial_amount_uses_authoritative_balance_only(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $invoice = $this->invoice('16');
        $balance = new BexioBalance;
        $invoice->bexio_invoice_id = 23;
        $balance->forceFill(['tenant_id' => 10, 'remote_id' => '23', 'remaining_cents' => 345, 'total_cents' => 12345, 'observed_at' => now()]);
        $invoice->setRelation('bexioBalance', $balance);
        $this->assertSame(345, app(InvoicePaymentService::class)->simulate($invoice)['amount_minor']);
    }

    public function test_stale_remote_balance_and_erpnext_links_fail_closed(): void
    {
        $invoice = $this->invoice('16');
        $invoice->bexio_invoice_id = 23;
        $balance = new BexioBalance;
        $balance->forceFill(['tenant_id' => 10, 'remote_id' => '23', 'remaining_cents' => 345, 'total_cents' => 12345, 'observed_at' => now()->subMinutes(16)]);
        $invoice->setRelation('bexioBalance', $balance);
        $this->assertFalse(app(InvoicePaymentService::class)->metadata($invoice)['available']);
        DB::connection('clubunio')->unprepared('CREATE TABLE clubora.erpnext_invoice_transfers(tenant_id integer,invoice_id integer); INSERT INTO clubora.erpnext_invoice_transfers VALUES(10,7);');
        $this->assertFalse(app(InvoicePaymentService::class)->metadata($this->invoice())['available']);
    }
}
