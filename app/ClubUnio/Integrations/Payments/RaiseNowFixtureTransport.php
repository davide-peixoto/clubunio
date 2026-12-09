<?php

namespace App\ClubUnio\Integrations\Payments;

/** Deliberately has no network implementation, callback, redirects or HTTP client. */
final class RaiseNowFixtureTransport
{
    private array $requests = [];

    public function __construct(#[\SensitiveParameter] private array $responses) {}

    public function send(string $method, string $url, #[\SensitiveParameter] array $headers, #[\SensitiveParameter] array $body): array
    {
        if (! str_starts_with($url, 'https://api.raisenow.io/') || ($headers['Accept-Encoding'] ?? null) !== 'gzip') {
            throw new \LogicException('invalid_offline_transport_request');
        }
        $this->requests[] = ['method' => $method, 'path' => substr($url, strlen('https://api.raisenow.io')),
            'gzip' => true, 'bearer' => isset($headers['Authorization']),
            'authorization_hash' => isset($headers['Authorization']) ? hash('sha256', $headers['Authorization']) : null];
        if ($this->responses === []) {
            throw new \RuntimeException('offline_fixture_exhausted');
        }
        $index = null;
        foreach ($this->responses as $candidateIndex => $candidate) {
            if ((! isset($candidate['request_method']) || $candidate['request_method'] === $method)
                && (! isset($candidate['request_path']) || $candidate['request_path'] === substr($url, strlen('https://api.raisenow.io')))) {
                $index = $candidateIndex;
                break;
            }
        }
        if ($index === null) {
            throw new \RuntimeException('offline_fixture_request_mismatch');
        }
        $response = $this->responses[$index];
        unset($this->responses[$index]);
        if (! is_array($response) || ! is_int($response['status'] ?? null) || ! is_array($response['json'] ?? null)) {
            throw new \RuntimeException('invalid_offline_response');
        }

        return $response;
    }

    public function requests(): array
    {
        return $this->requests;
    }

    public function __serialize(): array
    {
        throw new \LogicException('offline_transport_not_serializable');
    }

    public function __debugInfo(): array
    {
        return ['requests' => count($this->requests), 'remaining_fixtures' => count($this->responses)];
    }
}
