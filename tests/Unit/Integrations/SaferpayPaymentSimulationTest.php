<?php

namespace Tests\Unit\Integrations;

use App\ClubUnio\Integrations\Payments\SaferpayAdapter;
use App\ClubUnio\Integrations\Payments\SaferpayPaymentSimulation;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SaferpayPaymentSimulationTest extends TestCase
{
    private function context(): array
    {
        return ['mode' => 'simulation', 'tenant_id' => 7, 'connection_id' => 9, 'invoice_id' => 42,
            'amount_minor' => 12345, 'currency' => 'CHF', 'reference' => 'cu-'.str_repeat('a', 64)];
    }

    public function test_documented_initialize_assert_capture_chain_and_scoped_ids(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        $result = $service->run($context, 'captured');
        $this->assertTrue($result['simulation']);
        $this->assertSame('pending', $result['status']);
        $this->assertNull($result['checkout_url']);
        $this->assertSame('paid', $result['payment_status']);
        $this->assertSame(['initialize', 'assert', 'capture'], array_column($result['steps'], 'operation'));
        [$init, $assert, $capture] = $result['steps'];
        foreach ($result['steps'] as $step) {
            $service->validateStep($context, $step, $step['operation']);
            $this->assertSame('https://test.saferpay.com/api', $step['request']['base_url']);
            $this->assertSame('application/json', $step['request']['headers']['Accept']);
            $this->assertSame($step['request']['body']['RequestHeader']['RequestId'], $step['response']['ResponseHeader']['RequestId']);
            $this->assertLessThanOrEqual(50, strlen($step['request']['body']['RequestHeader']['RequestId']));
            $this->assertArrayNotHasKey('Authorization', $step['request']['headers']);
        }
        $this->assertSame(['Url' => 'https://clubunio.invalid/simulation/return'], $init['request']['body']['ReturnUrl']);
        $this->assertSame(['Value' => '12345', 'CurrencyCode' => 'CHF'], $init['request']['body']['Payment']['Amount']);
        $this->assertLessThanOrEqual(50, strlen($init['request']['body']['Payment']['OrderId']));
        $this->assertSame(SaferpayAdapter::orderId($context), $init['request']['body']['Payment']['OrderId']);
        $this->assertSame($init['response']['Token'], $assert['request']['body']['Token']);
        $this->assertSame('pending', $assert['payment_status']);
        $this->assertSame($assert['response']['Transaction']['Id'], $capture['request']['body']['TransactionReference']['TransactionId']);
        $this->assertSame('CAPTURED', $capture['response']['Status']);
        $this->assertArrayNotHasKey('Transaction', $capture['response']);
    }

    public function test_all_scenarios_have_truthful_intermediate_states_and_never_payable_urls(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        foreach (['initialized' => 'pending', 'authorized' => 'pending', 'captured' => 'paid', 'already_captured' => 'paid', 'pending' => 'pending', 'cancelled' => 'cancelled', 'failed' => 'failed'] as $scenario => $expected) {
            $result = $service->run($context, $scenario);
            $this->assertSame($expected, $result['payment_status']);
            $this->assertNull($result['checkout_url']);
            $this->assertSame('pending', $result['status']);
            if ($scenario === 'already_captured') {
                $this->assertNotEmpty($result['steps'][1]['response']['Transaction']['CaptureId']);
            }
            if ($scenario !== 'captured') {
                $this->assertNotContains('capture', array_column($result['steps'], 'operation'));
            }
        }
    }

    public function test_foreign_context_reused_reference_and_forged_tokens_are_rejected(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        $init = $service->initialize($context);
        foreach (['tenant_id', 'connection_id', 'invoice_id', 'amount_minor'] as $key) {
            $foreign = $context;
            $foreign[$key]++;
            try {
                $service->assertPayment($foreign, $init);
                $this->fail('Foreign initialize accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $init['response']['Token'] = 'foreign';
        $this->expectException(InvalidArgumentException::class);
        $service->assertPayment($context, $init);
    }

    public function test_tampered_request_headers_terminal_redirect_and_response_id_are_rejected(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        $original = $service->initialize($context);
        foreach (['customer', 'terminal', 'response_id', 'redirect', 'expiration'] as $field) {
            $step = $original;
            match ($field) {
                'customer' => $step['request']['body']['RequestHeader']['CustomerId'] = '99999999',
                'terminal' => $step['request']['body']['TerminalId'] = '99999999',
                'response_id' => $step['response']['ResponseHeader']['RequestId'] = 'foreign',
                'redirect' => $step['response']['RedirectUrl'] = 'https://attacker.example/pay',
                'expiration' => $step['response']['Expiration'] = 'not-a-date',
            };
            try {
                $service->assertPayment($context, $step);
                $this->fail('Tampered initialize accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_capture_rejects_pending_captured_cancelled_refund_and_changed_amount(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        $init = $service->initialize($context);
        foreach (['PENDING', 'CAPTURED', 'CANCELED'] as $status) {
            $assert = $service->assertPayment($context, $init, 'notification', $status);
            try {
                $service->capture($context, $assert);
                $this->fail('Capture without authorization');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('saferpay_capture_requires_authorization', $e->getMessage());
            }
        }
        foreach (['Type' => 'REFUND', 'Amount' => ['Value' => '1', 'CurrencyCode' => 'CHF'], 'OrderId' => 'foreign', 'Id' => 'foreign'] as $key => $value) {
            $assert = $service->assertPayment($context, $init);
            $assert['response']['Transaction'][$key] = $value;
            try {
                $service->capture($context, $assert);
                $this->fail('Forged authorization');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('saferpay_assert_mismatch', $e->getMessage());
            }
        }
    }

    public function test_error_plus_forged_authorization_http_failure_and_extra_request_fields_cannot_capture(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        $init = $service->initialize($context);
        $authorized = $service->assertPayment($context, $init);
        $error = $service->assertPayment($context, $init, 'notification', 'FAILED');
        $error['response']['Transaction'] = $authorized['response']['Transaction'];
        foreach ([$error, array_replace($authorized, ['http_status' => 401]), array_replace($authorized, ['http_status' => 500])] as $forged) {
            try {
                $service->capture($context, $forged);
                $this->fail('Error accepted as authorization');
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $authorized['request']['body']['credentials'] = 'forbidden';
        $this->expectException(InvalidArgumentException::class);
        $service->capture($context, $authorized);
    }

    public function test_notification_does_not_supply_status_and_polling_is_forbidden(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('saferpay_assert_requires_signal');
        $service->assertPayment($context, $service->initialize($context), 'poll');
    }

    public function test_retry_descriptor_preserves_id_increments_indicator_and_stops_at_nine(): void
    {
        $service = new SaferpayPaymentSimulation;
        $context = $this->context();
        $step = $service->initialize($context);
        foreach (['DO_NOT_RETRY', 'OTHER_MEANS'] as $behavior) {
            $this->assertNull($service->retryDescriptor($context, $step, ['ResponseHeader' => $step['response']['ResponseHeader'], 'Behavior' => $behavior, 'ErrorName' => 'SYNTHETIC_ERROR', 'ErrorMessage' => 'Synthetic']));
        }
        for ($retry = 1; $retry <= 9; $retry++) {
            $descriptor = $service->retryDescriptor($context, $step, ['ResponseHeader' => $step['response']['ResponseHeader'], 'Behavior' => 'RETRY_LATER', 'ErrorName' => 'SYNTHETIC_ERROR', 'ErrorMessage' => 'Synthetic']);
            $this->assertTrue($descriptor['requires_later_execution']);
            $this->assertSame(100, $descriptor['timeout_seconds']);
            $this->assertFalse($descriptor['allow_parallel']);
            $this->assertFalse($descriptor['automatic_retry']);
            $this->assertSame($step['request']['body']['RequestHeader']['RequestId'], $descriptor['request']['body']['RequestHeader']['RequestId']);
            $this->assertSame($retry, $descriptor['request']['body']['RequestHeader']['RetryIndicator']);
            $step['request'] = $descriptor['request'];
        }
        $this->assertNull($service->retryDescriptor($context, $step, ['ResponseHeader' => $step['response']['ResponseHeader'], 'Behavior' => 'RETRY', 'ErrorName' => 'SYNTHETIC_ERROR', 'ErrorMessage' => 'Synthetic']));
    }

    public function test_live_sensitive_input_unknown_scenario_and_unknown_status_are_rejected(): void
    {
        $service = new SaferpayPaymentSimulation;
        foreach (['mode' => 'live', 'amount_minor' => 0, 'currency' => 'EUR', 'reference' => 'unsafe?redirect=1', 'credentials' => 'secret'] as $key => $value) {
            $context = $this->context();
            $context[$key] = $value;
            try {
                $service->run($context);
                $this->fail('Invalid context accepted');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('invalid_saferpay_context', $e->getMessage());
            }
        }
        try {
            $service->run($this->context(), 'future');
            $this->fail('Unknown scenario');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('invalid_saferpay_scenario', $e->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        $service->assertPayment($this->context(), $service->initialize($this->context()), 'browser_return', 'FUTURE');
    }
}
