<?php

namespace App\ClubUnio\Integrations\Payments;

/** Current EPMS/Hub incoming payment contract. No hosted checkout is claimed. */
final class RaiseNowAdapter implements PaymentAdapter
{
    public function id(): string
    {
        return 'raisenow';
    }

    public function documentation(): string
    {
        return 'https://assets.raisenow.io/specs/api-public.json';
    }

    public function request(array $context): array
    {
        return ['method' => 'GET', 'path' => '/payments/'.self::uuid('payment:'.$context['reference']),
            'headers' => ['Accept-Encoding' => 'gzip']];
    }

    public function fixture(array $context): array
    {
        return ['uuid' => self::uuid('payment:'.$context['reference']),
            'account_uuid' => self::accountUuid($context), 'organisation_uuid' => self::organisationUuid($context),
            'amount' => $context['amount_minor'], 'currency_identifier' => $context['currency'],
            'test_mode' => true, 'payment_provider' => 'twint', 'payment_method' => 'twint',
            'last_status' => 'pending', 'last_status_reason' => 'new',
            'custom_parameters' => ['clubunio_reference' => $context['reference']]];
    }

    public function normalize(array $snapshot): array
    {
        if (($snapshot['test_mode'] ?? false) !== true) {
            throw new \InvalidArgumentException('invalid_raisenow_fixture');
        }

        return ['external_id' => $snapshot['uuid'] ?? null,
            'reference' => $snapshot['custom_parameters']['clubunio_reference'] ?? null,
            'amount_minor' => $snapshot['amount'] ?? null, 'currency' => $snapshot['currency_identifier'] ?? null,
            'account_uuid' => $snapshot['account_uuid'] ?? null, 'organisation_uuid' => $snapshot['organisation_uuid'] ?? null,
            'status' => match ($snapshot['last_status'] ?? '') {
                'succeeded' => 'paid', 'pending' => 'pending', 'failed' => 'failed', 'refunded' => 'refunded',
                'partially_refunded' => 'partially_refunded', 'reversed' => 'reversed', default => 'review',
            }];
    }

    public static function accountUuid(array $context): string
    {
        return self::uuid('account:'.$context['tenant_id'].':'.$context['connection_id']);
    }

    public static function organisationUuid(array $context): string
    {
        return self::uuid('organisation:'.$context['tenant_id']);
    }

    private static function uuid(string $seed): string
    {
        $hash = hash('sha256', 'clubunio-simulation:'.$seed);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-8'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }
}
