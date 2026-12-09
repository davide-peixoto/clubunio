<?php

namespace App\ClubUnio\Integrations\Payments;

final class SumUpAdapter implements PaymentAdapter
{
    public function id(): string
    {
        return 'sumup';
    }

    public function documentation(): string
    {
        return 'https://developer.sumup.com/api/checkouts/create/';
    }

    public function request(array $c): array
    {
        return ['method' => 'POST', 'path' => '/v0.1/checkouts', 'body' => [
            'checkout_reference' => $c['reference'], 'amount' => json_decode(self::major($c['amount_minor']), true, 512, JSON_THROW_ON_ERROR),
            'currency' => $c['currency'], 'merchant_code' => 'SIMULATION_ONLY',
            'hosted_checkout' => ['enabled' => true], 'redirect_url' => 'https://clubunio.invalid/simulation/return',
        ]];
    }

    public function fixture(array $c): array
    {
        return ['id' => 'simulation-sumup', 'checkout_reference' => $c['reference'],
            'amount' => json_decode(self::major($c['amount_minor']), true, 512, JSON_THROW_ON_ERROR), 'currency' => $c['currency'],
            'merchant_code' => 'SIMULATION_ONLY', 'status' => 'PENDING'];
    }

    public function normalize(array $s): array
    {
        $amount = (string) ($s['amount'] ?? '');
        $minor = preg_match('/\A([0-9]{1,10})(?:\.([0-9]{1,2}))?\z/D', $amount, $m)
            ? ((int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0')) : null;

        return ['external_id' => $s['id'] ?? null, 'reference' => $s['checkout_reference'] ?? null,
            'amount_minor' => $minor, 'currency' => $s['currency'] ?? null,
            'status' => match ($s['status'] ?? '') {
                'PAID' => 'paid', 'PENDING' => 'pending', 'FAILED' => 'failed', default => 'review'
            }];
    }

    private static function major(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
