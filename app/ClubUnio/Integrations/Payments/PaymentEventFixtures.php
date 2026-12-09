<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;

/** Synthetic documented wire shapes. No HTTP and no credentials in persisted fixture data. */
final class PaymentEventFixtures
{
    public function externalAccount(string $provider, array $scope): string
    {
        $this->scope($scope);
        $suffix = substr(hash('sha256', $scope['tenant_id'].':'.$scope['connection_id']), 0, 32);

        return match ($provider) {
            'stripe' => 'acct_'.$suffix, 'payrexx' => $suffix, default => throw new InvalidArgumentException('unsupported_payment_fixture')
        };
    }

    public function snapshot(string $provider, array $transaction, string $state): array
    {
        if (! in_array($state, ['pending', 'paid', 'failed', 'cancelled', 'refunded', 'partially_refunded', 'reversed', 'review'], true)) {
            throw new InvalidArgumentException('invalid_payment_fixture_state');
        }

        return ['external_id' => $provider === 'stripe' ? $transaction['external_checkout_id'] : $transaction['external_payment_id'],
            'reference' => $transaction['reference'], 'amount_minor' => $transaction['amount_minor'], 'currency' => 'CHF', 'status' => $state];
    }

    public function signedEvent(string $provider, array $account, array $transaction, string $state, #[\SensitiveParameter] string $secret, int $now, string $deliveryId = 'one'): array
    {
        if (($account['provider'] ?? null) !== $provider || ($transaction['account_id'] ?? null) !== ($account['id'] ?? null)
            || ($transaction['currency'] ?? null) !== 'CHF' || ! is_int($transaction['amount_minor'] ?? null) || $secret === '') {
            throw new InvalidArgumentException('invalid_payment_fixture_mapping');
        }
        if ($provider === 'stripe') {
            if (! in_array($state, ['pending', 'paid', 'failed'], true)) {
                throw new InvalidArgumentException('invalid_payment_fixture_state');
            }
            $type = $state === 'failed' ? 'checkout.session.async_payment_failed' : ($state === 'paid' ? 'checkout.session.async_payment_succeeded' : 'checkout.session.completed');
            $payload = ['id' => 'evt_'.substr(hash('sha256', $account['id'].':'.$transaction['id'].':'.$deliveryId), 0, 40), 'object' => 'event',
                'account' => $account['external_account_id'], 'livemode' => false, 'type' => $type, 'created' => $now,
                'data' => ['object' => ['id' => $transaction['external_checkout_id'], 'object' => 'checkout.session', 'livemode' => false,
                    'client_reference_id' => $transaction['reference'], 'amount_total' => $transaction['amount_minor'], 'currency' => 'chf',
                    'payment_status' => $state === 'paid' ? 'paid' : 'unpaid', 'status' => $state === 'pending' ? 'open' : 'complete']]];
        } elseif ($provider === 'payrexx') {
            $status = match ($state) {
                'pending' => 'waiting', 'paid' => 'confirmed', 'failed' => 'declined', 'cancelled' => 'cancelled', 'refunded' => 'refunded', 'partially_refunded' => 'partially-refunded', 'review' => 'disputed', default => throw new InvalidArgumentException('invalid_payment_fixture_state')
            };
            $paymentId = $transaction['external_payment_id'];
            if (! is_string($paymentId) || ! ctype_digit($paymentId) || (int) $paymentId <= 0) {
                throw new InvalidArgumentException('invalid_payrexx_fixture_id');
            }
            $payload = ['transaction' => ['id' => (int) $paymentId, 'uuid' => substr(hash('sha256', $paymentId), 0, 40),
                'mode' => 'TEST', 'time' => '2030-01-01T12:00:00+00:00', 'status' => $status,
                'amount' => $transaction['amount_minor'], 'referenceId' => $transaction['reference'],
                'instance' => ['uuid' => $account['external_account_id'], 'name' => 'synthetic'],
                'invoice' => ['currency' => 'CHF', 'referenceId' => $transaction['reference']]]];
            if (in_array($state, ['refunded', 'partially_refunded'], true)) {
                if ($state === 'partially_refunded') {
                    if ($transaction['amount_minor'] < 2) {
                        throw new InvalidArgumentException('partial_refund_fixture_too_small');
                    }
                    $payload['transaction']['amount'] = intdiv($transaction['amount_minor'], 2);
                }
                $payload['transaction']['originalTransactionId'] = (int) $paymentId;
                $payload['transaction']['id'] = (int) $paymentId + 1;
            }
        } else {
            throw new InvalidArgumentException('unsupported_payment_fixture');
        }
        $raw = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $signature = $provider === 'stripe' ? 't='.$now.',v1='.hash_hmac('sha256', $now.'.'.$raw, $secret) : hash_hmac('sha256', $raw, $secret);

        return ['raw_body' => $raw, 'signature' => $signature];
    }

    private function scope(array $scope): void
    {
        if (($scope['mode'] ?? null) !== 'simulation' || ! is_int($scope['tenant_id'] ?? null) || $scope['tenant_id'] <= 0
            || ! is_int($scope['connection_id'] ?? null) || $scope['connection_id'] <= 0) {
            throw new InvalidArgumentException('invalid_payment_fixture_scope');
        }
    }
}
