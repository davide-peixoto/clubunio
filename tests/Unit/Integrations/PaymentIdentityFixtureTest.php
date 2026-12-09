<?php

namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\Payments\PaymentAdapterRegistry;
use App\ClubUnio\Integrations\Payments\PayrexxAdapter;
use App\ClubUnio\Integrations\Payments\StripeAdapter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PaymentIdentityFixtureTest extends TestCase
{
    private function context(): array
    {
        return ['tenant_id' => 1, 'connection_id' => 2, 'invoice_id' => 3,
            'amount_minor' => 12345, 'currency' => 'CHF', 'reference' => 'cu-1-2-3'];
    }

    public function test_provider_object_ids_are_stable_and_separate_payment_contexts(): void
    {
        foreach (['stripe', 'payrexx'] as $provider) {
            $adapter = (new PaymentAdapterRegistry)->adapter($provider);
            $fixture = $adapter->fixture($this->context());
            $id = $adapter->normalize($fixture)['external_id'];
            $this->assertSame($id, $adapter->normalize($adapter->fixture($this->context()))['external_id']);
            foreach (['tenant_id' => 9, 'connection_id' => 9, 'invoice_id' => 9, 'amount_minor' => 100, 'reference' => 'new-attempt'] as $field => $value) {
                $other = $adapter->normalize($adapter->fixture(array_replace($this->context(), [$field => $value])));
                $this->assertNotSame($id, $other['external_id']);
            }
        }
        $this->assertStringStartsWith('cs_test_', StripeAdapter::checkoutId($this->context()));
        $this->assertStringStartsWith('pi_', StripeAdapter::paymentId($this->context()));
        $this->assertTrue(ctype_digit(PayrexxAdapter::paymentId($this->context())));
    }

    public function test_snapshot_for_foreign_checkout_or_transaction_is_rejected(): void
    {
        foreach (['stripe', 'payrexx'] as $provider) {
            $registry = new PaymentAdapterRegistry;
            $fixture = $registry->simulateCheckout($provider, $this->context())['response'];
            if ($provider === 'stripe') {
                $fixture['id'] = 'cs_test_foreign';
            } else {
                $fixture['transaction']['id']++;
            }
            try {
                $registry->simulateSnapshot($provider, $this->context(), $fixture);
                $this->fail('A foreign payment object was accepted');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('payment_snapshot_identifier_mismatch', $exception->getMessage());
            }
        }
    }

    public function test_unknown_stripe_session_state_and_pending_payrexx_refund_require_review(): void
    {
        $registry = new PaymentAdapterRegistry;
        $stripe = $registry->simulateCheckout('stripe', $this->context())['response'];
        $stripe['status'] = 'future_unknown_state';
        $this->assertSame('review', $registry->simulateSnapshot('stripe', $this->context(), $stripe)['status']);
        $payrexx = $registry->simulateCheckout('payrexx', $this->context())['response'];
        $payrexx['transaction']['status'] = 'refund_pending';
        $this->assertSame('review', $registry->simulateSnapshot('payrexx', $this->context(), $payrexx)['status']);
        $this->expectException(InvalidArgumentException::class);
        $registry->simulateCheckout('payrexx', array_replace($this->context(), ['amount_minor' => 2147483648]));
    }
}
