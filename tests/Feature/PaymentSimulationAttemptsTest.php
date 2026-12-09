<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\PaymentAdapterRegistry;
use App\ClubUnio\Integrations\Payments\PaymentSimulationAttempts;
use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class PaymentSimulationAttemptsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['clubunio-integration-platform.enabled' => true]);
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora; CREATE TABLE clubora.tenants(id integer primary key); CREATE TABLE clubora.integration_connections(id integer primary key,tenant_id integer,provider text,mode text,status text);");
        DB::connection('clubunio')->table('clubora.integration_connections')->insert([['id' => 2, 'tenant_id' => 1, 'provider' => 'stripe', 'mode' => 'simulation', 'status' => 'ready'], ['id' => 10, 'tenant_id' => 9, 'provider' => 'stripe', 'mode' => 'simulation', 'status' => 'ready']]);
        (require database_path('clubunio/2026_12_06_010010_integration_payment_attempts.php'))->up();
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function connection(int $tenant = 1, int $id = 2): IntegrationConnection
    {
        $c = new IntegrationConnection;
        $c->forceFill(['id' => $id, 'tenant_id' => $tenant, 'provider' => 'stripe', 'mode' => 'simulation', 'status' => 'ready']);

        return $c;
    }

    private function invoice(int $tenant = 1): Invoice
    {
        $i = new Invoice;
        $i->forceFill(['id' => 3, 'tenant_id' => $tenant]);

        return $i;
    }

    private function simulationResult(): array
    {
        return (new PaymentAdapterRegistry)->simulateCheckout('stripe', ['tenant_id' => 1, 'connection_id' => 2,
            'invoice_id' => 3, 'amount_minor' => 12345, 'currency' => 'CHF', 'reference' => 'cu-1-2-3']);
    }

    public function test_retries_reuse_a_durable_attempt_without_storing_provider_payloads(): void
    {
        $service = new PaymentSimulationAttempts;
        $first = $service->record($this->connection(), $this->invoice(), $this->simulationResult());
        $second = $service->record($this->connection(), $this->invoice(), $this->simulationResult());
        $this->assertSame($first, $second);
        $rows = DB::connection('clubunio')->table('clubora.integration_payment_attempts')->get();
        $this->assertCount(1, $rows);
        $this->assertSame('simulated_pending', $rows[0]->status);
        $this->assertFalse(property_exists($rows[0], 'request'));
        $this->assertFalse(property_exists($rows[0], 'credentials'));
    }

    public function test_connection_disabled_after_loading_cannot_create_attempt(): void
    {
        $connection = $this->connection();
        DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 2)->update(['status' => 'disabled']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('simulation_connection_changed');
        (new PaymentSimulationAttempts)->record($connection, $this->invoice(), $this->simulationResult());
    }

    public function test_same_reference_with_changed_amount_is_rejected(): void
    {
        $service = new PaymentSimulationAttempts;
        $service->record($this->connection(), $this->invoice(), $this->simulationResult());
        $changed = $this->simulationResult();
        $changed['amount_minor'] = 1;
        $this->expectException(LogicException::class);
        $service->record($this->connection(), $this->invoice(), $changed);
    }

    public function test_foreign_tenant_and_live_connection_cannot_write_attempts(): void
    {
        $service = new PaymentSimulationAttempts;
        foreach ([$this->connection(9), $this->connection()] as $index => $connection) {
            if ($index === 1) {
                $connection->mode = 'live';
            }
            try {
                $service->record($connection, $this->invoice(), $this->simulationResult());
                $this->fail('Invalid attempt accepted');
            } catch (LogicException $e) {
                $this->assertSame('invalid_simulation_attempt', $e->getMessage());
            }
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
    }

    public function test_idempotency_key_is_scoped_to_tenant_and_connection(): void
    {
        $service = new PaymentSimulationAttempts;
        $one = $service->record($this->connection(), $this->invoice(), $this->simulationResult());
        $two = $service->record($this->connection(9, 10), $this->invoice(9), $this->simulationResult());
        $this->assertNotSame($one, $two);
    }
}
