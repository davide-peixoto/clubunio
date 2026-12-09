<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\Http;

class PlatformDomainHosting
{
    public function configured(): bool
    {
        return match (config('clubunio-provisioning.hosting')) {
            'runcloud' => (bool) (config('clubunio-provisioning.runcloud.key') && config('clubunio-provisioning.runcloud.secret')
                && preg_match('/\A[1-9][0-9]*\z/', (string) config('clubunio-provisioning.runcloud.server_id'))
                && preg_match('/\A[1-9][0-9]*\z/', (string) config('clubunio-provisioning.runcloud.webapp_id'))),
            'npm' => $this->npmConfigured(),
            'companion' => (bool) (config('clubunio-provisioning.companion.receipt_dir') && config('clubunio-provisioning.companion.public_key') && config('clubunio-provisioning.companion.binding_target')),
            default => false,
        };
    }

    private function npmConfigured(): bool
    {
        $endpoint = config('clubunio-provisioning.npm.endpoint');
        if (config('clubunio-provisioning.instance') !== 'dev' || ! is_string($endpoint)
            || ! in_array($endpoint, (array) config('clubunio-provisioning.npm.allowed_endpoints'), true)
            || ! config('clubunio-provisioning.npm.token')
            || config('clubunio-provisioning.npm.upstream_host') !== '192.168.3.157'
            || ! in_array(config('clubunio-provisioning.npm.upstream_port'), [8092,8093], true)) return false;
        $parts = parse_url($endpoint);
        if (! $parts || ($parts['path'] ?? '') !== '/api' || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) return false;
        return ($parts['scheme'] ?? '') === 'https' || ($endpoint === 'http://192.168.2.105:81/api' && config('clubunio-provisioning.npm.allow_private_http') === true);
    }

    private function request()
    {
        if (! $this->configured()) throw new \RuntimeException('hosting_unconfigured');
        $request = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(20);
        return config('clubunio-provisioning.hosting') === 'npm'
            ? $request->withToken(config('clubunio-provisioning.npm.token'))
            : $request->withBasicAuth(config('clubunio-provisioning.runcloud.key'), config('clubunio-provisioning.runcloud.secret'));
    }

    private function base(): string
    {
        if (config('clubunio-provisioning.hosting') === 'npm') return config('clubunio-provisioning.npm.endpoint').'/nginx/proxy-hosts';
        return 'https://manage.runcloud.io/api/v2/servers/'.config('clubunio-provisioning.runcloud.server_id').'/webapps/'.config('clubunio-provisioning.runcloud.webapp_id').'/domains';
    }

    public function status(string $host, string $plan): array
    {
        if (config('clubunio-provisioning.hosting') === 'companion') return $this->companion($host, $plan);
        $response = $this->request()->get($this->base(), ['perPage' => 40]);
        $rows = config('clubunio-provisioning.hosting') === 'npm' ? $response->json() : $response->json('data');
        if (! $response->successful() || ! is_array($rows) || (int) $response->json('meta.pagination.total_pages', 1) > 1) throw new \RuntimeException('hosting_provider_failed');
        foreach ($rows as $row) {
            if (config('clubunio-provisioning.hosting') === 'npm') {
                if (! in_array($host, $row['domain_names'] ?? [], true)) continue;
                if (($row['domain_names'] ?? []) !== [$host] || ($row['forward_host'] ?? '') !== config('clubunio-provisioning.npm.upstream_host')
                    || (int) ($row['forward_port'] ?? 0) !== config('clubunio-provisioning.npm.upstream_port')
                    || ($row['forward_scheme'] ?? '') !== 'http' || empty($row['enabled']) || ($row['meta']['nginx_online'] ?? null) !== true
                    || ($row['advanced_config'] ?? '') !== '' || ! empty($row['locations'])) throw new \RuntimeException('binding_conflict');
                return ['binding_id' => (int) $row['id'], 'binding_created' => ($row['meta']['clubunio_plan'] ?? '') === $plan, 'binding_verified' => true]
                    + (!empty($row['certificate_id']) ? ['certificate_id'=>(int)$row['certificate_id']] : []);
            }
            if (($row['name'] ?? '') !== $host) continue;
            // An API alias record alone proves registration, not successful rollout.
            // Explicit provider status or the operator companion must attest deployment.
            if (($row['type'] ?? '') !== 'alias') throw new \RuntimeException('binding_conflict');
            return ['binding_id' => (int) $row['id'], 'binding_verified' => in_array($row['status'] ?? null, ['active','deployed'], true)];
        }
        return ['binding_verified' => false];
    }

    public function bind(string $host, string $plan): array
    {
        if (config('clubunio-provisioning.hosting') === 'companion') throw new \RuntimeException('companion_pending');
        $existing = $this->status($host, $plan);
        if (isset($existing['binding_id'])) return $existing + ['binding_created' => false];
        $payload = config('clubunio-provisioning.hosting') === 'npm' ? [
            'domain_names' => [$host], 'forward_scheme' => 'http', 'forward_host' => config('clubunio-provisioning.npm.upstream_host'),
            'forward_port' => config('clubunio-provisioning.npm.upstream_port'), 'access_list_id' => 0, 'certificate_id' => 0,
            'ssl_forced' => false, 'hsts_enabled' => false, 'hsts_subdomains' => false, 'http2_support' => true,
            'block_exploits' => true, 'caching_enabled' => false, 'allow_websocket_upgrade' => false,
            'advanced_config' => '', 'locations' => [], 'enabled' => true, 'meta' => ['clubunio_plan' => $plan],
        ] : ['name' => $host, 'type' => 'alias', 'www' => false, 'redirection' => 'none'];
        $response = $this->request()->post($this->base(), $payload);
        if (! $response->successful() || ! is_int($response->json('id')) || $response->json('id') < 1) throw new \RuntimeException('provider_uncertain');
        return ['binding_id' => $response->json('id'), 'binding_created' => true, 'binding_verified' => false];
    }

