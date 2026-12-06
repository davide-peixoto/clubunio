<?php

namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\Payments\PaymentAdapterRegistry;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class PaymentAdapterRegistryTest extends TestCase
{
    private function context(): array
    {
        return ['tenant_id' => 7, 'connection_id' => 9, 'invoice_id' => 42,
            'amount_minor' => 12345, 'currency' => 'CHF', 'reference' => 'cu:7:9:42:attempt-1'];
    }

    public function test_all_simulations_are_pending_and_never_return_a_payable_url(): void
    {
        $registry = new PaymentAdapterRegistry;
        $this->assertCount(5, $registry->providers());
        foreach ($registry->providers() as $provider) {
            $result = $provider === 'raisenow' ? $registry->simulateIncoming($provider, $this->context()) : $registry->simulateCheckout($provider, $this->context());
            $this->assertTrue($result['simulation']);
            $this->assertSame('pending', $result['status']);
            $this->assertNull($result['checkout_url']);
            $this->assertSame(12345, $result['amount_minor']);
            $this->assertSame($this->context()['reference'], $result['reference']);
            $this->assertSame(match ($provider) {
                'raisenow' => ['simulation.incoming.read', 'simulation.snapshot', 'simulation.payment.initialize'],
                'saferpay' => ['simulation.checkout', 'simulation.snapshot', 'simulation.lifecycle'],
                default => ['simulation.checkout', 'simulation.snapshot'],
            }, $registry->capabilities($provider));
        }
    }

    public function test_provider_requests_preserve_documented_units_and_reference_fields(): void
    {
        $r = new PaymentAdapterRegistry;
        $c = $this->context();
        $stripe = $r->simulateCheckout('stripe', $c)['request']['body'];
        $this->assertSame(12345, $stripe['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame($c['reference'], $stripe['client_reference_id']);
        $sumup = $r->simulateCheckout('sumup', $c)['request']['body'];
        $this->assertSame(123.45, $sumup['amount']);
        $this->assertSame($c['reference'], $sumup['checkout_reference']);
        $this->assertTrue($sumup['hosted_checkout']['enabled']);
        $payrexx = $r->simulateCheckout('payrexx', $c)['request']['body'];
        $this->assertSame(12345, $payrexx['amount']);
        $this->assertSame($c['reference'], $payrexx['referenceId']);
        $saferpay = $r->simulateCheckout('saferpay', $c)['request']['body'];
        $this->assertSame('12345', $saferpay['Payment']['Amount']['Value']);
        $this->assertLessThanOrEqual(50, strlen($saferpay['RequestHeader']['RequestId']));
        $this->assertSame(\App\ClubUnio\Integrations\Payments\SaferpayAdapter::orderId($c), $saferpay['Payment']['OrderId']);
    }

    public function test_snapshot_comparison_rejects_changed_reference_amount_and_currency(): void
    {
        $r = new PaymentAdapterRegistry;
        foreach (['raisenow', 'stripe', 'sumup', 'payrexx', 'saferpay'] as $provider) {
            $fixture = ($provider === 'raisenow' ? $r->simulateIncoming($provider, $this->context()) : $r->simulateCheckout($provider, $this->context()))['response'];
            $result = $r->simulateSnapshot($provider, $this->context(), $fixture);
            $this->assertSame('pending', $result['status']);
            foreach (['reference' => 'foreign', 'amount_minor' => 1, 'currency' => 'EUR'] as $key => $value) {
                $context = $this->context();
                $context[$key] = $value;
                try {
                    $r->simulateSnapshot($provider, $context, $fixture);
                    $this->fail('Mismatched snapshot accepted');
                } catch (InvalidArgumentException $exception) {
                    $this->assertNotEmpty($exception->getMessage());
                }
            }
        }
    }

    public function test_saferpay_authorization_does_not_mark_payment_paid(): void
    {
        $r = new PaymentAdapterRegistry;
        $c = $this->context();
        $fixture = $r->simulateCheckout('saferpay', $c)['response'];
        $this->assertSame('pending', $r->simulateSnapshot('saferpay', $c, $fixture)['status']);
        $fixture['Transaction']['Status'] = 'CAPTURED';
        $this->assertSame('paid', $r->simulateSnapshot('saferpay', $c, $fixture)['status']);
        $fixture['Transaction']['Status'] = 'FUTURE_STATUS';
        $this->assertSame('review', $r->simulateSnapshot('saferpay', $c, $fixture)['status']);
    }

    public function test_saferpay_short_provider_reference_roundtrips_full_invoice_reference_only_in_its_scope(): void
    {
        $registry = new PaymentAdapterRegistry;
        $context = array_replace($this->context(), ['reference' => 'cu-'.str_repeat('a', 64)]);
        $simulation = $registry->simulateCheckout('saferpay', $context);
        $this->assertLessThanOrEqual(50, strlen($simulation['request']['body']['Payment']['OrderId']));
        $this->assertSame(['Url' => 'https://clubunio.invalid/simulation/return'], $simulation['request']['body']['ReturnUrl']);
        $this->assertSame($context['reference'], $registry->simulateSnapshot('saferpay', $context, $simulation['response'])['reference']);
        foreach (['tenant_id', 'connection_id', 'invoice_id'] as $field) {
            try {
                $registry->simulateSnapshot('saferpay', array_replace($context, [$field => $context[$field] + 1]), $simulation['response']);
                $this->fail('Foreign Saferpay scope accepted');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('saferpay_transaction_mismatch', $exception->getMessage());
            }
        }
        $snapshot = $simulation['response'];
        $snapshot['Transaction']['Id'] = 'foreign-transaction';
        $this->expectException(InvalidArgumentException::class);
        $registry->simulateSnapshot('saferpay', $context, $snapshot);
    }

    public function test_saferpay_lifecycle_remains_a_pending_simulation_even_after_synthetic_capture(): void
    {
        $registry = new PaymentAdapterRegistry;
        $result = $registry->simulateLifecycle('saferpay', $this->context(), 'captured');
        $this->assertTrue($result['simulation']);
        $this->assertSame('pending', $result['status']);
        $this->assertNull($result['checkout_url']);
        $this->assertSame('paid', $result['payment_status']);
        $this->expectException(LogicException::class);
        $registry->simulateLifecycle('stripe', $this->context());
    }

    public function test_stripe_checkout_complete_does_not_mean_paid(): void
    {
        $r = new PaymentAdapterRegistry;
        $c = $this->context();
        $fixture = $r->simulateCheckout('stripe', $c)['response'];
        $fixture['status'] = 'complete';
        $this->assertSame('pending', $r->simulateSnapshot('stripe', $c, $fixture)['status']);
        $fixture['payment_status'] = 'paid';
        $this->assertSame('paid', $r->simulateSnapshot('stripe', $c, $fixture)['status']);
    }

    public function test_live_mode_is_rejected_for_every_provider(): void
    {
        $r = new PaymentAdapterRegistry;
        foreach ($r->providers() as $provider) {
            try {
                ($provider === 'raisenow' ? $r->simulateIncoming($provider, $this->context() + ['mode' => 'live']) : $r->simulateCheckout($provider, $this->context() + ['mode' => 'live']));
                $this->fail('Live accepted');
            } catch (LogicException $exception) {
                $this->assertSame('live_payment_transport_unavailable', $exception->getMessage());
            }
        }
    }

    public function test_invalid_amounts_and_identifiers_cannot_enter_a_simulation(): void
    {
        $r = new PaymentAdapterRegistry;
        foreach (['tenant_id', 'connection_id', 'invoice_id', 'amount_minor'] as $key) {
            foreach ([0, -1, '123', 1.23, null] as $invalid) {
                $c = $this->context();
                $c[$key] = $invalid;
                try {
                    $r->simulateCheckout('stripe', $c);
                    $this->fail('Invalid context accepted');
                } catch (InvalidArgumentException $exception) {
                    $this->assertSame('invalid_payment_context', $exception->getMessage());
                }
            }
        }
    }

    public function test_raisenow_current_hub_incoming_status_and_tenant_binding(): void
    {
        $r = new PaymentAdapterRegistry;
        $c = $this->context();
        $simulation = $r->simulateIncoming('raisenow', $c);
        $this->assertSame('offline_fixture', $simulation['contract_status']);
        $this->assertSame('GET', $simulation['request']['method']);
        $fixture = $simulation['response'];
        foreach (['succeeded' => 'paid', 'pending' => 'pending', 'failed' => 'failed', 'refunded' => 'refunded', 'partially_refunded' => 'partially_refunded', 'reversed' => 'reversed', 'new_future' => 'review'] as $remote => $local) {
            $fixture['last_status'] = $remote;
            $this->assertSame($local, $r->simulateSnapshot('raisenow', $c, $fixture)['status']);
        }
        $fixture['account_uuid'] = 'foreign';
        $this->expectException(InvalidArgumentException::class);
        $r->simulateSnapshot('raisenow', $c, $fixture);
    }

    public function test_raisenow_checkout_is_explicitly_unavailable(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('incoming_only_provider');
        (new PaymentAdapterRegistry)->simulateCheckout('raisenow', $this->context());
    }

    public function test_sumup_excess_precision_and_missing_reference_fail_closed(): void
    {
        $r = new PaymentAdapterRegistry;
        $c = $this->context();
        $fixture = $r->simulateCheckout('sumup', $c)['response'];
        $fixture['amount'] = '123.4501';
        $this->expectException(InvalidArgumentException::class);
        $r->simulateSnapshot('sumup', $c, $fixture);
    }
}
