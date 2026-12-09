<?php

namespace App\ClubUnio\Integrations\Payments;

final class SaferpayAdapter implements PaymentAdapter
{
    public function id(): string
    {
        return 'saferpay';
    }

    public function documentation(): string
    {
        return 'https://saferpay.github.io/jsonapi/';
    }

    public function request(array $c): array
    {
        return (new SaferpayPaymentSimulation)->initialize($c + ['mode' => 'simulation'])['request'];
    }

    public function fixture(array $c): array
    {
        // Assert reports AUTHORIZED before Capture. Authorization alone is never paid.
        return ['Transaction' => ['Type' => 'PAYMENT', 'Id' => self::transactionId($c), 'Status' => 'AUTHORIZED',
            'Amount' => ['Value' => (string) $c['amount_minor'], 'CurrencyCode' => $c['currency']], 'OrderId' => self::orderId($c)]];
    }

    public static function orderId(array $context): string
    {
        return 'cu-'.substr(hash('sha256', implode(':', [$context['tenant_id'], $context['connection_id'], $context['invoice_id'], $context['reference'], $context['amount_minor'], $context['currency']])), 0, 40);
    }

    public static function transactionId(array $context): string
    {
        return substr(hash('sha256', 'transaction:'.self::orderId($context)), 0, 40);
    }

    public function normalize(array $s): array
    {
        $t = $s['Transaction'] ?? [];
        if (($t['Type'] ?? null) !== 'PAYMENT') {
            throw new \InvalidArgumentException('saferpay_payment_type_mismatch');
        }
        $raw = $t['Amount']['Value'] ?? '';

        return ['external_id' => $t['Id'] ?? null, 'reference' => $t['OrderId'] ?? null,
            'amount_minor' => is_string($raw) && preg_match('/\A[0-9]{1,12}\z/D', $raw) ? (int) $raw : null,
            'currency' => $t['Amount']['CurrencyCode'] ?? null,
            'status' => match ($t['Status'] ?? '') {
                'CAPTURED' => 'paid', 'AUTHORIZED', 'PENDING' => 'pending', 'CANCELED' => 'cancelled', default => 'review'
            }];
    }
}
