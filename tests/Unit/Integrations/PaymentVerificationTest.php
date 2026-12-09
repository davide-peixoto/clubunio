<?php

namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\Payments\PaymentAdapterRegistry;
use App\ClubUnio\Integrations\Payments\PaymentRefundSimulation;
use App\ClubUnio\Integrations\Payments\PaymentWebhookVerifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PaymentVerificationTest extends TestCase
{
    private function context(): array
    {
        return ['tenant_id' => 1, 'connection_id' => 2, 'invoice_id' => 3,
            'amount_minor' => 12345, 'currency' => 'CHF', 'reference' => 'cu-1-2-3'];
    }

    public function test_stripe_checks_raw_body_timestamp_and_all_v1_signatures(): void
    {
        $v = new PaymentWebhookVerifier;
        $raw = '{"type":"checkout.session.completed"}';
        $sig = hash_hmac('sha256', '1000.'.$raw, 'secret');
        $this->assertTrue($v->stripe($raw, 't=1000,v1=bad,v1='.$sig, 'secret', 1000));
        $this->assertFalse($v->stripe($raw.' ', 't=1000,v1='.$sig, 'secret', 1000));
        $this->assertFalse($v->stripe($raw, 't=1000,v1='.$sig, 'secret', 1301));
        $this->assertFalse($v->stripe($raw, 't=1000,v1='.$sig, 'wrong', 1000));
        $this->assertFalse($v->stripe($raw, 't=1000,v1='.$sig, '', 1000));
    }

    public function test_raisenow_uses_base64_sha512_and_rejects_altered_raw_body(): void
    {
        $v = new PaymentWebhookVerifier;
        $raw = '{"event":{"name":"payments.payment.succeeded","data":{"amount":12345}}}';
        $signature = base64_encode(hash_hmac('sha512', $raw, 'secret', true));
        $this->assertTrue($v->raisenow($raw, $signature, 'secret'));
        $this->assertFalse($v->raisenow($raw.' ', $signature, 'secret'));
        $this->assertFalse($v->raisenow($raw, $signature, 'wrong'));
        $this->assertFalse($v->raisenow($raw, $signature, ''));
    }

    public function test_payrexx_checks_raw_body_hmac_and_rejects_missing_secret(): void
    {
        $v = new PaymentWebhookVerifier;
        $raw = '{"transaction":{"status":"confirmed"}}';
        $signature = hash_hmac('sha256', $raw, 'secret');
        $this->assertTrue($v->payrexx($raw, $signature, 'secret'));
        $this->assertFalse($v->payrexx($raw.' ', $signature, 'secret'));
        $this->assertFalse($v->payrexx($raw, $signature, 'wrong'));
        $this->assertFalse($v->payrexx($raw, $signature, ''));
    }

    public function test_sumup_untrusted_notification_requires_reread_and_does_not_trust_claimed_status(): void
    {
        $c = $this->context() + ['external_id' => 'simulation-sumup'];
        $registry = new PaymentAdapterRegistry;
        $snapshot = $registry->simulateCheckout('sumup', $c)['response'];
        $raw = '{"event_type":"CHECKOUT_STATUS_CHANGED","id":"simulation-sumup","status":"PAID"}';
        $calls = 0;
        $read = function ($id) use (&$calls, &$snapshot) {
            $calls++;
            $this->assertSame('simulation-sumup', $id);

            return $snapshot;
        };
        $v = new PaymentWebhookVerifier;
        $this->assertSame('pending', $v->simulateSumUpNotification($c, $raw, $read)['status']);
        $snapshot['status'] = 'PAID';
        $this->assertSame('paid', $v->simulateSumUpNotification($c, $raw, $read)['status']);
        $this->assertSame(2, $calls);
        $this->assertSame(12345, $c['amount_minor']);
    }

    public function test_sumup_foreign_event_never_calls_transport(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PaymentWebhookVerifier)->simulateSumUpNotification($this->context() + ['external_id' => 'own'],
            '{"event_type":"CHECKOUT_STATUS_CHANGED","id":"foreign"}', function () {
                $this->fail('Foreign checkout read');
            });
    }

    public function test_refund_request_units_and_pending_state(): void
    {
        $r = new PaymentRefundSimulation;
        $c = $this->context();
        $stripe = $r->request('stripe', $c, 345, 12345, 1000, 'pi_simulation');
        $this->assertSame(345, $stripe['request']['body']['amount']);
        $this->assertSame('pending', $stripe['status']);
        $this->assertSame(11345, $stripe['remaining_refundable_minor']);
        $this->assertSame(3.45, $r->request('sumup', $c, 345, 12345, 0, 'tx_simulation')['request']['body']['amount']);
        $this->assertSame(345, $r->request('payrexx', $c, 345, 12345, 0, '1234')['request']['body']['amount']);
        $saferpay = $r->request('saferpay', $c, 345, 12345, 0, 'capture_c')['request']['body'];
        $this->assertSame('345', $saferpay['Refund']['Amount']['Value']);
        $this->assertTrue($saferpay['Refund']['RestrictRefundAmountToCapturedAmount']);
    }

    public function test_refunds_cannot_exceed_remaining_amount_or_use_negative_amounts(): void
    {
        foreach (['stripe', 'sumup', 'payrexx', 'saferpay'] as $provider) {
            foreach ([[346, 1000, 655], [0, 1000, 0], [-1, 1000, 0], [1, 1000, 1001]] as [$amount, $captured, $refunded]) {
                try {
                    (new PaymentRefundSimulation)->request($provider, $this->context(), $amount, $captured, $refunded, 'pi_simulation');
                    $this->fail('Invalid refund accepted');
                } catch (InvalidArgumentException $e) {
                    $this->assertSame('invalid_refund_context', $e->getMessage());
                }
            }
        }
    }

    public function test_saferpay_refund_identity_is_scoped_to_capture_amount_and_prior_balance(): void
    {
        $service = new PaymentRefundSimulation;
        $context = $this->context();
        $first = $service->request('saferpay', $context, 345, 12345, 0, 'capture:one.id')['request']['body'];
        $this->assertSame($first, $service->request('saferpay', $context, 345, 12345, 0, 'capture:one.id')['request']['body']);
        foreach ([[$context, 345, 345, 'capture:one.id'], [$context, 346, 0, 'capture:one.id'],
            [$context, 345, 0, 'capture:two.id'], [array_replace($context, ['connection_id' => 9]), 345, 0, 'capture:one.id']] as [$scope, $amount, $refunded, $capture]) {
            $other = $service->request('saferpay', $scope, $amount, 12345, $refunded, $capture)['request']['body'];
            $this->assertNotSame($first['RequestHeader']['RequestId'], $other['RequestHeader']['RequestId']);
        }
        $profile = (new \App\ClubUnio\Integrations\Payments\SaferpayPaymentSimulation)->syntheticProfile($context + ['mode' => 'simulation']);
        $this->assertSame($profile['customer_id'], $first['RequestHeader']['CustomerId']);
        $this->assertSame('capture:one.id', $first['CaptureReference']['CaptureId']);
        $this->assertSame('345', $first['Refund']['Amount']['Value']);
        $this->assertTrue($first['Refund']['RestrictRefundAmountToCapturedAmount']);
    }
}
