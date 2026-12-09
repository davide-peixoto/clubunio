<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\InvoicePaymentService;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Integrations\Payments\RoutedPaymentAttempts;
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
        $statusId = $code === '16' ? 2 : 1;
        DB::connection('clubunio')->table('clubora.invoices')->where('id', 7)->update(['status_id' => $statusId]);
        $invoice->forceFill(['id' => 7, 'tenant_id' => 10, 'active' => true, 'revision' => 2, 'status_id' => $statusId,
            'invoice_category_id' => 1, 'workflow_status_id' => null, 'bexio_invoice_id' => null, 'member_id' => null, 'season_id' => null]);
        $status = new class extends Model {};
        $status->forceFill(['tenant_id' => 10, 'code' => $code]);
        $invoice->setRelation('status', $status)->setRelation('bexioBalance', null)->setRelation('workflowStatus', null);

        return $invoice;
    }

    private function connection(): IntegrationConnection
    {
        $row = new IntegrationConnection;
        $row->forceFill(['id' => 3, 'tenant_id' => 10, 'provider' => 'stripe', 'mode' => 'simulation', 'status' => 'ready', 'revision' => 1, 'updated_by' => 1]);

        return $row;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner');
INSERT INTO clubora.tenants VALUES(10,'One');
INSERT INTO clubora.platform_admins VALUES(1,1);
CREATE TABLE clubora.invoice_categories(id integer PRIMARY KEY,tenant_id integer,active boolean,code text);
INSERT INTO clubora.invoice_categories VALUES(1,10,1,'other');
CREATE TABLE clubora.invoice_statuses(id integer PRIMARY KEY,tenant_id integer,code text);
INSERT INTO clubora.invoice_statuses VALUES(1,10,'O'),(2,10,'16');
CREATE TABLE clubora.invoices(id integer PRIMARY KEY,tenant_id integer,active boolean,revision integer,status_id integer,invoice_category_id integer,workflow_status_id integer,bexio_invoice_id integer,member_id integer,season_id integer);
INSERT INTO clubora.invoices VALUES(7,10,1,2,1,1,NULL,NULL,NULL,NULL);
CREATE TABLE clubora.invoice_lines(id integer PRIMARY KEY,tenant_id integer,invoice_id integer,active boolean,contribution boolean);
INSERT INTO clubora.invoice_lines VALUES(1,10,7,1,0);
CREATE TABLE clubora.bexio_balances(id integer PRIMARY KEY,tenant_id integer,object_id integer,object_type text,remote_id text,remaining_cents integer,total_cents integer,observed_at text);
SQL);
        foreach (['2026_12_06_010000_integration_platform.php', '2026_12_06_010010_integration_payment_attempts.php',
            '2026_12_07_020000_payment_routing.php', '2026_12_07_020010_payment_attempt_routes.php'] as $migration) {
            (require database_path('clubunio/'.$migration))->up();
        }
        $this->mock(InvoiceTaxService::class)->shouldReceive('summary')->andReturn(['total_cents' => 12345]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function enableGeneral(int $connectionId = 3): void
    {
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->insert([
            'tenant_id' => 10, 'mode' => 'simulation', 'purpose' => 'general_invoice', 'online_mode' => 'enabled',
            'connection_id' => $connectionId, 'capabilities' => '["payment.checkout.create"]', 'revision' => 1, 'updated_by' => 1,
        ]);
    }

    public function test_stable_simulation_does_not_mutate_invoice_or_send_http(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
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
        $this->enableGeneral();
        $invoice = $this->invoice('16');
        $balance = new BexioBalance;
        $invoice->bexio_invoice_id = 23;
        DB::connection('clubunio')->table('clubora.invoices')->where('id', 7)->update(['bexio_invoice_id' => 23]);
        $balance->forceFill(['tenant_id' => 10, 'remote_id' => '23', 'remaining_cents' => 345, 'total_cents' => 12345, 'observed_at' => now()]);
        DB::connection('clubunio')->table('clubora.bexio_balances')->insert($balance->getAttributes() + ['object_id' => 7, 'object_type' => 'invoice']);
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

    private function assertCheckoutBlocked(callable $action): void
    {
        try {
            $action();
            $this->fail('Unsafe checkout was accepted');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_disabled_membership_fees_cannot_use_enabled_general_invoice_or_default_provider(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->insert([
            ['tenant_id' => 10, 'mode' => 'simulation', 'purpose' => 'membership_fee', 'online_mode' => 'disabled',
                'connection_id' => null, 'capabilities' => '["payment.checkout.create"]', 'revision' => 1, 'updated_by' => 1],
            ['tenant_id' => 10, 'mode' => 'simulation', 'purpose' => 'default', 'online_mode' => 'enabled',
                'connection_id' => 3, 'capabilities' => '["payment.checkout.create"]', 'revision' => 1, 'updated_by' => 1],
        ]);
        DB::connection('clubunio')->table('clubora.invoice_lines')->update(['contribution' => true]);
        $invoice = $this->invoice();
        $this->assertFalse(app(InvoicePaymentService::class)->metadata($invoice)['available']);
        $this->assertCheckoutBlocked(fn () => app(InvoicePaymentService::class)->simulate($invoice));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.invoices')->count());
        Http::assertNothingSent();
    }

    public function test_enabled_default_never_replaces_an_absent_invoice_purpose_policy(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->insert([
            'tenant_id' => 10, 'mode' => 'simulation', 'purpose' => 'default', 'online_mode' => 'enabled',
            'connection_id' => 3, 'capabilities' => '["payment.checkout.create"]', 'revision' => 1, 'updated_by' => 1,
        ]);
        $invoice = $this->invoice();
        $this->assertFalse(app(InvoicePaymentService::class)->metadata($invoice)['available']);
        $this->assertCheckoutBlocked(fn () => app(InvoicePaymentService::class)->simulate($invoice));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
    }

    public function test_provider_change_keeps_original_attempt_and_prevents_another_charge(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
        $invoice = $this->invoice();
        $first = app(InvoicePaymentService::class)->simulate($invoice);
        $attemptBefore = DB::connection('clubunio')->table('clubora.integration_payment_attempts')->first();
        $routeBefore = DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->first();
        DB::connection('clubunio')->table('clubora.integration_connections')->insert([
            'id' => 4, 'tenant_id' => 10, 'provider' => 'payrexx', 'mode' => 'simulation', 'status' => 'ready', 'revision' => 1, 'updated_by' => 1,
        ]);
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->where('purpose', 'general_invoice')->update(['connection_id' => 4, 'revision' => 2]);
        $this->assertFalse(app(InvoicePaymentService::class)->metadata($invoice)['available']);
        $this->assertCheckoutBlocked(fn () => app(InvoicePaymentService::class)->simulate($invoice));
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertEquals($attemptBefore, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->first());
        $this->assertEquals($routeBefore, DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->first());
        $this->assertSame('stripe', $first['provider']);
        $this->assertSame(3, (int) $routeBefore->connection_id);
        $this->assertStringNotContainsString('general_invoice', $routeBefore->binding_encrypted);
        Http::assertNothingSent();
    }

    public function test_legacy_attempt_without_policy_binding_requires_reconciliation(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
        DB::connection('clubunio')->table('clubora.integration_payment_attempts')->insert([
            'tenant_id' => 10, 'connection_id' => 3, 'invoice_id' => 7, 'reference' => 'legacy-unresolved-attempt',
            'amount_minor' => 12345, 'currency' => 'CHF', 'provider' => 'stripe', 'status' => 'simulated_pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $invoice = $this->invoice();
        $this->assertFalse(app(InvoicePaymentService::class)->metadata($invoice)['available']);
        $this->assertCheckoutBlocked(fn () => app(InvoicePaymentService::class)->simulate($invoice));
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->count());
    }

    public function test_worker_revalidates_policy_after_initial_route_resolution(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
        $invoice = $this->invoice();
        $binding = app(PaymentRouting::class)->resolve(10, 'general_invoice')['binding'];
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->where('purpose', 'general_invoice')->update(['online_mode' => 'disabled', 'connection_id' => null, 'revision' => 2]);
        $this->assertCheckoutBlocked(fn () => app(RoutedPaymentAttempts::class)->execute($invoice, 12345, $binding, function () {
            $this->fail('Disabled policy reached the adapter');
        }));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->count());
    }

    public function test_changed_invoice_revision_never_replaces_existing_bound_attempt(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
        $invoice = $this->invoice();
        app(InvoicePaymentService::class)->simulate($invoice);
        DB::connection('clubunio')->table('clubora.invoices')->where('id', 7)->update(['revision' => 3]);
        $invoice->revision = 3;
        $this->assertFalse(app(InvoicePaymentService::class)->metadata($invoice)['available']);
        $this->assertCheckoutBlocked(fn () => app(InvoicePaymentService::class)->simulate($invoice));
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertSame(2, (int) DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->value('invoice_revision'));
    }

    public function test_stale_loaded_balance_cannot_start_an_attempt_for_the_old_remaining_amount(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
        $invoice = $this->invoice('16');
        $invoice->bexio_invoice_id = 23;
        DB::connection('clubunio')->table('clubora.invoices')->where('id', 7)->update(['bexio_invoice_id' => 23]);
        $balance = new BexioBalance;
        $balance->forceFill(['tenant_id' => 10, 'remote_id' => '23', 'remaining_cents' => 500,
            'total_cents' => 12345, 'observed_at' => now()]);
        $invoice->setRelation('bexioBalance', $balance);
        DB::connection('clubunio')->table('clubora.bexio_balances')->insert(array_replace($balance->getAttributes(),
            ['remaining_cents' => 345, 'object_id' => 7, 'object_type' => 'invoice']));
        $this->assertCheckoutBlocked(fn () => app(InvoicePaymentService::class)->simulate($invoice));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        Http::assertNothingSent();
    }

    public function test_migration_rollback_preserves_existing_route_evidence(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($this->connection()->getAttributes());
        $this->enableGeneral();
        app(InvoicePaymentService::class)->simulate($this->invoice());
        $migration = require database_path('clubunio/2026_12_07_020010_payment_attempt_routes.php');
        try {
            $migration->down();
            $this->fail('Persisted route evidence was dropped');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('reviewed rollback', $exception->getMessage());
        }
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->count());
    }
}
