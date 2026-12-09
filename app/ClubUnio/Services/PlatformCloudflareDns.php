<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\Http;

class PlatformCloudflareDns
{
    public function zone(string $host, int $tenant): ?string
    {
        foreach ((array) config('clubunio-provisioning.cloudflare.zones', []) as $zone) {
            $suffix = $zone['suffix'] ?? '';
            if (is_string($suffix) && $suffix !== '' && ($host === $suffix || str_ends_with($host, '.'.$suffix))
                && in_array($tenant, $zone['tenant_ids'] ?? [], true) && preg_match('/\A[a-f0-9]{32}\z/', $zone['zone_id'] ?? '')
                && is_string(config('clubunio-provisioning.cloudflare.token')) && config('clubunio-provisioning.cloudflare.token') !== '') return $zone['zone_id'];
        }
        return null;
    }

    private function request()
    {
        return Http::withToken(config('clubunio-provisioning.cloudflare.token'))->acceptJson()->asJson()
            ->withoutRedirecting()->connectTimeout(5)->timeout(15);
    }

    public function records(string $zone, string $host): array
    {
        $response = $this->request()->get('https://api.cloudflare.com/client/v4/zones/'.$zone.'/dns_records', ['name' => $host, 'per_page' => 100]);
        if (! $response->successful() || $response->json('success') !== true || ! is_array($response->json('result'))
            || (int) $response->json('result_info.total_pages', 1) > 1) throw new \RuntimeException('dns_provider_failed');
        return $response->json('result');
    }

    public function ensure(string $zone, string $host, string $target, string $plan): array
    {
        $records = $this->records($zone, $host);
        $comment = 'clubunio-plan:'.$plan;
        foreach ($records as $record) {
            if (($record['type'] ?? '') === 'CNAME' && ($record['name'] ?? '') === $host && rtrim(strtolower($record['content'] ?? ''), '.') === $target
                && ($record['proxied'] ?? true) === false) {
                if (!preg_match('/\A[a-f0-9]{32}\z/', $record['id'] ?? '')) throw new \RuntimeException('dns_provider_failed');
                return ['dns_record_id' => $record['id'], 'dns_created' => ($record['comment'] ?? '') === $comment];
            }
        }
        if ($records !== []) throw new \RuntimeException('dns_conflict');
        $response = $this->request()->post('https://api.cloudflare.com/client/v4/zones/'.$zone.'/dns_records',
            ['type' => 'CNAME', 'name' => $host, 'content' => $target, 'ttl' => 300, 'proxied' => false, 'comment' => $comment]);
        if (! $response->successful() || $response->json('success') !== true || ! preg_match('/\A[a-f0-9]{32}\z/', $response->json('result.id', ''))) throw new \RuntimeException('provider_uncertain');
        return ['dns_record_id' => $response->json('result.id'), 'dns_created' => true];
    }

    public function rollback(string $zone, string $host, string $target, string $plan, array $resource): void
    {
        if (empty($resource['dns_created'])) return;
        $id = $resource['dns_record_id'] ?? '';
        if (! preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new \RuntimeException('rollback_conflict');
        $record = collect($this->records($zone, $host))->firstWhere('id', $id);
        if (! $record) return;
        if (($record['comment'] ?? '') !== 'clubunio-plan:'.$plan || ($record['name'] ?? '') !== $host
            || ($record['type'] ?? '') !== 'CNAME' || rtrim(strtolower($record['content'] ?? ''), '.') !== $target) throw new \RuntimeException('rollback_conflict');
        $response = $this->request()->delete('https://api.cloudflare.com/client/v4/zones/'.$zone.'/dns_records/'.$id);
        if (! $response->successful() || $response->json('success') !== true) throw new \RuntimeException('provider_uncertain');
    }
}
