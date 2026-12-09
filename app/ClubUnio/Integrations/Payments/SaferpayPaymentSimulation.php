<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;

/** Spec 1.55 laboratory. Never authenticates, performs HTTP, polls, or writes a payment. */
final class SaferpayPaymentSimulation
{
    public const SCENARIOS = ['initialized', 'authorized', 'captured', 'already_captured', 'pending', 'cancelled', 'failed'];

    private const RETURN_URL = 'https://clubunio.invalid/simulation/return';

    private const REDIRECT_URL = 'https://clubunio.invalid/simulation/saferpay';

    private const BASE_URL = 'https://test.saferpay.com/api';

    public function run(array $context, string $scenario = 'captured'): array
    {
        $this->validateContext($context);
        if (! in_array($scenario, self::SCENARIOS, true)) {
            throw new InvalidArgumentException('invalid_saferpay_scenario');
        }
        $steps = [$this->initialize($context)];
        if ($scenario !== 'initialized') {
            $status = match ($scenario) {
                'already_captured' => 'CAPTURED', 'pending' => 'PENDING', 'cancelled' => 'CANCELED', 'failed' => 'FAILED', default => 'AUTHORIZED'
            };
            $steps[] = $this->assertPayment($context, $steps[0], 'notification', $status);
            if ($scenario === 'captured') {
                $steps[] = $this->capture($context, $steps[1]);
            }
        }
        $final = $steps[array_key_last($steps)];

        return ['simulation' => true, 'provider' => 'saferpay', 'scenario' => $scenario,
            'status' => 'pending', 'checkout_url' => null, 'payment_status' => $final['payment_status'],
            'provider_status' => $final['provider_status'], 'reference' => $context['reference'],
            'amount_minor' => $context['amount_minor'], 'currency' => 'CHF', 'steps' => $steps];
    }

    public function syntheticProfile(array $context): array
    {
        $this->validateContext($context);
        $seed = $context['tenant_id'].':'.$context['connection_id'];

        return ['tenant_id' => $context['tenant_id'], 'connection_id' => $context['connection_id'],
            'customer_id' => str_pad((string) (hexdec(substr(hash('sha256', 'customer:'.$seed), 0, 6)) % 99999999 + 1), 8, '0', STR_PAD_LEFT),
            'terminal_id' => str_pad((string) (hexdec(substr(hash('sha256', 'terminal:'.$seed), 0, 6)) % 99999999 + 1), 8, '0', STR_PAD_LEFT),
            'authentication' => 'simulation_only'];
    }

    public function initialize(array $context): array
    {
        $this->validateContext($context);
        $request = $this->request($context, 'initialize', [
            'TerminalId' => $this->syntheticProfile($context)['terminal_id'],
            'Payment' => ['Amount' => $this->amount($context), 'OrderId' => SaferpayAdapter::orderId($context)],
            'ReturnUrl' => ['Url' => self::RETURN_URL],
            'Notification' => ['SuccessNotifyUrl' => 'https://clubunio.invalid/simulation/notification/success', 'FailNotifyUrl' => 'https://clubunio.invalid/simulation/notification/fail'],
        ]);
        $response = ['ResponseHeader' => $this->responseHeader($request),
            'Token' => $this->id($context, 'token'), 'Expiration' => '2030-01-01T12:00:00.000Z',
            'RedirectUrl' => self::REDIRECT_URL];

        return $this->step('initialize', $request, $response, 'INITIALIZED', 'pending');
    }

