<?php

namespace App\ClubUnio\Integrations\Payments;

final class PayrexxAdapter implements PaymentAdapter
{
    public function id(): string
    {
        return 'payrexx';
    }

    public function documentation(): string
    {
        return 'https://developers.payrexx.com/reference/create-a-gateway';
    }

    public function request(array $c): array
    {
        if ($c['amount_minor'] > 2147483647) {
            throw new \InvalidArgumentException('payrexx_amount_too_large');
        }

        return ['method' => 'POST', 'path' => '/v1.19/Gateway/', 'body' => [
            'amount' => $c['amount_minor'], 'currency' => $c['currency'], 'referenceId' => $c['reference'],
            'purpose' => $c['reference'], 'successRedirectUrl' => 'https://clubunio.invalid/simulation/return',
            'cancelRedirectUrl' => 'https://clubunio.invalid/simulation/cancel',
        ]];
    }

    public function fixture(array $c): array
    {
        return ['transaction' => ['id' => (int) self::paymentId($c), 'uuid' => substr(hash('sha256', self::paymentId($c)), 0, 40),
            'mode' => 'TEST', 'amount' => $c['amount_minor'],
            'status' => 'waiting', 'invoice' => ['currency' => $c['currency'], 'referenceId' => $c['reference']]]];
    }

    public function normalize(array $s): array
    {
        $t = $s['transaction'] ?? [];
        if (($t['mode'] ?? '') !== 'TEST') {
            throw new \InvalidArgumentException('invalid_payrexx_fixture');
        }

        return ['external_id' => $t['id'] ?? null, 'reference' => $t['invoice']['referenceId'] ?? null,
            'amount_minor' => $t['amount'] ?? null, 'currency' => $t['invoice']['currency'] ?? null,
            'status' => match ($t['status'] ?? '') {
                'confirmed' => 'paid', 'waiting', 'reserved', 'authorized' => 'pending', 'cancelled', 'expired' => 'cancelled',
                'declined', 'error' => 'failed', 'refunded' => 'refunded', 'partially-refunded' => 'partially_refunded',
                'chargeback' => 'reversed', default => 'review'
            }];
    }

    public static function checkoutId(array $context): string
    {
        return self::scopedId($context, 'gateway');
    }

    public static function paymentId(array $context): string
    {
        return self::scopedId($context, 'transaction');
    }

    private static function scopedId(array $context, string $kind): string
    {
        $hash = hash('sha256', json_encode([$kind, $context['tenant_id'], $context['connection_id'],
            $context['invoice_id'], $context['reference'], $context['amount_minor'], $context['currency']], JSON_THROW_ON_ERROR));

        return (string) (hexdec(substr($hash, 0, 7)) + 1);
    }
}
