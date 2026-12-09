<?php

namespace App\ClubUnio\Integrations\Payments\Sandbox;

use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Integrations\Payments\PaymentEventInbox;
use App\ClubUnio\Integrations\Payments\PaymentWebhookVerifier;
use InvalidArgumentException;
use LogicException;

final class SandboxPaymentEventIngress
{
    public function __construct(private PaymentIdentityStore $identities, private PaymentEventInbox $inbox,
        private PaymentWebhookVerifier $verifier, private SandboxPaymentEventEnvelope $parser) {}

    public function stripe(array $scope, int $accountId, #[\SensitiveParameter] string $rawBody, #[\SensitiveParameter] string $signature, int $now): array
    {
        $this->sandbox($scope);

        return $this->identities->scoped($scope, function ($connection) use ($scope, $accountId, $rawBody, $signature, $now) {
            $account = $this->identities->account($scope, $accountId);
            $secret = $connection->credentials['webhook_secret'] ?? null;
            if ($account['provider'] !== 'stripe' || ! is_string($secret) || $secret === ''
                || ! $this->verifier->stripe($rawBody, $signature, $secret, $now)) {
                throw new InvalidArgumentException('invalid_payment_event_signature');
            }

            return $this->receipt($this->inbox->enqueue($scope, $accountId, $this->parser->stripe($account['external_account_id'], $rawBody)));
        });
    }

    /** The expected nonce must come from the parent's persisted checkout ledger, never request input. */
    public function callback(array $scope, int $accountId, int $transactionId, #[\SensitiveParameter] string $providedNonce,
        #[\SensitiveParameter] string $expectedNonce, #[\SensitiveParameter] string $rawBody = '', string $source = 'notification'): array
    {
        $this->sandbox($scope);
        if (strlen($expectedNonce) < 32 || strlen($expectedNonce) > 256 || ! hash_equals($expectedNonce, $providedNonce)) {
            throw new InvalidArgumentException('invalid_sandbox_callback_nonce');
        }
        if (strlen($rawBody) > 65536) throw new InvalidArgumentException('payment_event_body_limit');

        return $this->identities->withAccount($scope, $accountId, function ($account) use ($scope, $accountId, $transactionId, $rawBody, $source) {
            $transaction = $this->identities->transaction($scope, $transactionId);
            if ($transaction['account_id'] !== $accountId) throw new LogicException('payment_callback_account_mismatch');
            if ($account->provider === 'sumup' && $source === 'notification') {
                $body = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
                if (! is_array($body) || ($body['event_type'] ?? null) !== 'CHECKOUT_STATUS_CHANGED' || ! is_string($body['id'] ?? null)
                    || ! preg_match('/\A[A-Za-z0-9_-]{1,160}\z/D', $body['id'])
                    || ($transaction['external_checkout_id'] !== null && $transaction['external_checkout_id'] !== $body['id'])) {
                    throw new InvalidArgumentException('invalid_sumup_callback');
                }
            }

            return $this->receipt($this->inbox->enqueue($scope, $accountId, $this->parser->callback($account->provider, $accountId, $transactionId, $source)));
        });
    }

    private function sandbox(array $scope): void
    {
        if (($scope['mode'] ?? null) !== 'sandbox') throw new InvalidArgumentException('sandbox_ingress_requires_sandbox');
    }

    private function receipt(array $receipt): array
    {
        return ['mode' => 'sandbox', 'event_id' => $receipt['id'], 'status' => $receipt['status'], 'duplicate' => $receipt['duplicate']];
    }
}
