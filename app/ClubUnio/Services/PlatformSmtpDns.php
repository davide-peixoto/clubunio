<?php

namespace App\ClubUnio\Services;

class PlatformSmtpDns
{
    public function addresses(string $host): array
    {
        $records=@dns_get_record($host,DNS_A|DNS_AAAA);
        return array_values(array_unique(array_filter(array_map(fn($row)=>$row['ip'] ?? $row['ipv6'] ?? null,$records ?: []))));
    }
}
