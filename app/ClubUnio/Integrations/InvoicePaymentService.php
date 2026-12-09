<?php

namespace App\ClubUnio\Integrations;

use App\ClubUnio\Integrations\Payments\PaymentAdapterRegistry;
use App\ClubUnio\Integrations\Payments\RoutedPaymentAttempts;
use App\ClubUnio\Integrations\Payments\PaymentEventInvoiceBridge;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Services\InvoiceTaxService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Development checkout only. Never writes a payment or changes an invoice. */
final class InvoicePaymentService
{
    public function metadata(Invoice $invoice): array
    {
        if (! app(IntegrationConnections::class)->available()
            || (! app(IntegrationConnections::class)->simulationsAvailable()
                && ! app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled())) {
            return ['eligible' => false, 'available' => false, 'mode' => 'unavailable', 'reason' => 'not_configured'];
        }
        $eligible = $this->open($invoice);
        $payable = $eligible && $this->eligible($invoice);
        $purpose = $payable ? app(InvoicePaymentPurpose::class)->purpose($invoice) : null;
        if (app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled()) {
            $sandbox = $purpose ? app(PaymentRouting::class)->resolve((int) $invoice->tenant_id, $purpose, 'payment.checkout.create', 'CHF', 'sandbox') : null;
            return ['eligible' => $eligible, 'available' => (bool) ($sandbox['allowed'] ?? false),
                'mode' => ($sandbox['allowed'] ?? false) ? 'sandbox' : 'unavailable',
                'reason' => !$payable ? 'not_payable' : (($sandbox['allowed'] ?? false) ? null : 'not_configured')];
        }
        $decision = $purpose ? app(PaymentRouting::class)->resolve((int) $invoice->tenant_id, $purpose) : null;
        $connection = ($decision['allowed'] ?? false) ? $decision['connection'] : null;
        if ($connection && ! app(RoutedPaymentAttempts::class)->compatible($invoice, $this->amount($invoice), $decision['binding'])) {
            $connection = null;
        }
        if ($connection && ! app(PaymentEventInvoiceBridge::class)->allowsInvoiceSimulation($connection)) {
            $connection = null;
        }

        return ['eligible' => $eligible, 'available' => $connection !== null,
            'mode' => $connection ? 'simulation' : 'unavailable',
            'reason' => ! $payable ? 'not_payable' : ($connection ? null : 'not_configured')];
    }

    public function payableAmount(Invoice $invoice): int
    {
        return $this->eligible($invoice) ? $this->amount($invoice) : 0;
    }

    public function checkout(Invoice $invoice, ?string $requestId): array
    {
        if (app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled()) {
            abort_unless(is_string($requestId) && \Illuminate\Support\Str::isUuid($requestId), 422);
            return app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class)->create($invoice, $requestId);
        }
        return $this->simulate($invoice);
    }

    public function simulate(Invoice $invoice): array
    {
        abort_unless(app(IntegrationConnections::class)->simulationsAvailable(), 409, trans('invoice_payment.not_configured'));
        abort_unless($this->eligible($invoice), 409, trans('invoice_payment.not_payable'));
        $purpose = app(InvoicePaymentPurpose::class)->purpose($invoice);
        $decision = $purpose ? app(PaymentRouting::class)->resolve((int) $invoice->tenant_id, $purpose) : null;
        abort_unless($decision['allowed'] ?? false, 409, trans('invoice_payment.not_configured'));
        $amount = $this->amount($invoice);
        abort_unless($amount > 0, 409, trans('invoice_payment.not_payable'));
        $result = app(RoutedPaymentAttempts::class)->execute($invoice, $amount, $decision['binding'], function ($connection, $fresh) use ($invoice, $amount) {
            abort_unless($this->eligible($fresh) && $this->amount($fresh) === $amount, 409, trans('payment_routing.changed'));
            abort_unless(app(PaymentEventInvoiceBridge::class)->allowsInvoiceSimulation($connection), 409, trans('invoice_payment.not_configured'));
            // Stable retries within the same revision and amount, scoped to the connection.
            $reference = 'cu-'.hash('sha256', implode(':', [$invoice->tenant_id, $connection->id,
                $invoice->id, $invoice->revision ?? 0, $amount]));
            return app(PaymentAdapterRegistry::class)->simulateCheckout($connection->provider, [
                'mode' => 'simulation', 'tenant_id' => (int) $invoice->tenant_id,
                'connection_id' => (int) $connection->id, 'invoice_id' => (int) $invoice->id,
                'amount_minor' => $amount, 'currency' => 'CHF', 'reference' => $reference,
            ]);
        });

        return ['mode' => 'simulation', 'status' => 'pending', 'checkout_url' => null,
            'attempt_id' => $result['attempt_id'],
            'reference' => $result['reference'], 'provider' => $result['provider'],
            'amount_minor' => $amount, 'currency' => 'CHF', 'contract_status' => $result['contract_status']];
    }

    private function eligible(Invoice $invoice): bool
    {
        if (! $this->open($invoice)) {
            return false;
        }
        // Existing ERPNext status sync has no common remaining-balance contract yet.
        // Fail closed rather than simulating the full amount of a partly paid bill.
        if (Schema::connection('clubunio')->hasTable('clubora.erpnext_invoice_transfers')
            && DB::connection('clubunio')->table('clubora.erpnext_invoice_transfers')
                ->where('tenant_id', $invoice->tenant_id)->where('invoice_id', $invoice->id)->exists()) {
            return false;
        }
        // A partial balance must be authoritative; never charge the full line sum.
        if ((string) $invoice->status->code === '16' && ! $invoice->bexioBalance) {
            return false;
        }

        return $this->amount($invoice) > 0;
    }

    private function open(Invoice $invoice): bool
    {
        if (! $invoice->active) {
            return false;
        }
        $status = $invoice->status;
        if (! $status || (int) $status->tenant_id !== (int) $invoice->tenant_id
            || ! in_array((string) $status->code, ['O', '8', '16'], true)) {
            return false;
        }
        if ($invoice->workflow_status_id && (! $invoice->workflowStatus
            || (int) $invoice->workflowStatus->tenant_id !== (int) $invoice->tenant_id
            || $invoice->workflowStatus->code !== 'released')) {
            return false;
        }

        return true;
    }

    private function amount(Invoice $invoice): int
    {
        $balance = $invoice->bexioBalance;
        if ($balance) {
            try {
                $observed = $balance->observed_at ? CarbonImmutable::parse($balance->observed_at) : null;
            } catch (\Throwable) {
                return 0;
            }
            if ((int) $balance->tenant_id !== (int) $invoice->tenant_id
                || $balance->remaining_cents === null || $balance->remaining_cents < 0
                || ! $observed || $observed->lt(now()->subMinutes(15))
                || $observed->gt(now()->addMinute())
                || (string) $balance->remote_id !== (string) $invoice->bexio_invoice_id
                || (int) $balance->total_cents !== app(InvoiceTaxService::class)->summary($invoice)['total_cents']) {
                return 0;
            }

            return (int) $balance->remaining_cents;
        }
        // Provider-owned invoices require a confirmed remaining balance.
        if ($invoice->bexio_invoice_id) {
            return 0;
        }

        return app(InvoiceTaxService::class)->summary($invoice)['total_cents'];
    }
}
