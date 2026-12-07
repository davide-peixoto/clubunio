<?php

namespace App\ClubUnio\Integrations\Payments;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Durable idempotency evidence only; never an accounting payment record. */
final class PaymentSimulationAttempts
{
    public function record(IntegrationConnection $connection, Invoice $invoice, array $result): int
    {
        if (! app(\App\ClubUnio\Integrations\IntegrationConnections::class)->simulationsAvailable()
            || $connection->mode !== 'simulation' || $connection->status !== 'ready'
            || (int) $connection->tenant_id !== (int) $invoice->tenant_id
            || ($result['simulation'] ?? false) !== true || ($result['status'] ?? null) !== 'pending'
            || ($result['provider'] ?? null) !== $connection->provider
            || ! is_int($result['amount_minor'] ?? null) || $result['amount_minor'] <= 0
            || ($result['currency'] ?? null) !== 'CHF'
            || ! is_string($result['reference'] ?? null)
            || ! preg_match('/\A[a-zA-Z0-9:_-]{1,100}\z/D', $result['reference'])) {
            throw new LogicException('invalid_simulation_attempt');
        }
        $db = DB::connection('clubunio');
        $key = ['tenant_id' => (int) $invoice->tenant_id, 'connection_id' => (int) $connection->id,
            'reference' => $result['reference']];
        $values = ['invoice_id' => (int) $invoice->id, 'amount_minor' => $result['amount_minor'],
            'currency' => $result['currency'], 'provider' => $connection->provider, 'status' => 'simulated_pending'];

        return $db->transaction(function () use ($db, $key, $values, $connection, $invoice, $result) {
            $fresh = $db->table('clubora.integration_connections')->where('id', $key['connection_id'])
                ->where('tenant_id', $key['tenant_id'])->lockForUpdate()->first();
            if (! $fresh || $fresh->provider !== $values['provider'] || $fresh->mode !== 'simulation' || $fresh->status !== 'ready') {
                throw new LogicException('simulation_connection_changed');
            }
            $db->table('clubora.integration_payment_attempts')->insertOrIgnore($key + $values + ['created_at' => now(), 'updated_at' => now()]);
            $row = $db->table('clubora.integration_payment_attempts')->where($key)->first();
            if (! $row) {
                throw new LogicException('simulation_attempt_not_persisted');
            }
            foreach ($values as $name => $value) {
                if ((string) $row->$name !== (string) $value) {
                    throw new LogicException('simulation_reference_conflict');
                }
            }

            app(PaymentEventInvoiceBridge::class)->record($connection, $invoice, (int) $row->id, $result);

            return (int) $row->id;
        });
    }
}
