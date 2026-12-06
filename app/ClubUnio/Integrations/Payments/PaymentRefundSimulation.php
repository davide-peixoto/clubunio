<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;
use LogicException;

/** Builds documented refund requests without sending them or mutating a payment. */
final class PaymentRefundSimulation
{
    public function request(string $provider, array $context, int $refundMinor, int $capturedMinor, int $refundedMinor, string $externalId): array
    {
        (new PaymentAdapterRegistry)->simulateCheckout($provider, $context);
        if ($provider === 'raisenow') {
            throw new LogicException('raisenow_hub_schema_unverified');
        }
        if ($refundMinor <= 0 || $capturedMinor <= 0 || $refundedMinor < 0
            || $refundedMinor > $capturedMinor || $refundMinor > $capturedMinor - $refundedMinor
            || ! preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/D', $externalId)) {
            throw new InvalidArgumentException('invalid_refund_context');
        }
        if ($provider === 'stripe' && ! str_starts_with($externalId, 'pi_')) {
            throw new InvalidArgumentException('refund_requires_payment_intent');
        }
        if ($provider === 'saferpay' && strlen($externalId) > 64) {
            throw new InvalidArgumentException('saferpay_capture_reference_too_long');
        }
        $major = json_decode(intdiv($refundMinor, 100).'.'.str_pad((string) ($refundMinor % 100), 2, '0', STR_PAD_LEFT), true);
        $request = match ($provider) {
            'stripe' => ['path' => '/v1/refunds', 'body' => ['payment_intent' => $externalId, 'amount' => $refundMinor]],
            'payrexx' => ['path' => '/v1.19/Transaction/'.$externalId.'/refund', 'body' => ['amount' => $refundMinor]],
            'sumup' => ['path' => '/v1.0/merchants/SIMULATION_ONLY/payments/'.$externalId.'/refunds', 'body' => ['amount' => $major]],
            'saferpay' => ['path' => '/Payment/v1/Transaction/Refund', 'body' => [
                'RequestHeader' => ['SpecVersion' => '1.55', 'CustomerId' => '000000', 'RequestId' => substr(hash('sha256', 'refund:'.$context['reference']), 0, 40), 'RetryIndicator' => 0],
                'CaptureReference' => ['CaptureId' => $externalId],
                'Refund' => ['Amount' => ['Value' => (string) $refundMinor, 'CurrencyCode' => $context['currency']], 'RestrictRefundAmountToCapturedAmount' => true],
            ]],
        };

        return ['simulation' => true, 'status' => 'pending', 'amount_minor' => $refundMinor,
            'remaining_refundable_minor' => $capturedMinor - $refundedMinor,
            'request' => ['method' => 'POST'] + $request];
    }
}
