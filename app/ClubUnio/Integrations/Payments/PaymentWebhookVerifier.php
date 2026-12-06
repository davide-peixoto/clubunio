<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;

/** Reusable pure verification primitives; no public webhook route is activated. */
final class PaymentWebhookVerifier
{
    public function stripe(string $rawBody, string $signature, string $secret, int $now): bool
    {
        if ($secret === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $signature) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key][] = $value;
        }
        $timestamp = $parts['t'][0] ?? '';
        if (! ctype_digit($timestamp) || abs($now - (int) $timestamp) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
        foreach ($parts['v1'] ?? [] as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    public function raisenow(string $rawBody, string $signature, string $secret): bool
    {
        return $secret !== '' && hash_equals(base64_encode(hash_hmac('sha512', $rawBody, $secret, true)), $signature);
    }

    public function payrexx(string $rawBody, string $signature, string $secret): bool
    {
        return $secret !== '' && hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    /** SumUp documents API re-read, not a signing header. Callback is an offline fixture transport. */
    public function simulateSumUpNotification(array $context, string $rawBody, callable $retrieve): array
    {
        $event = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
        $id = $event['id'] ?? null;
        if (($event['event_type'] ?? '') !== 'CHECKOUT_STATUS_CHANGED'
            || ! is_string($id) || ! preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/D', $id)
            || ($context['external_id'] ?? null) !== $id) {
            throw new InvalidArgumentException('unmapped_sumup_notification');
        }
        $snapshot = $retrieve($id);
        if (! is_array($snapshot) || ($snapshot['id'] ?? null) !== $id) {
            throw new InvalidArgumentException('sumup_reread_mismatch');
        }

        return (new PaymentAdapterRegistry)->simulateSnapshot('sumup', $context, $snapshot);
    }
}
