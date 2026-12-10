<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Member, Tenant};
use Illuminate\Support\Facades\DB;

/** Explicit, owner-reviewed provider identities; never changes member numbers or account rights. */
final class BexioContactBindings
{
    public const OPERATION = 'bexio_contact_identity_binding';

    public static function memberHash(Member $member): string
    {
        $values = [];
        foreach (['id', 'tenant_id', 'legacy_id', 'member_number', 'bexio_contact_id', 'first_name', 'last_name',
            'company', 'email', 'mobile', 'street', 'house_number', 'postal_code', 'city', 'archived_at'] as $field) {
            $values[$field] = (string) ($member->getRawOriginal($field) ?? $member->getAttribute($field) ?? '');
        }

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public static function contactHash(array $contact): string
    {
        $values = [];
        foreach (['id', 'nr', 'contact_type_id', 'name_1', 'name_2', 'address', 'postcode', 'city',
            'mail', 'mail_second', 'phone_fixed', 'phone_mobile'] as $field) {
            $values[$field] = (string) ($contact[$field] ?? '');
        }

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public static function seal(array $binding): array
    {
        ksort($binding);

        return ['binding' => $binding, 'signature' => hash_hmac('sha256', json_encode($binding, JSON_THROW_ON_ERROR), (string) config('app.key'))];
    }

    public static function verified(array $entry, int $tenantId, string $hash): ?array
    {
        $b = $entry['binding'] ?? null;
        $keys = ['version', 'active', 'tenant_id', 'target_id', 'connection_hash', 'contact_id', 'contact_number', 'member_sha256', 'contact_sha256'];
        if (! is_array($b) || count($b) !== count($keys) || array_diff(array_keys($b), $keys)
            || ($b['version'] ?? null) !== 1 || ($b['tenant_id'] ?? null) !== $tenantId || ($b['connection_hash'] ?? null) !== $hash
            || ! is_bool($b['active'] ?? null) || ! is_int($b['target_id'] ?? null) || $b['target_id'] <= 0 || ! is_string($entry['signature'] ?? null)) return null;
        foreach (['member_sha256', 'contact_sha256', 'connection_hash'] as $key) {
            if (! is_string($b[$key] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $b[$key])) return null;
        }
        foreach (['contact_id', 'contact_number'] as $key) {
            if (! is_string($b[$key] ?? null) || ! preg_match('/^[1-9][0-9]{0,19}$/D', $b[$key])) return null;
        }

        return hash_equals(self::seal($b)['signature'], $entry['signature']) ? $b : null;
    }

    /** Kept pure so signature, tenant, source and identity drift can be tested without a provider. */
    public function records(int $tenantId, string $hash, iterable $rows, array $members, array $index): array
    {
        $index['confirmed_contact_pairs'] = [];
        foreach ($rows as $row) {
            $data = json_decode($row->after_value, true);
            if (($data['operation'] ?? null) !== self::OPERATION) continue;
            $entry = $data['contact_binding'] ?? null;
            $b = is_array($entry) ? self::verified($entry, $tenantId, $hash) : null;
            $member = $b ? ($members[$b['target_id']] ?? null) : null;
            if (! $member || (int) $row->object_id !== $b['target_id'] || (int) $member->tenant_id !== $tenantId
                || ! hash_equals($b['member_sha256'], self::memberHash($member))) continue;
            if (! $b['active']) {
                unset($index['confirmed_contact_pairs'][$b['contact_id']][$b['contact_number']][$member->id]);
                continue;
            }
            $index['confirmed_contact_pairs'][$b['contact_id']][$b['contact_number']][$member->id] = [
                'member' => $member, 'contact_sha256' => $b['contact_sha256'],
            ];
        }

        return $index;
    }

    public function index(Tenant $tenant, string $hash, array $index): array
    {
        $db = DB::connection('clubunio');
        if (! $db->getSchemaBuilder()->hasTable('clubora.object_changes')) return $index;
        $rows = $db->table('clubora.object_changes')->where('tenant_id', $tenant->id)->where('object_type', 'members')
            ->where('after_value->operation', self::OPERATION)->orderBy('id')->get(['object_id', 'after_value']);
        if ($rows->isEmpty()) return $index;
        $members = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->get()->keyBy('id')->all();

        return $this->records((int) $tenant->id, $hash, $rows, $members, $index);
    }

    public function resolve(array $index, array $contact): ?array
    {
        $number = ltrim((string) ($contact['nr'] ?? ''), '0');
        $id = (string) ($contact['id'] ?? '');
        $pairs = $index['confirmed_contact_pairs'][$id][$number] ?? [];
        if ($pairs === []) return null;
        if (count($pairs) !== 1) return [null, 'member_ambiguous'];
        $pair = reset($pairs);
        $member = $pair['member'];
        if (! hash_equals($pair['contact_sha256'], self::contactHash($contact))) return [null, 'contact_identity_conflict'];
        foreach (($index['contacts'][$id] ?? []) + ($index['numbers'][$number] ?? []) as $candidate) {
            if ((int) $candidate->id !== (int) $member->id) return [null, 'member_ambiguous'];
        }

        return [$member, null];
    }
}
