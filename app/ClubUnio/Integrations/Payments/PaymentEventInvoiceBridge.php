<?php

namespace App\ClubUnio\Integrations\Payments;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\DB;

/** Optional identity projection for the existing invoice simulation; never books a payment. */
final class PaymentEventInvoiceBridge
{
    public function allowsInvoiceSimulation(IntegrationConnection $connection): bool
    {
        if (! app(IntegrationConnections::class)->simulationsAvailable()) return false;
        if (! in_array($connection->provider, ['stripe', 'payrexx'], true)
            || ! app(IntegrationConnections::class)->simulationsAvailable() || ! app(PaymentIdentityStore::class)->installed()) {
            return true;
        }
        $scope = ['mode' => 'simulation', 'tenant_id' => (int) $connection->tenant_id, 'connection_id' => (int) $connection->id];
        try {
            return app(PaymentIdentityStore::class)->activeAccount($scope) !== null || ! $this->hasConfiguredAccount($scope);
        } catch (\LogicException) {
            return false;
        }
    }

    public function record(IntegrationConnection $connection, Invoice $invoice, int $attemptId, array $result): void
    {
        if (! in_array($connection->provider, ['stripe', 'payrexx'], true)
            || ! app(IntegrationConnections::class)->simulationsAvailable()) {
            return;
        }
        $store = app(PaymentIdentityStore::class);
        if (! $store->installed()) {
            return;
        }
        $scope = ['mode' => 'simulation', 'tenant_id' => (int) $invoice->tenant_id, 'connection_id' => (int) $connection->id];
        $account = $store->activeAccount($scope);
        if ($account === null) {
            abort_if($this->hasConfiguredAccount($scope), 409, trans('invoice_payment.not_configured'));

            return;
        }
        $context = $scope + ['invoice_id' => (int) $invoice->id, 'reference' => $result['reference'],
            'amount_minor' => $result['amount_minor'], 'currency' => $result['currency']];
        $adapter = $connection->provider === 'stripe' ? StripeAdapter::class : PayrexxAdapter::class;
        $store->registerTransaction($scope, (int) $account['id'], [
            'reference' => $result['reference'], 'amount_minor' => $result['amount_minor'], 'currency' => $result['currency'],
            'external_checkout_id' => $adapter::checkoutId($context), 'external_payment_id' => $adapter::paymentId($context),
            'invoice_attempt_id' => $attemptId, 'origin' => 'invoice_simulation',
        ]);
    }

    private function hasConfiguredAccount(array $scope): bool
    {
        return DB::connection('clubunio')->table('clubora.integration_payment_accounts')
            ->where('tenant_id', $scope['tenant_id'])->where('connection_id', $scope['connection_id'])->where('mode', 'simulation')->exists();
    }
}
