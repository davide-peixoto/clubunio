<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\PaymentAdapterRegistry;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Integrations\Payments\PaymentSimulationAttempts;
use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PaymentInvoiceIdentityBridgeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.tenants(id integer PRIMARY KEY);
CREATE TABLE clubora.integration_connections(id integer PRIMARY KEY,tenant_id integer,provider text,mode text,status text);
INSERT INTO clubora.tenants VALUES(1),(9);
INSERT INTO clubora.integration_connections VALUES(2,1,'stripe','simulation','ready'),(3,1,'payrexx','simulation','ready'),(10,9,'stripe','simulation','ready');");
        (require database_path('clubunio/2026_12_06_010010_integration_payment_attempts.php'))->up();
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    public function test_invoice_attempts_map_to_the_configured_account_idempotently_without_financial_tables(): void
    {
        foreach ([2 => 'stripe', 3 => 'payrexx'] as $id => $provider) {
            $scope = ['tenant_id' => 1, 'connection_id' => $id, 'mode' => 'simulation'];
            $account = app(PaymentIdentityStore::class)->bindAccount($scope, $provider.'-synthetic-account');
            $connection = IntegrationConnection::findOrFail($id);
            $invoice = new Invoice;
            $invoice->forceFill(['id' => 42, 'tenant_id' => 1]);
            $before = $invoice->getAttributes();
            $result = (new PaymentAdapterRegistry)->simulateCheckout($provider, $scope + ['invoice_id' => 42,
                'reference' => 'cu-bridge-'.$provider, 'amount_minor' => 1000, 'currency' => 'CHF']);
            $attempt = app(PaymentSimulationAttempts::class)->record($connection, $invoice, $result);
            $this->assertSame($attempt, app(PaymentSimulationAttempts::class)->record($connection, $invoice, $result));
            $rows = DB::connection('clubunio')->table('clubora.integration_payment_transactions')->where('account_id', $account['id'])->get();
            $this->assertCount(1, $rows);
            $this->assertSame($attempt, (int) $rows[0]->invoice_attempt_id);
            $this->assertSame('invoice_simulation', $rows[0]->origin);
            $this->assertSame('pending', $rows[0]->state);
            $this->assertSame($before, $invoice->getAttributes());
        }
        Http::assertNothingSent();
    }

    public function test_an_unconfigured_account_keeps_the_existing_invoice_simulation_available(): void
    {
        $connection = IntegrationConnection::findOrFail(2);
        $invoice = new Invoice;
        $invoice->forceFill(['id' => 42, 'tenant_id' => 1]);
        $result = (new PaymentAdapterRegistry)->simulateCheckout('stripe', ['tenant_id' => 1, 'connection_id' => 2,
            'invoice_id' => 42, 'reference' => 'cu-unconfigured', 'amount_minor' => 1000, 'currency' => 'CHF']);
        $this->assertGreaterThan(0, app(PaymentSimulationAttempts::class)->record($connection, $invoice, $result));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_transactions')->count());
        Http::assertNothingSent();
    }

    public function test_a_configured_disabled_account_cannot_fall_back_to_an_unmapped_attempt(): void
    {
        $scope = ['tenant_id' => 1, 'connection_id' => 2, 'mode' => 'simulation'];
        $account = app(PaymentIdentityStore::class)->bindAccount($scope, 'acct_synthetic');
        DB::connection('clubunio')->table('clubora.integration_payment_accounts')->where('id', $account['id'])->update(['status' => 'disabled']);
        $connection = IntegrationConnection::findOrFail(2);
        $this->assertFalse(app(\App\ClubUnio\Integrations\Payments\PaymentEventInvoiceBridge::class)->allowsInvoiceSimulation($connection));
        $invoice = new Invoice;
        $invoice->forceFill(['id' => 42, 'tenant_id' => 1]);
        $result = (new PaymentAdapterRegistry)->simulateCheckout('stripe', $scope + ['invoice_id' => 42,
            'reference' => 'cu-disabled', 'amount_minor' => 1000, 'currency' => 'CHF']);
        try {
            app(PaymentSimulationAttempts::class)->record($connection, $invoice, $result);
            $this->fail('A disabled configured account was ignored');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_transactions')->count());
        Http::assertNothingSent();
    }
}
