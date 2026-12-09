<?php

namespace App\ClubUnio\Integrations\Payments;

use App\ClubUnio\Integrations\{InvoicePaymentPurpose, PaymentRouting};
use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\{Crypt, DB, Schema};

/** Immutable route evidence; never updates financial records or old attempts. */
final class RoutedPaymentAttempts
{
    public function installed(): bool
    {
        return Schema::connection('clubunio')->hasTable('clubora.integration_payment_attempt_routes');
    }

    public function compatible(Invoice $invoice, int $amount, array $binding): bool
    {
        if (! $this->installed()) return false;
        $row = $this->route($invoice);
        if (! $row) {
            // Old attempts require explicit reconciliation, never inferred consent.
            return ! DB::connection('clubunio')->table('clubora.integration_payment_attempts')
                ->where('tenant_id', $invoice->tenant_id)->where('invoice_id', $invoice->id)->exists();
        }
        try { $saved = json_decode(Crypt::decryptString($row->binding_encrypted), true, 32, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { return false; }
        if (! is_array($saved)) return false;
        ksort($saved);
        ksort($binding);

        return $saved === $binding && (int) $row->invoice_revision === (int) ($invoice->revision ?? 0)
            && (int) $row->amount_minor === $amount && $row->currency === 'CHF'
            && $row->purpose === ($binding['purpose'] ?? null)
            && (int) $row->connection_id === ($binding['connection_id'] ?? null);
    }

    public function execute(Invoice $invoice, int $amount, array $binding, callable $build): array
    {
        abort_unless($this->installed(), 409, trans('invoice_payment.not_configured'));

        return app(PaymentRouting::class)->withBinding($binding, function ($decision) use ($invoice, $amount, $binding, $build) {
            $fresh = Invoice::where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)->lockForUpdate()->first();
            abort_unless($fresh, 409, trans('payment_routing.changed'));
            foreach (['revision', 'active', 'status_id', 'workflow_status_id', 'bexio_invoice_id', 'invoice_category_id', 'member_id', 'season_id'] as $field) {
                abort_unless((string) $fresh->$field === (string) $invoice->$field, 409, trans('payment_routing.changed'));
            }
            abort_unless(app(InvoicePaymentPurpose::class)->purpose($fresh, true) === $binding['purpose']
                && $this->compatible($invoice, $amount, $binding), 409, trans('payment_routing.changed'));
            $result = $build($decision['connection'], $fresh);
            $row = $this->route($invoice);
            if ($row) {
                $attempt = DB::connection('clubunio')->table('clubora.integration_payment_attempts')->where('id', $row->attempt_id)->first();
                abort_unless($attempt && (int) $attempt->tenant_id === (int) $invoice->tenant_id
                    && (int) $attempt->invoice_id === (int) $invoice->id
                    && (int) $attempt->connection_id === $binding['connection_id']
                    && $attempt->reference === $result['reference'] && (int) $attempt->amount_minor === $amount
                    && $attempt->currency === 'CHF' && $attempt->provider === $result['provider'], 409, trans('payment_routing.changed'));

                return $result + ['attempt_id' => (int) $row->attempt_id];
            }
            $attempt = app(PaymentSimulationAttempts::class)->record($decision['connection'], $invoice, $result);
            DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->insert([
                'tenant_id' => $invoice->tenant_id, 'invoice_id' => $invoice->id,
                'invoice_revision' => (int) ($invoice->revision ?? 0), 'attempt_id' => $attempt,
                'connection_id' => $binding['connection_id'], 'purpose' => $binding['purpose'],
                'amount_minor' => $amount, 'currency' => 'CHF',
                'binding_encrypted' => Crypt::encryptString(json_encode($binding, JSON_THROW_ON_ERROR)), 'created_at' => now(),
            ]);

            return $result + ['attempt_id' => $attempt];
        });
    }

    private function route(Invoice $invoice): ?object
    {
        return DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')
            ->where('tenant_id', $invoice->tenant_id)->where('invoice_id', $invoice->id)->first();
    }
}
