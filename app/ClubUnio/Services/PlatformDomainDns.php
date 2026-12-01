<?php

namespace App\ClubUnio\Services;

class PlatformDomainDns
{
    public function records(string $host, string $type): array
    {
        $flag = match ($type) { 'TXT' => DNS_TXT, 'CNAME' => DNS_CNAME, 'NS' => DNS_NS, 'A' => DNS_A, 'AAAA' => DNS_AAAA, default => throw new \LogicException('Unsupported DNS type') };
        $records = @dns_get_record($host, $flag);
        return array_values(array_filter(array_map(fn ($row) => match ($type) {
            'TXT' => isset($row['entries']) ? implode('', $row['entries']) : ($row['txt'] ?? null),
            'CNAME', 'NS' => isset($row['target']) ? strtolower(rtrim($row['target'], '.')) : null,
            'A' => $row['ip'] ?? null, 'AAAA' => $row['ipv6'] ?? null,
        }, array_values(array_filter($records ?: [],fn($row)=>($row['type']??'')===$type))), 'is_string'));
    }

    public function publicAddress(string $host): string
    {
        // Reuse the existing all-answer validation, including mapped IPv6/CGNAT.
        return app(PlatformTenantSmtp::class)->publicTarget($host);
    }

    public function nameservers(string $host): array
    {
        $labels = explode('.', $host);
        for ($attempt=0;$attempt<6 && count($labels)>=2;$attempt++) {
            $zone = implode('.', $labels);
            $servers = $this->records($zone, 'NS');
            if ($servers !== []) {
                $provider = collect($servers)->contains(fn ($server) => str_ends_with($server, '.bdm.microsoftonline.com')) ? 'microsoft365'
                    : (collect($servers)->contains(fn ($server) => str_ends_with($server, '.ns.cloudflare.com')) ? 'cloudflare' : 'other');
                return ['nameserver_zone'=>$zone,'nameservers'=>$servers,'dns_provider'=>$provider];
            }
            array_shift($labels);
        }
        return ['nameserver_zone'=>null,'nameservers'=>[],'dns_provider'=>'unknown'];
    }
}
