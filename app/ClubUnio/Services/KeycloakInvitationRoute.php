<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;

final class KeycloakInvitationRoute
{
    /** Only operator-provisioned OIDC domains, never the request host or the recipient's other clubs. */
    public function forTenant(?int $id): array
    {
        $domains = (array) config('clubunio-verein-oidc.domains', []);
        if (!$id || !$domains) {
            return [];
        }
        $tenant = Tenant::findOrFail($id);
        foreach ($domains as $origin => $entry) {
            if (($entry['tenant'] ?? null) !== $tenant->slug || empty($entry['secret'])
                || !preg_match('/^[a-zA-Z0-9._-]{1,150}$/D', $entry['client'] ?? '')
                || $entry['client'] === config('clubunio-verein-oidc.client')
                || !preg_match('~^https://([a-z0-9.-]+)$~D', $origin, $match)) {
                continue;
            }
            if (!DB::connection('clubunio')->table('clubora.tenant_domains')
                ->where('tenant_id', $id)->where('host', $match[1])->where('active', true)
                ->where('ownership_verified', true)->where('dns_verified', true)->where('tls_verified', true)->exists()) {
                continue;
            }
            $smtp = app(PlatformTenantSmtp::class);
            if (!$smtp->configured($id)) {
                return [];
            }
            return self::approved($entry['client'], $match[1], $smtp->fromAddress($id));
        }
        return [];
    }

    public static function approved(string $client, string $host, string $sender): array
    {
        if (!filter_var($sender, FILTER_VALIDATE_EMAIL) || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_ends_with('.'.$host, '.'.strtolower(explode('@', $sender, 2)[1]))) {
            return [];
        }
        return ['client_id' => $client, 'clubunio_sender' => $sender, 'redirect_uri' => 'https://'.$host.'/vereinslogin/oidc/callback'];
    }
}
