<?php

namespace App\ClubUnio\Integrations\Payments;

use InvalidArgumentException;

/** No public webhook endpoint: authenticated offline fixtures enter the durable inbox. */
final class PaymentEventIngress
{
    public function __construct(private PaymentIdentityStore $identities, private PaymentEventInbox $inbox,
        private PaymentWebhookVerifier $verifier, private PaymentEventEnvelope $parser) {}

    public function receive(array $scope, int $accountId, #[\SensitiveParameter] string $rawBody, #[\SensitiveParameter] string $signature, #[\SensitiveParameter] string $signingSecret, int $now): array
    {
        if (($scope['mode'] ?? null) !== 'simulation') {
            throw new InvalidArgumentException('simulation_ingress_requires_simulation');
        }
        if ($rawBody === '' || strlen($rawBody) > 65536) {
            throw new InvalidArgumentException('payment_event_body_limit');
        }
        $account = $this->identities->account($scope, $accountId);
        $provider = $account['provider'];
        $verified = match ($provider) {
            'stripe' => $this->verifier->stripe($rawBody, $signature, $signingSecret, $now),
            'payrexx' => $this->verifier->payrexx($rawBody, $signature, $signingSecret),
            default => false,
        };
        // Every delivery is checked, including retries of an already persisted event key.
        if (! $verified) {
            throw new InvalidArgumentException('invalid_payment_event_signature');
        }
        $envelope = $this->parser->parse($provider, $account['external_account_id'], $rawBody);
        $receipt = $this->inbox->enqueue($scope, $accountId, $envelope);

        return ['simulation' => true, 'event_id' => $receipt['id'], 'status' => $receipt['status'] ?? $receipt['state'] ?? 'pending',
            'duplicate' => $receipt['duplicate'] ?? false];
    }
}
