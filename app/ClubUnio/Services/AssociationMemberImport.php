<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\{Crypt, DB, Validator};

/** Private locally prepared plan; all-or-nothing fill-only write, no provider outbox/events. */
class AssociationMemberImport
{
    public static function validAhv(string $value): bool
    {
        if (! preg_match('/^756[0-9]{10}$/D', $value)) return false;
        $sum = 0;
        for ($i = 0; $i < 12; $i++) $sum += (int) $value[$i] * ($i % 2 === 0 ? 1 : 3);
        return ($sum + (int) $value[12]) % 10 === 0;
    }

    public function apply(Account $actor, Tenant $tenant, array $plan): array
    {
        abort_unless(PHP_SAPI === 'cli' && ! app(OwnerSupport::class)->active(), 403);
        $db = DB::connection('clubunio');
        abort_unless($db->getDriverName() === 'pgsql' && $db->getDatabaseName() === 'clubunio_prod'
            && ($plan['target'] ?? '') === 'prod' && (int) ($plan['tenant_id'] ?? 0) === (int) $tenant->id, 409);
        abort_unless(count($plan['source_sha256'] ?? []) === 2 && count($plan['plan'] ?? []) <= 2000, 422);
        foreach ($plan['source_sha256'] as $hash) abort_unless(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash), 422);
        return app(BackofficeReadContext::class)->withoutSnapshot(fn () => $db->transaction(function () use ($db, $actor, $tenant, $plan) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $authorize = function () use ($actor, $tenant) {
                $fresh = $actor->fresh();
                abort_unless($fresh && $fresh->active && ! $fresh->api_only && $fresh->hasUnrestrictedBackofficeAccess($tenant)
                    && app(ModulePermissionService::class)->allows($fresh, $tenant, 'members', 'view')
                    && app(ModulePermissionService::class)->allows($fresh, $tenant, 'members', 'update'), 403);
            };
            $authorize();$seen = [];$counts = [];$ahvOwners = [];
            foreach ($db->table('clubora.members')->where('tenant_id', $tenant->id)->whereNotNull('ahv_encrypted')->get(['id', 'ahv_encrypted']) as $existing) {
                if (trim((string) $existing->ahv_encrypted) === '') continue;
                try { $plain = preg_replace('/\D/', '', Crypt::decryptString($existing->ahv_encrypted)); }
                catch (\Throwable $e) { throw new \RuntimeException('Existing encrypted identifier cannot be checked'); }
                $ahvOwners[hash('sha256', $plain)][] = (int) $existing->id;
            }
            foreach ($plan['plan'] as $item) {
                $id = (int) ($item['member_id'] ?? 0);abort_if(isset($seen[$id]), 422);$seen[$id] = true;
                abort_unless(in_array($item['method'] ?? '', ['name_and_birth_date', 'name_and_independent_contact_or_pass'], true), 422);
                $row = $db->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $id)->lockForUpdate()->first();
                abort_unless($row, 409);
                $version = hash_hmac('sha256', json_encode((array) $row, JSON_THROW_ON_ERROR), (string) config('app.key'));
                abort_unless(is_string($item['row_version'] ?? null) && hash_equals($version, $item['row_version']), 409);
                $fill = $item['fill'] ?? [];
                $rules = [
                    'sfv_person_id' => 'sometimes|required|string|regex:/^[0-9]{1,30}$/D',
                    'js_number' => 'sometimes|required|string|regex:/^[0-9]{1,30}$/D',
                    'pass_number' => 'sometimes|required|string|regex:/^[0-9]{1,30}$/D',
                    'ahv' => 'sometimes|required|string|regex:/^756[0-9]{10}$/D',
                    'birth_date' => 'sometimes|required|date_format:Y-m-d|before_or_equal:today',
                    'email' => 'sometimes|required|email:rfc|max:254',
                    'mobile' => 'sometimes|required|string|max:50',
                    'phone_private' => 'sometimes|required|string|max:50',
                    'phone_business' => 'sometimes|required|string|max:50',
                    'street' => 'sometimes|required|string|max:255',
                    'postal_code' => 'sometimes|required|string|max:20',
                    'city' => 'sometimes|required|string|max:255',
                    'country_id' => 'sometimes|required|integer',
                    'nationality_id' => 'sometimes|required|integer',
                ];
                abort_unless($fill && ! array_diff(array_keys($fill), array_keys($rules)), 422);
                $fill = Validator::make($fill, $rules)->validate();$write = [];
                foreach ($fill as $field => $value) {
                    $column = $field === 'ahv' ? 'ahv_encrypted' : $field;
                    abort_unless(trim((string) ($row->$column ?? '')) === '', 409);
                    if ($field === 'street') abort_if(trim((string) $row->house_number) !== '', 409);
                    if ($field === 'ahv') {
                        abort_unless(self::validAhv($value), 422);
                        $hash = hash('sha256', $value);abort_if(isset($ahvOwners[$hash]), 409);$ahvOwners[$hash] = [$id];
                        $write[$column] = Crypt::encryptString($value);
                    } else {
                        if (in_array($field, ['country_id', 'nationality_id'], true)) {
                            abort_unless($db->table('clubora.countries')->where('tenant_id', $tenant->id)->where('id', $value)->exists(), 422);
                        }
                        if (in_array($field, ['sfv_person_id', 'js_number', 'pass_number'], true)) {
                            abort_if($db->table('clubora.members')->where('tenant_id', $tenant->id)->where($field, $value)->where('id', '<>', $id)->exists(), 409);
                        }
                        $write[$column] = $value;
                    }
                    $counts[$field] = ($counts[$field] ?? 0) + 1;
                }
                $db->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $id)->update($write + ['updated_at' => now()]);
                $actual = (array) $db->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $id)->first();
                $old = (array) $row;
                foreach (array_merge(array_keys($write), ['updated_at']) as $field) unset($old[$field], $actual[$field]);
                abort_unless($old === $actual, 409);
                $db->table('clubora.object_changes')->insert([
                    'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'members', 'object_id' => $id,
                    'before_value' => json_encode(['empty_fields' => array_keys($fill)], JSON_THROW_ON_ERROR),
                    'after_value' => json_encode(['operation' => 'association_fill_20261202', 'filled_fields' => array_keys($fill),
                        'source_sha256' => $plan['source_sha256'], 'matching' => $item['method']], JSON_THROW_ON_ERROR),
                ]);
            }
            $authorize();return ['changed_members' => count($seen), 'filled_fields' => $counts, 'overwrites' => 0, 'outbound_work' => 0];
        }));
    }
}
