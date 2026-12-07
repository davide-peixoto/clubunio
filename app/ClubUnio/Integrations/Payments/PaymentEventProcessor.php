<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;
use LogicException;
use Throwable;

/** Simulation-only durable worker. Projects provider state, never an invoice or accounting payment. */
final class PaymentEventProcessor
{
    public function __construct(private PaymentIdentityStore $identities, private PaymentEventInbox $inbox) {}

    public function processOne(array $scope, int $accountId, ?int $eventId = null): array
    {
        if (($scope['mode'] ?? null) !== 'simulation') {
            throw new InvalidArgumentException('simulation_processor_requires_simulation');
        }
        $this->identities->account($scope, $accountId);
        $event = $this->inbox->claim($scope, $accountId, $eventId);
        if ($event === null) {
            return ['simulation' => true, 'status' => 'idle'];
        }
        $eventId = (int) $event['id'];
        $token = $event['lease_token'];
        try {
            return $this->inbox->withLease($scope, $eventId, $token, function () use ($scope, $accountId, $event, $eventId, $token) {
                // Fresh connection/account validation occurs again under the fenced transaction.
                $account = $this->identities->account($scope, $accountId);
                $envelope = $event['envelope'];
                if (($envelope['provider'] ?? null) !== $account['provider']) {
                    return $this->review($scope, $eventId, $token, 'provider_mismatch');
                }
                if (in_array($envelope['event_type'] ?? '', ['transaction.disputed', 'transaction.chargeback', 'transaction.refund_pending'], true)) {
                    return $this->review($scope, $eventId, $token, 'provider_risk_event');
                }
                $transaction = $this->identities->resolve($scope, $accountId, $envelope['object_kind'], $envelope['object_id']);
                if ($transaction === null) {
                    return $this->review($scope, $eventId, $token, 'unmapped_provider_object');
                }
                $snapshot = $transaction['fixture_snapshot'] ?? null;
                $revision = (int) ($transaction['snapshot_revision'] ?? 0);
                if (! is_array($snapshot) || $revision < 1) {
                    $row = $this->inbox->retry($scope, $eventId, $token, 'snapshot_unavailable', 60);

                    return $this->summary($row, 'retry');
                }
                $externalId = $envelope['object_kind'] === 'checkout' ? $transaction['external_checkout_id'] : $transaction['external_payment_id'];
                if (($snapshot['external_id'] ?? null) !== $externalId
                    || ($snapshot['reference'] ?? null) !== $transaction['reference']
                    || ($snapshot['amount_minor'] ?? null) !== $transaction['amount_minor']
                    || ($snapshot['currency'] ?? null) !== $transaction['currency'] || $transaction['currency'] !== 'CHF'
                    || (int) $transaction['account_id'] !== $accountId) {
                    return $this->review($scope, $eventId, $token, 'snapshot_mapping_mismatch');
                }
                if (($snapshot['status'] ?? null) === 'review') {
                    return $this->review($scope, $eventId, $token, 'provider_snapshot_review');
                }
                $applied = $this->identities->applySnapshot($scope, (int) $transaction['id'], $revision);
                $row = $this->inbox->finish($scope, $eventId, $token);

                return $this->summary($row, 'processed') + ['transaction_id' => (int) $transaction['id'], 'payment_state' => $applied['state']];
            });
        } catch (InvalidArgumentException $error) {
            return $this->recover($scope, $eventId, $token, 'review', 'invalid_provider_state');
        } catch (LogicException $error) {
            return $this->recover($scope, $eventId, $token, 'retry', 'state_changed');
        } catch (Throwable $error) {
            return $this->recover($scope, $eventId, $token, 'retry', 'processing_failed');
        }
    }

    private function review(array $scope, int $id, #[\SensitiveParameter] string $token, string $code): array
    {
        return $this->summary($this->inbox->review($scope, $id, $token, $code), 'review');
    }

    private function recover(array $scope, int $id, #[\SensitiveParameter] string $token, string $action, string $code): array
    {
        try {
            return $action === 'review' ? $this->review($scope, $id, $token, $code)
                : $this->summary($this->inbox->retry($scope, $id, $token, $code, 60), 'retry');
        } catch (Throwable) {
            // A lost lease or revoked connection cannot be acknowledged by this worker.
            return ['simulation' => true, 'event_id' => $id, 'status' => 'deferred'];
        }
    }

    private function summary(array $row, string $fallback): array
    {
        return ['simulation' => true, 'event_id' => (int) $row['id'], 'status' => $row['status'] ?? $row['state'] ?? $fallback];
    }
}
