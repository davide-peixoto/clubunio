<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;
use LogicException;

/** Offline contract laboratory only. No credentials, network or settlement writes. */
final class PaymentAdapterRegistry
{
    public function providers(): array
    {
        return ['raisenow', 'stripe', 'payrexx', 'sumup', 'saferpay'];
    }

    public function capabilities(string $provider): array
    {
        $this->adapter($provider);

        return match ($provider) {
            'raisenow' => ['simulation.incoming.read', 'simulation.snapshot', 'simulation.payment.initialize'],
            'saferpay' => ['simulation.checkout', 'simulation.snapshot', 'simulation.lifecycle'],
            default => ['simulation.checkout', 'simulation.snapshot'],
        };
    }

    public function simulateCheckout(string $provider, array $context): array
    {
        if ($provider === 'raisenow') {
            throw new LogicException('incoming_only_provider');
        }

        return $this->simulate($provider, $context);
    }

    public function simulateIncoming(string $provider, array $context): array
    {
        if ($provider !== 'raisenow') {
            throw new LogicException('incoming_contract_unavailable');
        }

        return $this->simulate($provider, $context);
    }

    public function simulateInitialization(string $provider, array $context, array $profile, string $scenario = 'pending'): array
    {
        if ($provider !== 'raisenow') {
            throw new LogicException('initialization_contract_unavailable');
        }

        return (new RaiseNowInitialization)->simulate($context, $profile, $scenario);
    }

    public function simulateLifecycle(string $provider, array $context, string $scenario = 'captured'): array
    {
        if ($provider !== 'saferpay') {
            throw new LogicException('lifecycle_contract_unavailable');
        }

        return (new SaferpayPaymentSimulation)->run($this->validate($context) + ['mode' => 'simulation'], $scenario);
    }

    private function simulate(string $provider, array $context): array
    {
        $context = $this->validate($context);
        $adapter = $this->adapter($provider);
        $request = $adapter->request($context);

        return [
            'simulation' => true, 'provider' => $provider,
            'reference' => $context['reference'], 'status' => 'pending',
            'amount_minor' => $context['amount_minor'], 'currency' => $context['currency'],
            'checkout_url' => null,
            'request' => $request, 'response' => $adapter->fixture($context),
            'contract_status' => $request === null ? 'schema_unverified' : 'offline_fixture',
            'documentation' => $adapter->documentation(),
        ];
    }

    /** Normalize an API-retrieved synthetic fixture, never an untrusted webhook. */
    public function simulateSnapshot(string $provider, array $context, array $snapshot): array
    {
        $context = $this->validate($context);
        $value = $this->adapter($provider)->normalize($snapshot);
        if (in_array($provider, ['stripe', 'payrexx'], true)) {
            $expectedId = $provider === 'stripe' ? StripeAdapter::checkoutId($context) : (int) PayrexxAdapter::paymentId($context);
            if (($value['external_id'] ?? null) !== $expectedId) {
                throw new InvalidArgumentException('payment_snapshot_identifier_mismatch');
            }
        }
        if ($provider === 'saferpay') {
            // A short provider OrderId avoids truncation by TWINT/iDEAL. Resolve it
            // back only inside the original server-selected simulation context.
            $expected = (new SaferpayAdapter)->fixture($context)['Transaction'];
            if (($value['reference'] ?? null) !== $expected['OrderId']
                || ($value['external_id'] ?? null) !== $expected['Id']) {
                throw new InvalidArgumentException('saferpay_transaction_mismatch');
            }
            $value['reference'] = $context['reference'];
        }
        if ($provider === 'raisenow' && (($value['account_uuid'] ?? null) !== RaiseNowAdapter::accountUuid($context)
            || ($value['organisation_uuid'] ?? null) !== RaiseNowAdapter::organisationUuid($context))) {
            throw new InvalidArgumentException('raisenow_account_mismatch');
        }
        if (($value['reference'] ?? null) !== $context['reference']
            || ($value['amount_minor'] ?? null) !== $context['amount_minor']
            || strtoupper((string) ($value['currency'] ?? '')) !== $context['currency']
            || empty($value['external_id'])) {
            throw new InvalidArgumentException('payment_snapshot_mismatch');
        }

        return ['simulation' => true, 'provider' => $provider, 'tenant_id' => $context['tenant_id'],
            'connection_id' => $context['connection_id'], 'invoice_id' => $context['invoice_id']] + $value;
    }

    public function adapter(string $provider): PaymentAdapter
    {
        return match ($provider) {
            'raisenow' => new RaiseNowAdapter,
            'stripe' => new StripeAdapter,
            'payrexx' => new PayrexxAdapter,
            'sumup' => new SumUpAdapter,
            'saferpay' => new SaferpayAdapter,
            default => throw new InvalidArgumentException('unknown_payment_provider'),
        };
    }

    private function validate(array $context): array
    {
        foreach (['tenant_id', 'connection_id', 'invoice_id', 'amount_minor'] as $key) {
            if (! isset($context[$key]) || ! is_int($context[$key]) || $context[$key] <= 0) {
                throw new InvalidArgumentException('invalid_payment_context');
            }
        }
        if (($context['mode'] ?? 'simulation') !== 'simulation') {
            throw new LogicException('live_payment_transport_unavailable');
        }
        if (($context['currency'] ?? null) !== 'CHF'
            || ! is_string($context['reference'] ?? null)
            || ! preg_match('/\A[a-zA-Z0-9:_-]{1,100}\z/D', $context['reference'])) {
            throw new InvalidArgumentException('invalid_payment_context');
        }

        // Only server-selected tenant and connection context may be supplied by callers.
        return $context;
    }
}
