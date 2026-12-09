<?php

namespace App\ClubUnio\Integrations\Payments;

final class StripeAdapter implements PaymentAdapter
{
    public function id(): string
    {
        return 'stripe';
    }

    public function documentation(): string
    {
        return 'https://docs.stripe.com/api/checkout/sessions/create';
    }

    public function request(array $c): array
    {
        return ['method' => 'POST', 'path' => '/v1/checkout/sessions', 'body' => [
            'mode' => 'payment', 'client_reference_id' => $c['reference'],
            'success_url' => 'https://clubunio.invalid/simulation/return',
            'cancel_url' => 'https://clubunio.invalid/simulation/cancel',
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'chf',
                'unit_amount' => $c['amount_minor'], 'product_data' => ['name' => $c['reference']]]]],
        ]];
    }

    public function fixture(array $c): array
    {
        return ['id' => self::checkoutId($c), 'object' => 'checkout.session', 'livemode' => false,
            'payment_intent' => self::paymentId($c),
            'client_reference_id' => $c['reference'], 'amount_total' => $c['amount_minor'],
            'currency' => 'chf', 'payment_status' => 'unpaid', 'status' => 'open'];
    }

    public function normalize(array $s): array
    {
        if (($s['object'] ?? '') !== 'checkout.session' || ($s['livemode'] ?? true) !== false) {
            throw new \InvalidArgumentException('invalid_stripe_fixture');
        }

        return ['external_id' => $s['id'] ?? null, 'reference' => $s['client_reference_id'] ?? null,
            'amount_minor' => $s['amount_total'] ?? null, 'currency' => strtoupper($s['currency'] ?? ''),
            'status' => match ($s['payment_status'] ?? '') {
                'paid' => 'paid',
                'unpaid' => match ($s['status'] ?? '') { 'expired' => 'cancelled', 'open', 'complete' => 'pending', default => 'review' },
                default => 'review'
            }];
    }

    public static function checkoutId(array $context): string
    {
        return 'cs_test_'.self::scopedId($context, 'checkout');
    }

    public static function paymentId(array $context): string
    {
        return 'pi_'.self::scopedId($context, 'payment');
    }

    private static function scopedId(array $context, string $kind): string
    {
        return substr(hash('sha256', json_encode([$kind, $context['tenant_id'], $context['connection_id'],
            $context['invoice_id'], $context['reference'], $context['amount_minor'], $context['currency']], JSON_THROW_ON_ERROR)), 0, 40);
    }
}
