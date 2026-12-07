<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\PaymentEventInbox;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/** Durable sandbox reconciliation; HTTP never runs while a database lock is held. */
final class SandboxPaymentReconciler
{
    public function __construct(private PaymentIdentityStore $identities, private PaymentEventInbox $inbox,
        private SandboxProviderTransport $transport) {}

    public function batch(?int $tenantId = null, int $limit = 100): array
    {
        $results = [];
        foreach ($this->identities->accountsForProcessing($tenantId, $limit, 'sandbox') as $account) {
            $results[] = $this->processOne(['tenant_id' => $account['tenant_id'], 'connection_id' => $account['connection_id'], 'mode' => 'sandbox'], $account['id']);
        }

        return $results;
    }

    public function processOne(array $scope, int $accountId, ?int $eventId = null): array
    {
        if (($scope['mode'] ?? null) !== 'sandbox') throw new \InvalidArgumentException('sandbox_worker_requires_sandbox');
        $event = $this->inbox->claim($scope, $accountId, $eventId, 240);
        if ($event === null) return ['status' => 'idle'];
        $id = $event['id'];
        $token = $event['lease_token'];
        try {
            $context = $this->inbox->withLease($scope, $id, $token, function () use ($scope, $accountId, $event) {
                $tx = $event['object_kind'] === 'transaction'
                    ? $this->identities->transaction($scope, (int) $event['object_id'])
                    : $this->identities->resolve($scope, $accountId, $event['object_kind'], $event['object_id']);
                if ($tx === null || $tx['external_checkout_id'] === null) return null;
                if ($tx['account_id'] !== $accountId) throw new LogicException('payment_callback_account_mismatch');
                $ledger = $this->ledger($scope, $accountId, $tx['id']);
                if ($ledger === null) return null;
                foreach (['reference', 'amount_minor', 'currency'] as $field) {
                    if ((string) $ledger->$field !== (string) $tx[$field]) throw new LogicException('sandbox_ledger_mismatch');
                }
                $connection = IntegrationConnection::findOrFail($scope['connection_id']);
                $signal = match ($event['event_type']) { 'sandbox.browser_return' => 'browser_return', 'sandbox.notification' => 'notification', default => null };

                return ['transaction' => $tx, 'ledger' => $ledger, 'connection' => $connection,
                    'fingerprint' => $this->fingerprint($connection), 'attempt' => $tx + ['request_id' => (string) Str::uuid(), 'signal' => $signal]];
            });
            if ($context === null) return $this->inbox->retry($scope, $id, $token, 'sandbox_mapping_pending');
            $connection = $context['connection'];
            $account = $this->identities->account($scope, $accountId);
            $credentials = $connection->credentials;
            $expectedAccount = match ($connection->provider) {
                'stripe' => $credentials['account_id'] ?? null,
                'sumup' => $credentials['merchant_code'] ?? null,
                'saferpay' => ($credentials['customer_id'] ?? '').':'.($credentials['terminal_id'] ?? ''),
                default => null,
            };
            if ($account['external_account_id'] !== $expectedAccount) throw new LogicException('sandbox_account_mismatch');
            $snapshot = $this->transport->read($connection, $context['attempt']);
            if ($connection->provider === 'saferpay' && ($snapshot['requires_capture'] ?? false)) {
                $capture = $this->inbox->withLease($scope, $id, $token, function () use ($scope, $accountId, $context, $snapshot) {
                    $this->unchanged($context);
                    $ledger = $this->ledger($scope, $accountId, $context['transaction']['id']);
                    if ($ledger->capture_state !== null) return null;
                    $tx = $this->identities->bindExternalIds($scope, $context['transaction']['id'], null, $snapshot['external_payment_id']);
                    $requestId = (string) Str::uuid();
                    $this->table()->where('id', $ledger->id)->update(['capture_request_id' => $requestId, 'capture_state' => 'requested', 'updated_at' => now()]);

                    return $tx + ['capture_request_id' => $requestId, 'capture_retry_indicator' => 0];
                });
                if ($capture === null) return $this->review($scope, $id, $token, $context, 'sandbox_capture_requires_review');
                try {
                    $snapshot = $this->transport->capture($connection, $capture);
                } catch (Throwable $error) {
                    return $this->review($scope, $id, $token, $context, 'sandbox_capture_uncertain', 'uncertain');
                }
                $context['capture_completed'] = true;
            }

            return $this->inbox->withLease($scope, $id, $token, function () use ($scope, $id, $token, $accountId, $context, $snapshot) {
                $this->unchanged($context);
                $tx = $context['transaction'];
                $paymentId = $snapshot['external_payment_id'] ?? $tx['external_payment_id'];
                if ($paymentId !== null) $this->identities->bindExternalIds($scope, $tx['id'], null, $paymentId);
                $normalized = array_intersect_key($snapshot, array_flip(['external_id', 'reference', 'amount_minor', 'currency', 'status']));
                $saved = $this->identities->setProviderSnapshot($scope, $tx['id'], $normalized);
                $projected = $this->identities->applySnapshot($scope, $tx['id'], $saved['snapshot_revision']);
                $updates = ['state' => $projected['state'], 'last_error_code' => null, 'updated_at' => now()];
                if (in_array($projected['state'], ['failed', 'cancelled'], true)) $updates['active_key'] = null;
                if (($context['capture_completed'] ?? false) || $projected['state'] === 'paid') $updates['capture_state'] = 'completed';
                $this->table()->where('id', $context['ledger']->id)->update($updates);

                // A callback can precede the provider's final state. Poll reads,
                // but never poll PaymentPage Assert without a fresh real signal.
                if ($projected['state'] === 'pending' && ($context['connection']->provider !== 'saferpay'
                    || $projected['external_payment_id'] !== null)) {
                    return $this->inbox->retry($scope, $id, $token, 'sandbox_provider_pending');
                }

                return $this->inbox->finish($scope, $id, $token);
            });
        } catch (SandboxTransportException $error) {
            if ($error->retryable() && ! $error->uncertain()) return $this->inbox->retry($scope, $id, $token, $error->errorCode());
            return isset($context['ledger']) ? $this->review($scope, $id, $token, $context, $error->errorCode()) : $this->inbox->review($scope, $id, $token, $error->errorCode());
        } catch (Throwable $error) {
            // Gate/revocation and expired leases must never be bypassed by error recovery.
            return isset($context['ledger']) ? $this->review($scope, $id, $token, $context, 'sandbox_reconciliation_rejected') : $this->inbox->review($scope, $id, $token, 'sandbox_reconciliation_rejected');
        }
    }

