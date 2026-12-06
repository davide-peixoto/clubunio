<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;

/** Documented EPMS POST /payments shapes with synthetic TWINT profiles, no transport. */
final class RaiseNowInitialization
{
    public const RETURN_URL = 'https://clubunio.invalid/simulation/return';

    public const REDIRECT_URL = 'https://clubunio.invalid/simulation/redirect';

    public function syntheticProfile(array $context): array
    {
        $this->validateContext($context);

        return ['tenant_id' => $context['tenant_id'], 'connection_id' => $context['connection_id'],
            'account_uuid' => RaiseNowAdapter::accountUuid($context),
            'profile_uuid' => $this->uuid('profile:'.$context['tenant_id'].':'.$context['connection_id']),
            'payment_method' => 'twint', 'test_mode' => true];
    }

    public function simulate(array $context, array $profile, string $scenario = 'pending'): array
    {
        $this->validateContext($context);
        $expected = $this->syntheticProfile($context);
        if ($profile !== $expected) {
            throw new InvalidArgumentException('raisenow_profile_mismatch');
        }
        if (! in_array($scenario, ['pending', 'redirect', 'succeeded', 'failed'], true)) {
            throw new InvalidArgumentException('invalid_raisenow_scenario');
        }
        $status = in_array($scenario, ['pending', 'redirect'], true) ? 'pending' : $scenario;
        $response = ['objects' => ['payment_uuid' => $this->paymentUuid($context),
            'payment_status' => $status, 'reason' => $status === 'failed' ? 'declined' : $status],
            'action' => ['action_type' => $scenario === 'redirect' ? 'redirect' : 'none']];
        if ($scenario === 'redirect') {
            $response['action']['url'] = self::REDIRECT_URL;
        }
        $validated = $this->validateResponse($context, $response);

        return ['simulation' => true, 'provider' => 'raisenow', 'status' => 'pending',
            'scenario' => $scenario, 'provider_status' => $validated['provider_status'],
            'action_type' => $validated['action_type'], 'checkout_url' => null,
            'amount_minor' => $context['amount_minor'], 'currency' => $context['currency'],
            'reference' => $context['reference'],
            'request' => ['method' => 'POST', 'path' => '/payments', 'headers' => ['Accept-Encoding' => 'gzip'], 'body' => [
                'account_uuid' => $profile['account_uuid'], 'profile' => $profile['profile_uuid'],
                'payment_method' => $profile['payment_method'], 'test_mode' => true,
                // Money.value is a string in current OpenAPI; guide examples also show integers.
                'amount' => ['value' => (string) $context['amount_minor'], 'currency' => $context['currency']],
                'return_url' => self::RETURN_URL,
                'custom_parameters' => ['clubunio_reference' => $context['reference']],
            ]], 'response' => $response];
    }

    /** Validate an injected synthetic response, never a browser redirect or live provider response. */
    public function validateResponse(array $context, array $response): array
    {
        $this->validateContext($context);
        $objects = $response['objects'] ?? [];
        $action = $response['action'] ?? [];
        if (! is_array($objects) || ! is_array($action)
            || ($objects['payment_uuid'] ?? null) !== $this->paymentUuid($context)
            || ! in_array($objects['payment_status'] ?? null, ['pending', 'succeeded', 'failed'], true)
            || ! in_array($action['action_type'] ?? null, ['none', 'redirect'], true)
            || ! is_string($objects['reason'] ?? null)) {
            throw new InvalidArgumentException('invalid_raisenow_response');
        }
        if ($action['action_type'] === 'redirect') {
            if (($action['url'] ?? null) !== self::REDIRECT_URL || $objects['payment_status'] !== 'pending') {
                throw new InvalidArgumentException('invalid_raisenow_redirect');
            }
        } elseif (array_key_exists('url', $action)) {
            throw new InvalidArgumentException('invalid_raisenow_redirect');
        }

        return ['simulation' => true, 'provider_status' => $objects['payment_status'],
            'action_type' => $action['action_type'], 'checkout_url' => null];
    }

    private function validateContext(array $context): void
    {
        foreach (['tenant_id', 'connection_id', 'invoice_id', 'amount_minor'] as $name) {
            if (! is_int($context[$name] ?? null) || $context[$name] <= 0) {
                throw new InvalidArgumentException('invalid_raisenow_context');
            }
        }
        if (($context['mode'] ?? null) !== 'simulation' || ($context['currency'] ?? null) !== 'CHF'
            || ! is_string($context['reference'] ?? null)
            || ! preg_match('/\A[a-zA-Z0-9:_-]{1,100}\z/D', $context['reference'])
            || array_diff(array_keys($context), ['mode', 'tenant_id', 'connection_id', 'invoice_id', 'amount_minor', 'currency', 'reference'])) {
            throw new InvalidArgumentException('invalid_raisenow_context');
        }
    }

    private function paymentUuid(array $context): string
    {
        return $this->uuid('payment:'.implode(':', [$context['tenant_id'], $context['connection_id'], $context['invoice_id'], $context['reference']]));
    }

    private function uuid(string $seed): string
    {
        $hash = hash('sha256', 'clubunio-initialization:'.$seed);

        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-8'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }
}
