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
        return ['id' => 'cs_test_simulation', 'object' => 'checkout.session', 'livemode' => false,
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
                'paid' => 'paid', 'unpaid' => ($s['status'] ?? '') === 'expired' ? 'cancelled' : 'pending', default => 'review'
            }];
    }
}
