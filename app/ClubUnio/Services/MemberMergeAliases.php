<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Member, Tenant};
use Illuminate\Support\Facades\DB;

/** Authenticated, connection-bound identities retained by an owner-reviewed member merge. */
final class MemberMergeAliases
{
    public const OPERATION = 'member_merge_20261203';

    public static function seal(array $binding): array
    {
        ksort($binding);
        return ['binding' => $binding, 'signature' => hash_hmac('sha256', json_encode($binding, JSON_THROW_ON_ERROR), (string) config('app.key'))];
    }

    public static function verified(array $entry, int $tenantId, string $connectionHash): ?array
    {
        $b = $entry['binding'] ?? null;
        if (! is_array($b) || array_diff(array_keys($b), ['tenant_id', 'source_id', 'target_id', 'connection_hash', 'contact_id', 'contact_number']) || count($b) !== 6
            || ($b['tenant_id'] ?? null) !== $tenantId || ($b['connection_hash'] ?? null) !== $connectionHash
            || ! is_int($b['source_id'] ?? null) || ! is_int($b['target_id'] ?? null)
            || $b['source_id'] <= 0 || $b['target_id'] <= 0 || $b['source_id'] === $b['target_id']
            || ! is_string($b['contact_id'] ?? null) || ! is_string($b['contact_number'] ?? null)
            || ! preg_match('/^[1-9][0-9]{0,19}$/D', $b['contact_id'])
            || ! preg_match('/^[1-9][0-9]{0,19}$/D', $b['contact_number'])
            || ! is_string($entry['signature'] ?? null)) return null;
        return hash_equals(self::seal($b)['signature'], $entry['signature']) ? $b : null;
    }

    public function index(Tenant $tenant, string $hash, array $index): array
    {
        $index['merge_pairs'] = [];
        $db = DB::connection('clubunio');
        if (! $db->getSchemaBuilder()->hasTable('clubora.object_changes')) return $index;
        $rows = $db->table('clubora.object_changes')->where('tenant_id', $tenant->id)->where('object_type', 'members')
            ->where('after_value->operation', self::OPERATION)->get(['object_id', 'after_value']);
        foreach ($rows as $row) {
            $data = json_decode($row->after_value, true);
            foreach (($data['bexio_aliases'] ?? []) as $entry) {
                $b = self::verified($entry, (int) $tenant->id, $hash);
                if (! $b || (int) $row->object_id !== $b['target_id']) continue;
                // Recreated old IDs or removed targets invalidate aliases; never grant an account right.
                if (Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereKey($b['source_id'])->exists()) continue;
                $m = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->find($b['target_id'], ['id','legacy_id','member_number','bexio_contact_id','archived_at']);
                if (! $m) continue;
                $index['contacts'][$b['contact_id']][$m->id] = $m;
                $index['numbers'][$b['contact_number']][$m->id] = $m;
                $index['merge_pairs'][$b['contact_id']][$b['contact_number']][$m->id] = true;
            }
        }
        return $index;
    }
}
