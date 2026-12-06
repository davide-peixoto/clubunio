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
        if (strlen($c['reference']) > 80) {
            throw new \InvalidArgumentException('saferpay_order_reference_too_long');
        }

        return ['method' => 'POST', 'path' => '/Payment/v1/PaymentPage/Initialize', 'body' => [
            'RequestHeader' => ['SpecVersion' => '1.55', 'CustomerId' => '000000', 'RequestId' => substr(hash('sha256', 'initialize:'.$c['reference']), 0, 40), 'RetryIndicator' => 0],
            'TerminalId' => '00000000', 'Payment' => ['Amount' => ['Value' => (string) $c['amount_minor'], 'CurrencyCode' => $c['currency']], 'OrderId' => $c['reference']],
            'ReturnUrl' => 'https://clubunio.invalid/simulation/return',
        ]];
    }

    public function fixture(array $c): array
    {
        // Assert reports AUTHORIZED before Capture. Authorization alone is never paid.
        return ['Transaction' => ['Id' => 'simulation-saferpay', 'Status' => 'AUTHORIZED',
            'Amount' => ['Value' => (string) $c['amount_minor'], 'CurrencyCode' => $c['currency']], 'OrderId' => $c['reference']]];
    }

    public function normalize(array $s): array
    {
        $t = $s['Transaction'] ?? [];
        $raw = $t['Amount']['Value'] ?? '';

        return ['external_id' => $t['Id'] ?? null, 'reference' => $t['OrderId'] ?? null,
            'amount_minor' => is_string($raw) && preg_match('/\A[0-9]{1,12}\z/D', $raw) ? (int) $raw : null,
            'currency' => $t['Amount']['CurrencyCode'] ?? null,
            'status' => match ($t['Status'] ?? '') {
                'CAPTURED' => 'paid', 'AUTHORIZED' => 'pending', 'CANCELED' => 'cancelled', default => 'review'
            }];
    }
}