    /** Browser return and unsigned notification are triggers, never evidence of payment. */
    public function assertPayment(array $context, array $initialized, string $signal = 'notification', string $status = 'AUTHORIZED'): array
    {
        $this->validateStep($context, $initialized, 'initialize');
        if (! in_array($signal, ['notification', 'browser_return'], true)) {
            throw new InvalidArgumentException('saferpay_assert_requires_signal');
        }
        if (! in_array($status, ['AUTHORIZED', 'CAPTURED', 'PENDING', 'CANCELED', 'FAILED'], true)) {
            throw new InvalidArgumentException('unknown_saferpay_status');
        }
        $request = $this->request($context, 'assert', ['Token' => $initialized['response']['Token']]);
        if ($status === 'FAILED') {
            $response = ['ResponseHeader' => $this->responseHeader($request), 'Behavior' => 'DO_NOT_RETRY',
                'ErrorName' => 'TRANSACTION_DECLINED', 'ErrorMessage' => 'Synthetic authorization failure'];

            return $this->step('assert', $request, $response, 'FAILED', 'failed', 402);
        }
        $response = ['ResponseHeader' => $this->responseHeader($request),
            'Transaction' => ['Type' => 'PAYMENT', 'Id' => $this->id($context, 'transaction'), 'Status' => $status,
                'Date' => '2030-01-01T12:00:00.000Z', 'Amount' => $this->amount($context), 'OrderId' => SaferpayAdapter::orderId($context)],
            'PaymentMeans' => ['Brand' => ['PaymentMethod' => 'VISA', 'Name' => 'Synthetic Visa'], 'DisplayText' => 'Synthetic instrument']];

        if ($status === 'CAPTURED') {
            $response['Transaction']['CaptureId'] = $this->id($context, 'capture');
        }

        return $this->step('assert', $request, $response, $status, $this->normalizedStatus($status));
    }

    public function capture(array $context, array $asserted): array
    {
        $this->validateStep($context, $asserted, 'assert');
        if (($asserted['response']['Transaction']['Status'] ?? null) !== 'AUTHORIZED') {
            throw new InvalidArgumentException('saferpay_capture_requires_authorization');
        }
        $request = $this->request($context, 'capture', [
            'TransactionReference' => ['TransactionId' => $asserted['response']['Transaction']['Id']],
            'Amount' => $this->amount($context),
        ]);
        $response = ['ResponseHeader' => $this->responseHeader($request), 'CaptureId' => $this->id($context, 'capture'),
            'Status' => 'CAPTURED', 'Date' => '2030-01-01T12:00:00.000Z'];

        return $this->step('capture', $request, $response, 'CAPTURED', 'paid');
    }

    /** A bounded descriptor, no sleeping, retry execution or polling. */
    public function retryDescriptor(array $context, array $step, array $error): ?array
    {
        $operation = $step['operation'] ?? '';
        $this->validateStep($context, $step, $operation);
        $this->validateResponseHeader($step['request'], $error);
        if (! is_string($error['ErrorName'] ?? null) || $error['ErrorName'] === '' || ! is_string($error['ErrorMessage'] ?? null)) {
            throw new InvalidArgumentException('invalid_saferpay_error');
        }
        $behavior = $error['Behavior'] ?? null;
        if (! in_array($behavior, ['DO_NOT_RETRY', 'OTHER_MEANS', 'RETRY', 'RETRY_LATER'], true)) {
            throw new InvalidArgumentException('unknown_saferpay_retry_behavior');
        }
        if (! in_array($behavior, ['RETRY', 'RETRY_LATER'], true)) {
            return null;
        }
        $retry = $step['request']['body']['RequestHeader']['RetryIndicator'];
        if ($retry >= 9) {
            return null;
        }
        $request = $step['request'];
        $request['body']['RequestHeader']['RetryIndicator'] = $retry + 1;

        return ['simulation' => true, 'behavior' => $behavior, 'requires_later_execution' => $behavior === 'RETRY_LATER', 'requires_state_change' => $behavior === 'RETRY_LATER',
            'timeout_seconds' => 100, 'allow_parallel' => false, 'automatic_retry' => false,
            'request' => $request];
    }

