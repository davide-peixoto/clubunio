<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use InvalidArgumentException;

/** Routing hints only. Neither signed events nor nonce callbacks prove payment state. */
final class SandboxPaymentEventEnvelope
{
    public function stripe(string $account, #[\SensitiveParameter] string $body): array
    {
        if ($body === '' || strlen($body) > 65536) throw new InvalidArgumentException('payment_event_body_limit');
        $event = json_decode($body, true, 24, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        $object = $event['data']['object'] ?? null;
        if (! is_array($event) || ($event['object'] ?? null) !== 'event' || ($event['livemode'] ?? null) !== false
            || (array_key_exists('account', $event) && $event['account'] !== $account)
            || ! is_array($object) || ($object['object'] ?? null) !== 'checkout.session' || ($object['livemode'] ?? null) !== false
            || ! $this->id($event['id'] ?? null, 'evt_') || ! $this->id($object['id'] ?? null, 'cs_test_')
            || ! in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired'], true)) {
            throw new InvalidArgumentException('invalid_stripe_event');
        }
        // Keep only identifiers/type plus a fingerprint; no customer or payment details persist.
        $semantic = ['account' => $account, 'type' => $event['type'], 'object' => $object['id'],
            'payment_status' => $object['payment_status'] ?? null, 'status' => $object['status'] ?? null,
            'amount' => $object['amount_total'] ?? null, 'currency' => $object['currency'] ?? null,
            'reference' => $object['client_reference_id'] ?? null];

        return ['provider' => 'stripe', 'event_key' => $event['id'], 'event_type' => $event['type'],
            'object_kind' => 'checkout', 'object_id' => $object['id'],
            'semantic_hash' => hash('sha256', json_encode($semantic, JSON_THROW_ON_ERROR))];
    }

    public function callback(string $provider, int $accountId, int $transactionId, string $source): array
    {
        if (! in_array($provider, ['stripe', 'sumup', 'saferpay'], true) || $accountId < 1 || $transactionId < 1
            || ! in_array($source, ['notification', 'browser_return'], true)) throw new InvalidArgumentException('invalid_sandbox_callback');
        $hash = hash('sha256', json_encode([$provider, $accountId, $transactionId, $source], JSON_THROW_ON_ERROR));

        return ['provider' => $provider, 'event_key' => 'sandbox-'.$hash, 'event_type' => 'sandbox.'.$source,
            'object_kind' => 'transaction', 'object_id' => (string) $transactionId, 'semantic_hash' => $hash];
    }

    private function id(mixed $id, string $prefix): bool
    {
        return is_string($id) && str_starts_with($id, $prefix) && strlen($id) > strlen($prefix)
            && preg_match('/\A[A-Za-z0-9_]{4,120}\z/D', $id) === 1;
    }
}