    private function review(array $scope, int $id, string $token, array $context, string $error, ?string $captureState = null): array
    {
        return $this->inbox->withLease($scope, $id, $token, function () use ($scope, $id, $token, $context, $error, $captureState) {
            $this->unchanged($context);
            $current = $this->identities->transaction($scope, $context['transaction']['id']);
            $state = in_array($current['state'], ['paid', 'partially_refunded', 'refunded', 'reversed'], true) ? $current['state'] : 'review';
            $updates = ['state' => $state, 'last_error_code' => $error, 'updated_at' => now()];
            if ($captureState !== null) $updates['capture_state'] = $captureState;
            $this->table()->where('id', $context['ledger']->id)->update($updates);
            return $this->inbox->review($scope, $id, $token, $error);
        });
    }

    private function unchanged(array $context): void
    {
        $connection = IntegrationConnection::findOrFail($context['connection']->id);
        if (! hash_equals($context['fingerprint'], $this->fingerprint($connection))) throw new LogicException('sandbox_connection_changed');
    }

    private function fingerprint(IntegrationConnection $connection): string
    {
        return hash('sha256', json_encode($connection->getAttributes(), JSON_THROW_ON_ERROR));
    }

    private function ledger(array $scope, int $account, int $transaction): ?object
    {
        return $this->table()->where(['tenant_id' => $scope['tenant_id'], 'connection_id' => $scope['connection_id'], 'account_id' => $account, 'payment_transaction_id' => $transaction])->lockForUpdate()->first();
    }

    private function table(): \Illuminate\Database\Query\Builder { return DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts'); }
}