    public function validateStep(array $context, array $step, string $operation): void
    {
        $this->validateContext($context);
        if (! in_array($operation, ['initialize', 'assert', 'capture'], true) || ($step['operation'] ?? null) !== $operation
            || ($step['simulation'] ?? false) !== true || ! is_array($step['request'] ?? null) || ! is_array($step['response'] ?? null)) {
            throw new InvalidArgumentException('invalid_saferpay_step');
        }
        $request = $step['request'];
        $body = $request['body'] ?? [];
        $retry = $body['RequestHeader']['RetryIndicator'] ?? null;
        if (! is_int($retry) || $retry < 0 || $retry > 9
            || ($request['base_url'] ?? null) !== self::BASE_URL || ($request['method'] ?? null) !== 'POST'
            || ($request['path'] ?? null) !== $this->path($operation)
            || ($request['headers'] ?? null) !== ['Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json']
            || ($request['authentication'] ?? null) !== 'simulation_only'
            || ($body['RequestHeader'] ?? null) !== $this->header($context, $operation, $retry)) {
            throw new InvalidArgumentException('saferpay_request_scope_mismatch');
        }
        $expectedRequest = match ($operation) {
            'initialize' => $this->initialize($context)['request'],
            'assert' => $this->request($context, 'assert', ['Token' => $this->id($context, 'token')]),
            'capture' => $this->request($context, 'capture', ['TransactionReference' => ['TransactionId' => $this->id($context, 'transaction')], 'Amount' => $this->amount($context)]),
        };
        $expectedRequest['body']['RequestHeader']['RetryIndicator'] = $retry;
        if ($request !== $expectedRequest) {
            throw new InvalidArgumentException('saferpay_request_scope_mismatch');
        }
        $this->validateResponseHeader($request, $step['response']);
        $isError = array_key_exists('ErrorName', $step['response']);
        if ($isError) {
            if ($operation !== 'assert' || ($step['http_status'] ?? null) !== 402
                || isset($step['response']['Transaction']) || ($step['response']['ErrorName'] ?? null) !== 'TRANSACTION_DECLINED'
                || ($step['response']['Behavior'] ?? null) !== 'DO_NOT_RETRY'
                || ! is_string($step['response']['ErrorMessage'] ?? null)
                || ($step['payment_status'] ?? null) !== 'failed' || ($step['provider_status'] ?? null) !== 'FAILED') {
                throw new InvalidArgumentException('invalid_saferpay_error');
            }

            return;
        }
        $expectedProviderStatus = match ($operation) {
            'initialize' => 'INITIALIZED', 'assert' => $step['response']['Transaction']['Status'] ?? null, 'capture' => $step['response']['Status'] ?? null,
        };
        $expectedPaymentStatus = $operation === 'initialize' ? 'pending' : $this->normalizedStatus((string) $expectedProviderStatus);
        if (($step['http_status'] ?? null) !== 200 || ($step['provider_status'] ?? null) !== $expectedProviderStatus
            || ($step['payment_status'] ?? null) !== $expectedPaymentStatus) {
            throw new InvalidArgumentException('saferpay_step_status_mismatch');
        }
        if ($operation === 'initialize') {
            $expiration = $step['response']['Expiration'] ?? null;
            if (! is_string($expiration) || ! ($date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.v\Z', $expiration))
                || $date->format('Y-m-d\TH:i:s.v\Z') !== $expiration || $expiration !== '2030-01-01T12:00:00.000Z') {
                throw new InvalidArgumentException('saferpay_expiration_mismatch');
            }
            if (($body['TerminalId'] ?? null) !== $this->syntheticProfile($context)['terminal_id']
                || ($body['Payment']['Amount'] ?? null) !== $this->amount($context)
                || ($body['Payment']['OrderId'] ?? null) !== SaferpayAdapter::orderId($context)
                || ($body['ReturnUrl'] ?? null) !== ['Url' => self::RETURN_URL]
                || ($step['response']['Token'] ?? null) !== $this->id($context, 'token')
                || ($step['response']['RedirectUrl'] ?? null) !== self::REDIRECT_URL) {
                throw new InvalidArgumentException('saferpay_initialize_mismatch');
            }
        } elseif ($operation === 'assert') {
            $transaction = $step['response']['Transaction'] ?? [];
            if (($body['Token'] ?? null) !== $this->id($context, 'token')) {
                throw new InvalidArgumentException('saferpay_token_mismatch');
            }
            if (($transaction['Id'] ?? null) !== $this->id($context, 'transaction') || ($transaction['Type'] ?? null) !== 'PAYMENT'
                || ($transaction['OrderId'] ?? null) !== SaferpayAdapter::orderId($context) || ($transaction['Amount'] ?? null) !== $this->amount($context)
                || ! in_array($transaction['Status'] ?? null, ['AUTHORIZED', 'CAPTURED', 'PENDING', 'CANCELED'], true)
                || (($transaction['Status'] ?? null) === 'CAPTURED' && ($transaction['CaptureId'] ?? null) !== $this->id($context, 'capture'))) {
                throw new InvalidArgumentException('saferpay_assert_mismatch');
            }
        } elseif (($body['TransactionReference'] ?? null) !== ['TransactionId' => $this->id($context, 'transaction')]
            || ($body['Amount'] ?? null) !== $this->amount($context) || ($step['response']['CaptureId'] ?? null) !== $this->id($context, 'capture')
            || ($step['response']['Status'] ?? null) !== 'CAPTURED') {
            throw new InvalidArgumentException('saferpay_capture_mismatch');
        }
    }

    private function validateResponseHeader(array $request, array $response): void
    {
        if (($response['ResponseHeader'] ?? null) !== $this->responseHeader($request)) {
            throw new InvalidArgumentException('saferpay_response_header_mismatch');
        }
    }

    private function request(array $context, string $operation, array $body): array
    {
        return ['method' => 'POST', 'base_url' => self::BASE_URL, 'path' => $this->path($operation),
            'headers' => ['Content-Type' => 'application/json; charset=utf-8', 'Accept' => 'application/json'],
            'authentication' => 'simulation_only', 'timeout_seconds' => 100, 'allow_parallel' => false, 'body' => ['RequestHeader' => $this->header($context, $operation)] + $body];
    }

    private function step(string $operation, array $request, array $response, string $providerStatus, string $paymentStatus, int $httpStatus = 200): array
    {
        return ['simulation' => true, 'operation' => $operation, 'request' => $request, 'response' => $response,
            'http_status' => $httpStatus, 'provider_status' => $providerStatus, 'payment_status' => $paymentStatus];
    }

    private function header(array $context, string $operation, int $retry = 0): array
    {
        return ['SpecVersion' => '1.55', 'CustomerId' => $this->syntheticProfile($context)['customer_id'],
            'RequestId' => $this->id($context, $operation), 'RetryIndicator' => $retry];
    }

    private function responseHeader(array $request): array
    {
        return ['SpecVersion' => '1.55', 'RequestId' => $request['body']['RequestHeader']['RequestId']];
    }

    private function amount(array $context): array
    {
        return ['Value' => (string) $context['amount_minor'], 'CurrencyCode' => 'CHF'];
    }

    private function path(string $operation): string
    {
        return match ($operation) {
            'initialize' => '/Payment/v1/PaymentPage/Initialize', 'assert' => '/Payment/v1/PaymentPage/Assert', 'capture' => '/Payment/v1/Transaction/Capture', default => throw new InvalidArgumentException('invalid_saferpay_operation')
        };
    }

    private function id(array $context, string $purpose): string
    {
        if ($purpose === 'transaction') {
            return SaferpayAdapter::transactionId($context);
        }

        return substr(hash('sha256', 'saferpay:'.$purpose.':'.implode(':', [$context['tenant_id'], $context['connection_id'], $context['invoice_id'], $context['reference'], $context['amount_minor'], $context['currency']])), 0, 40);
    }

    private function normalizedStatus(string $status): string
    {
        return match ($status) {
            'CAPTURED' => 'paid', 'AUTHORIZED', 'PENDING' => 'pending', 'CANCELED' => 'cancelled', default => 'review'
        };
    }

    private function validateContext(array $context): void
    {
        foreach (['tenant_id', 'connection_id', 'invoice_id', 'amount_minor'] as $key) {
            if (! is_int($context[$key] ?? null) || $context[$key] <= 0 || ($key === 'amount_minor' && $context[$key] > 999999999999)) {
                throw new InvalidArgumentException('invalid_saferpay_context');
            }
        }
        if (($context['mode'] ?? null) !== 'simulation' || ($context['currency'] ?? null) !== 'CHF'
            || ! is_string($context['reference'] ?? null) || ! preg_match('/\A[A-Za-z0-9.:_-]{1,100}\z/D', $context['reference'])
            || array_diff(array_keys($context), ['mode', 'tenant_id', 'connection_id', 'invoice_id', 'amount_minor', 'currency', 'reference'])) {
            throw new InvalidArgumentException('invalid_saferpay_context');
        }
    }
}
