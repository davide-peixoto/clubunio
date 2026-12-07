<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;

/** Minimal routing hints only. An authenticated delivery never establishes payment state. */
final class PaymentEventEnvelope
{
    public const STRIPE_EVENTS = ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed'];

    public const PAYREXX_STATUSES = ['waiting', 'confirmed', 'cancelled', 'declined', 'authorized', 'reserved', 'refunded', 'partially-refunded', 'refund_pending', 'chargeback', 'error', 'disputed', 'expired'];

    public function parse(string $provider, string $externalAccount, #[\SensitiveParameter] string $rawBody): array
    {
        if ($rawBody === '' || strlen($rawBody) > 65536) {
            throw new InvalidArgumentException('payment_event_body_limit');
        }
        $payload = json_decode($rawBody, true, 24, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (! is_array($payload) || array_is_list($payload)) {
            throw new InvalidArgumentException('invalid_payment_event');
        }

        return match ($provider) {
            'stripe' => $this->stripe($externalAccount, $payload),
            'payrexx' => $this->payrexx($externalAccount, $payload),
            default => throw new InvalidArgumentException('unsupported_payment_event_provider'),
        };
    }

    /** This offline lane models Connect events with explicit event.account; standalone events are not enabled. */
    private function stripe(string $account, array $payload): array
    {
        $object = $payload['data']['object'] ?? null;
        if (($payload['object'] ?? null) !== 'event' || ($payload['livemode'] ?? null) !== false
            || ($payload['account'] ?? null) !== $account || ! is_array($object)
            || ($object['object'] ?? null) !== 'checkout.session' || ($object['livemode'] ?? null) !== false
            || ! $this->identifier($payload['id'] ?? null, 'evt_') || ! $this->identifier($object['id'] ?? null, 'cs_')
            || ! in_array($payload['type'] ?? null, self::STRIPE_EVENTS, true)
            || ! is_int($object['amount_total'] ?? null) || $object['amount_total'] <= 0
            || ($object['currency'] ?? null) !== 'chf' || ! $this->reference($object['client_reference_id'] ?? null)
            || ! in_array($object['payment_status'] ?? null, ['paid', 'unpaid', 'no_payment_required'], true)) {
            throw new InvalidArgumentException('invalid_stripe_event');
        }

        return ['provider' => 'stripe', 'event_key' => $payload['id'], 'event_type' => $payload['type'],
            'object_kind' => 'checkout', 'object_id' => $object['id'],
            'semantic_hash' => hash('sha256', json_encode(['account' => $account, 'type' => $payload['type'],
                'object' => $object['id'], 'test' => true, 'reference' => $object['client_reference_id'],
                'amount' => $object['amount_total'], 'currency' => $object['currency'],
                'payment_status' => $object['payment_status'], 'status' => $object['status'] ?? null,
                'api_version' => $payload['api_version'] ?? null], JSON_THROW_ON_ERROR))];
    }

    private function payrexx(string $account, array $payload): array
    {
        $transaction = $payload['transaction'] ?? null;
        $instance = is_array($transaction) ? ($transaction['instance'] ?? null) : null;
        if (! is_array($transaction) || ! is_array($instance) || ($instance['uuid'] ?? null) !== $account
            || ($transaction['mode'] ?? null) !== 'TEST'
            || ! is_int($transaction['id'] ?? null) || $transaction['id'] <= 0
            || ! is_int($transaction['amount'] ?? null) || $transaction['amount'] < 0
            || ! in_array($transaction['status'] ?? null, self::PAYREXX_STATUSES, true)
            || ! is_string($transaction['time'] ?? null)
            || ! $this->timestamp($transaction['time'])
            || ($transaction['invoice']['currency'] ?? null) !== 'CHF'
            || ! $this->reference($transaction['invoice']['referenceId'] ?? null)
            || (isset($transaction['referenceId']) && $transaction['referenceId'] !== $transaction['invoice']['referenceId'])) {
            throw new InvalidArgumentException('invalid_payrexx_event');
        }
        $originalId = $transaction['originalTransactionId'] ?? null;
        if ($originalId !== null && (! is_int($originalId) || $originalId <= 0)) {
            throw new InvalidArgumentException('invalid_payrexx_original_id');
        }
        if (in_array($transaction['status'], ['refunded', 'partially-refunded'], true) && $originalId === null) {
            throw new InvalidArgumentException('missing_payrexx_original_id');
        }
        // Payrexx documents no event UUID. Canonical semantic data survives JSON reordering and excludes PII.
        $semantic = ['transaction_id' => $transaction['id'], 'time' => $transaction['time'],
            'status' => $transaction['status'], 'amount' => $transaction['amount'],
            'original_id' => $originalId, 'currency' => 'CHF', 'account' => $account];

        return ['provider' => 'payrexx', 'event_key' => 'payrexx-'.hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR)),
            'event_type' => 'transaction.'.$transaction['status'], 'object_kind' => 'payment',
            'object_id' => (string) ($originalId ?? $transaction['id']),
            'semantic_hash' => hash('sha256', json_encode($semantic + ['reference' => $transaction['invoice']['referenceId'],
                'payment_type' => $transaction['paymentType'] ?? null], JSON_THROW_ON_ERROR))];
    }

    private function reference(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9:_-]{1,100}\z/D', $value) === 1;
    }

    private function timestamp(string $value): bool
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:[+-]\d{2}:\d{2}|Z)?\z/D', $value)) {
            return false;
        }
        if (preg_match('/([+-])(\d{2}):(\d{2})\z/D', $value, $offset)
            && ((int) $offset[2] > 14 || (int) $offset[3] > 59 || ((int) $offset[2] === 14 && (int) $offset[3] !== 0))) {
            return false;
        }
        try {
            $date = new \DateTimeImmutable($value);
            $errors = \DateTimeImmutable::getLastErrors();

            return ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->format('Y-m-d H:i:s') === str_replace('T', ' ', substr($value, 0, 19));
        } catch (\Throwable) {
            return false;
        }
    }

    private function identifier(mixed $id, string $prefix): bool
    {
        return is_string($id) && str_starts_with($id, $prefix) && strlen($id) > strlen($prefix) && preg_match('/\A[A-Za-z0-9_]{4,120}\z/D', $id) === 1;
    }
}
