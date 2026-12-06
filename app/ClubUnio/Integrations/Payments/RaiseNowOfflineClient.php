<?php

namespace App\ClubUnio\Integrations\Payments;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/** Offline runner for documented auth semantics. Only synthetic fixture credentials accepted. */
final class RaiseNowOfflineClient
{
    private const ORIGIN = 'https://api.raisenow.io';

    public function __construct(private RaiseNowFixtureTransport $transport, private Repository $cache) {}

    public function request(array $context, #[\SensitiveParameter] array $credentials, array $request): array
    {
        $this->validate($context, $credentials, $request);
        $method = $request['method'];
        $key = $this->key($context, $credentials);
        $token = $this->token($key, $credentials);
        $response = $this->send($method, $request['path'], $token, $request['body'] ?? []);
        if ($response['status'] === 401) {
            $this->invalidate($key, $token);
            if ($method === 'GET') {
                // Never repeat an ambiguous state-changing operation.
                $token = $this->token($key, $credentials);
                $response = $this->send($method, $request['path'], $token, []);
                if ($response['status'] === 401) {
                    $this->invalidate($key, $token);
                }
            }
        }

        return ['simulation' => true, 'status_code' => $response['status'], 'data' => $this->redact($response['json'])];
    }

    private function validate(array $context, #[\SensitiveParameter] array $credentials, array $request): void
    {
        if (($context['mode'] ?? null) !== 'simulation') {
            throw new \LogicException('offline_mode_required');
        }
        foreach (['tenant_id', 'connection_id', 'credential_version'] as $field) {
            if (! is_int($context[$field] ?? null) || $context[$field] < 1) {
                throw new \InvalidArgumentException('invalid_offline_context');
            }
        }
        if (array_diff(array_keys($credentials), ['client_id', 'client_secret']) || ! is_string($credentials['client_id'] ?? null) || ! preg_match('/\Afixture-client-[a-zA-Z0-9_-]{1,80}\z/D', $credentials['client_id'])
            || ! is_string($credentials['client_secret'] ?? null) || ! preg_match('/\Afixture-secret-[a-zA-Z0-9_-]{1,100}\z/D', $credentials['client_secret'])) {
            throw new \InvalidArgumentException('synthetic_credentials_required');
        }
        $method = $request['method'] ?? null;
        $path = $request['path'] ?? null;
        if (array_diff(array_keys($request), ['method', 'path', 'body']) || ! is_string($path)
            || ! (($method === 'GET' && preg_match('~\A/payments/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\z~D', $path))
                || ($method === 'POST' && $path === '/payments'))
            || ! is_array($request['body'] ?? []) || ($method === 'GET' && ($request['body'] ?? []) !== [])
            || ($method === 'POST' && ($request['body']['test_mode'] ?? null) !== true)) {
            throw new \InvalidArgumentException('unsupported_offline_request');
        }
    }

    private function key(array $context, #[\SensitiveParameter] array $credentials): string
    {
        return 'clubunio:raisenow:fixture-token:'.hash('sha256', json_encode([$context['tenant_id'], $context['connection_id'],
            $context['credential_version'], $credentials['client_id'], $credentials['client_secret']], JSON_THROW_ON_ERROR));
    }

    private function token(string $key, #[\SensitiveParameter] array $credentials): string
    {
        $store = $this->cache->getStore();
        if (! $store instanceof LockProvider) {
            throw new RuntimeException('offline_token_lock_unavailable');
        }
        // One bounded acquisition; no sleeping or uncontrolled retries.
        $lock = $store->lock($key.':lock', 10);
        if (! $lock->get()) {
            throw new RuntimeException('offline_token_refresh_busy');
        }
        try {
            $stored = $this->cache->get($key);
            if (is_string($stored)) {
                try {
                    $value = json_decode(Crypt::decryptString($stored), true, 8, JSON_THROW_ON_ERROR);
                } catch (\Throwable) {
                    throw new RuntimeException('invalid_encrypted_offline_token');
                }
                if (is_int($value['expires_at'] ?? null) && $value['expires_at'] > now()->getTimestamp()
                    && is_string($value['token'] ?? null) && $value['token'] !== '') {
                    return $value['token'];
                }
            }
            $response = $this->transport->send('POST', self::ORIGIN.'/oauth2/token', $this->headers(),
                ['grant_type' => 'client_credentials'] + $credentials);
            $data = $response['json'];
            if ($response['status'] !== 200 || ($data['token_type'] ?? null) !== 'Bearer'
                || ! is_string($data['access_token'] ?? null) || ! preg_match('/\A[A-Za-z0-9._~-]{1,8192}\z/D', $data['access_token'])
                || ! is_int($data['expires_in'] ?? null) || $data['expires_in'] < 2 || $data['expires_in'] > 86400) {
                throw new RuntimeException('invalid_offline_token_response');
            }
            $ttl = max(1, $data['expires_in'] - min(60, max(1, intdiv($data['expires_in'], 10))));
            $encrypted = Crypt::encryptString(json_encode(['token' => $data['access_token'], 'expires_at' => now()->getTimestamp() + $ttl], JSON_THROW_ON_ERROR));
            if (! $this->cache->put($key, $encrypted, $ttl)) {
                throw new RuntimeException('offline_token_cache_failed');
            }

            return $data['access_token'];
        } catch (\Throwable $e) {
            if ($e instanceof RuntimeException && in_array($e->getMessage(), ['invalid_encrypted_offline_token', 'invalid_offline_token_response'], true)) {
                throw $e;
            }
            throw new RuntimeException('offline_token_transport_failed');
        } finally {
            $lock->release();
        }
    }

    private function invalidate(string $key, #[\SensitiveParameter] string $failedToken): void
    {
        $store = $this->cache->getStore();
        if (! $store instanceof LockProvider) {
            throw new RuntimeException('offline_token_lock_unavailable');
        }
        $lock = $store->lock($key.':lock', 10);
        if (! $lock->get()) {
            throw new RuntimeException('offline_token_refresh_busy');
        }
        try {
            $encrypted = $this->cache->get($key);
            if (! is_string($encrypted)) {
                return;
            }
            try {
                $stored = json_decode(Crypt::decryptString($encrypted), true, 8, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                throw new RuntimeException('invalid_encrypted_offline_token');
            }
            // A delayed 401 for an old token must not erase a concurrent refresh.
            if (is_string($stored['token'] ?? null) && hash_equals($stored['token'], $failedToken)) {
                $this->cache->forget($key);
            }
        } finally {
            $lock->release();
        }
    }

    private function send(string $method, string $path, #[\SensitiveParameter] string $token, array $body): array
    {
        try {
            return $this->transport->send($method, self::ORIGIN.$path, $this->headers() + ['Authorization' => 'Bearer '.$token], $body);
        } catch (\Throwable) {
            throw new RuntimeException('offline_payment_transport_failed');
        }
    }

    private function headers(): array
    {
        return ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Accept-Encoding' => 'gzip'];
    }

    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), ['access_token', 'refresh_token', 'client_secret', 'authorization'], true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }

    public function __serialize(): array
    {
        throw new \LogicException('offline_client_not_serializable');
    }

    public function __debugInfo(): array
    {
        return ['mode' => 'offline_fixture'];
    }
}