    public function certificate(string $host, string $plan, array $resources): array
    {
        if (config('clubunio-provisioning.hosting') === 'companion') throw new \RuntimeException('companion_pending');
        if (! is_int($resources['binding_id'] ?? null) || $resources['binding_id'] < 1) throw new \RuntimeException('binding_pending');
        $this->status($host, $plan); // Readback must still match this exact application.
        if (config('clubunio-provisioning.hosting') === 'npm') {
            if (! config('clubunio-provisioning.npm.certificate_requests_enabled') || empty($resources['binding_created'])) throw new \RuntimeException('certificate_unconfigured');
            if (isset($resources['certificate_id'])) throw new \RuntimeException('certificate_pending');
            $response = $this->request()->post(config('clubunio-provisioning.npm.endpoint').'/nginx/certificates',
                ['provider' => 'letsencrypt', 'domain_names' => [$host], 'meta' => ['dns_challenge' => false]]);
            if (! $response->successful() || ! is_int($response->json('id'))) throw new \RuntimeException('provider_uncertain');
            $certificate = $response->json('id');
            $updated = $this->request()->put($this->base().'/'.$resources['binding_id'], ['certificate_id' => $certificate, 'ssl_forced' => true]);
            if (! $updated->successful()) throw new \RuntimeException('provider_uncertain');
            return ['certificate_id' => $certificate, 'certificate_requested' => true];
        }
        if (config('clubunio-provisioning.runcloud.advanced_ssl') !== true || empty($resources['binding_created'])) throw new \RuntimeException('certificate_unconfigured');
        if (! in_array(config('clubunio-provisioning.runcloud.certificate_environment'), ['staging','live'], true)) throw new \RuntimeException('certificate_unconfigured');
        $response = $this->request()->post($this->base().'/'.$resources['binding_id'].'/ssl',
            ['provider' => 'letsencrypt', 'enableHttp' => true, 'enableHsts' => false, 'authorizationMethod' => 'http-01',
                'environment' => config('clubunio-provisioning.runcloud.certificate_environment')]);
        if (! $response->successful()) throw new \RuntimeException('provider_uncertain');
        return ['certificate_requested' => true];
    }

    public function rollback(string $host, string $plan, array $resources): void
    {
        if (empty($resources['binding_created'])) return;
        if (config('clubunio-provisioning.hosting') !== 'npm') throw new \RuntimeException('rollback_requires_operator');
        $current = $this->status($host, $plan);
        if (empty($current['binding_verified'])) return;
        if (empty($current['binding_created']) || ($current['binding_id'] ?? null) !== ($resources['binding_id'] ?? null)) throw new \RuntimeException('rollback_conflict');
        $response = $this->request()->delete($this->base().'/'.$current['binding_id']);
        if (! $response->successful()) throw new \RuntimeException('provider_uncertain');
        // Issued certificates are retained for operator review, never deleted blindly.
    }

    private function companion(string $host, string $plan): array
    {
        if (! $this->configured() || ! preg_match('/\A[0-9a-f-]{36}\z/', $plan)) throw new \RuntimeException('hosting_unconfigured');
        $directory = realpath(config('clubunio-provisioning.companion.receipt_dir'));
        $path = $directory ? realpath($directory.DIRECTORY_SEPARATOR.$plan.'.json') : false;
        if (! $path || dirname($path) !== $directory || filesize($path) > 8192) throw new \RuntimeException('companion_pending');
        $envelope = json_decode(file_get_contents($path), true);
        $key = base64_decode(config('clubunio-provisioning.companion.public_key'), true);
        $payload = base64_decode($envelope['payload'] ?? '', true);
        $signature = base64_decode($envelope['signature'] ?? '', true);
        if (! $key || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || ! $payload || ! $signature
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($signature, $payload, $key)) throw new \RuntimeException('companion_invalid');
        $receipt = json_decode($payload, true);
        if (! is_array($receipt) || ($receipt['plan_id'] ?? '') !== $plan || ($receipt['host'] ?? '') !== $host
            || ($receipt['instance'] ?? '') !== config('clubunio-provisioning.instance')
            || ($receipt['binding_target'] ?? '') !== config('clubunio-provisioning.companion.binding_target')
            || ($receipt['state'] ?? '') !== 'pass' || ! is_int($receipt['checked_at'] ?? null) || $receipt['checked_at'] > time() + 10
            || $receipt['checked_at'] < time() - 900 || ! is_int($receipt['expires_at'] ?? null) || $receipt['expires_at'] <= time()
            || $receipt['expires_at'] > $receipt['checked_at'] + 900) throw new \RuntimeException('companion_invalid');
        return ['binding_verified' => true, 'binding_created' => false, 'receipt_checked_at' => gmdate('c', $receipt['checked_at'])];
    }
}
