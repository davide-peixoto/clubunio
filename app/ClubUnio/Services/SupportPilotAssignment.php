<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Http\PlatformOidcController;
use Illuminate\Support\Facades\DB;

/** Assignment alone never gives the assignee any role or ticket permission. */
final class SupportPilotAssignment
{
    public static function fingerprint(string $client, int $tenant, int $id, string $username, string $subject): string
    {
        return hash('sha256', implode("\0", [$client, $tenant, $id, mb_strtolower($username), $subject]));
    }

    public function defaultEditor(int $club): ?int
    {
        $cfg = config('clubunio-platform-oidc');
        $client = $cfg['client'] ?? '';
        $target = match ($client) {
            'clubunio-platform-dev' => ['dev', 4, 'sv-sissach', 'https://dev.clubunio.ch'],
            'clubunio-platform-stage' => ['stage', 3, 'sv-sissach-refresh', 'https://stage.clubunio.com'],
            default => null,
        };
        if (!$target) return null;
        [$env, $tenant, $slug, $origin] = $target;
        if ($club !== $tenant || !($cfg['enabled'] ?? false) || !PlatformOidcController::required()
            || ($cfg['origin'] ?? null) !== $origin || ($cfg['issuer'] ?? null) !== 'https://auth.clubunio.com/realms/clubunio'
            || !is_array($cfg['subjects'] ?? null) || !KeycloakWebAssurance::level(true)) return null;

        try {
            $path = storage_path('app/private/owner-support-editor.json');
            if (is_link($path) || !is_file($path) || !is_readable($path) || filesize($path) > 1024) return null;
            $binding = json_decode(file_get_contents($path), true, 4, JSON_THROW_ON_ERROR);
            $id = $binding['account'] ?? null;
            if (!is_int($id) || $id < 1 || ($binding['tenant'] ?? null) !== $tenant
                || ($binding['client'] ?? null) !== $client || !is_string($binding['pin'] ?? null)) return null;
            $subjects = array_keys($cfg['subjects'], $id, true);
            if (count($subjects) !== 1 || !is_string($subjects[0]) || !$subjects[0]) return null;

            $db = DB::connection('clubunio');
            // Use a savepoint so a failed lookup cannot poison the enclosing escalation transaction.
            return $db->transaction(function () use ($db, $tenant, $slug, $env, $client, $subjects, $binding, $id) {
                $valid = $db->table('clubora.tenants as t')->join('clubora.tenant_domains as d', 'd.tenant_id', '=', 't.id')
                    ->where('t.id', $tenant)->where('t.slug', $slug)->where('d.active', true)
                    ->where('d.host', $env.'-clubunio.svsissach.ch')->exists();
                if (!$valid) return null;
                $name = $db->table('clubora.platform_admins as p')->join('clubora.accounts as a', 'a.id', '=', 'p.account_id')
                    ->where('a.id', $id)->where('a.active', true)->where('a.api_only', false)->where('p.active', true)
                    ->sharedLock()->value('a.username');
                if (!is_string($name) || $name === '') return null;
                return hash_equals($binding['pin'], self::fingerprint($client, $tenant, $id, $name, $subjects[0])) ? $id : null;
            });
        } catch (\Throwable) {
            return null;
        }
    }
}
