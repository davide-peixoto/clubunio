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
        return ['method' => 'POST', 'path' => '/v1.19/Gateway/', 'body' => [
            'amount' => $c['amount_minor'], 'currency' => $c['currency'], 'referenceId' => $c['reference'],
            'purpose' => $c['reference'], 'successRedirectUrl' => 'https://clubunio.invalid/simulation/return',
            'cancelRedirectUrl' => 'https://clubunio.invalid/simulation/cancel',
        ]];
    }

    public function fixture(array $c): array
    {
        return ['transaction' => ['id' => 1234, 'mode' => 'TEST', 'amount' => $c['amount_minor'],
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
                'confirmed' => 'paid', 'waiting', 'reserved', 'authorized' => 'pending', 'cancelled', 'expired' => 'cancelled', 'declined', 'error' => 'failed', 'refunded' => 'refunded', 'partially-refunded' => 'partially_refunded', default => 'review'
            }];
    }
}
