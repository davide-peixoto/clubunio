<?php
// CLI-only sealed data migration. Input/evidence is supplied in memory by the root wrapper.
if (PHP_SAPI !== 'cli' || ! isset($associationPlan, $associationTarget)) exit(2);
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AssociationMemberImport, BackofficeReadContext, ModulePermissionService, OwnerSupport};
use Illuminate\Support\Facades\{Crypt, DB, Validator};

try {
    if ($associationTarget !== 'clubunio_prod' && ! preg_match('/^clubunio_svs_rehearsal_[a-f0-9]{8}$/D', $associationTarget)) throw new LogicException('Invalid target');
    $root = '/home/runcloud/webapps/ClubUnioProd';
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    DB::purge('clubunio');
    if ($associationTarget !== 'clubunio_prod') {
        abort_unless(isset($associationCopyConnection) && ($associationCopyConnection['username'] ?? '') === 'userunio', 409);
        config(['database.connections.clubunio' => array_replace($associationCopyConnection, ['database' => $associationTarget, 'url' => null])]);
    } else config(['database.connections.clubunio.database' => $associationTarget]);
    $db = DB::connection('clubunio');
    $identity = $db->selectOne('select current_database() as db, current_user as role');
    abort_unless($identity->db === $associationTarget && $identity->role === ($associationTarget === 'clubunio_prod' ? 'clubunio_prod_app' : 'userunio'), 409);
    abort_unless(($associationPlan['target'] ?? '') === 'prod' && ($associationPlan['tenant_id'] ?? 0) === 12
        && ($associationPlan['authority']['birth_date'] ?? '') === 'federation_pass_or_id'
        && ($associationPlan['authority']['email'] ?? '') === 'fill_empty_only', 422);
    abort_unless(count($associationPlan['source_sha256'] ?? []) === 2 && count($associationPlan['plan'] ?? []) <= 2000, 422);
    foreach ($associationPlan['source_sha256'] as $hash) abort_unless(preg_match('/^[a-f0-9]{64}$/D', $hash), 422);
    $result = app(BackofficeReadContext::class)->withoutSnapshot(fn () => $db->transaction(function () use ($db, $associationPlan) {
        $tenant = Tenant::whereKey(12)->lockForUpdate()->firstOrFail();$actor = Account::findOrFail(106);
        $authorize = function () use ($actor, $tenant) {
            $fresh = $actor->fresh();
            abort_unless($fresh && $fresh->active && ! $fresh->api_only && ! app(OwnerSupport::class)->active()
                && $fresh->hasUnrestrictedBackofficeAccess($tenant)
                && app(ModulePermissionService::class)->allows($fresh, $tenant, 'members', 'view')
                && app(ModulePermissionService::class)->allows($fresh, $tenant, 'members', 'update'), 403);
        };
        $authorize();$seen = [];$filled = [];$replaced = [];$changed = 0;$already = 0;$ahvOwners = [];
        foreach ($db->table('clubunio.members')->where('tenant_id', 12)->whereNotNull('ahv_encrypted')->get(['id', 'ahv_encrypted']) as $r) {
            if (trim((string) $r->ahv_encrypted) === '') continue;
            $hash = hash('sha256', preg_replace('/\D/', '', Crypt::decryptString($r->ahv_encrypted)));
            $ahvOwners[$hash][] = (int) $r->id;
        }
        foreach ($associationPlan['plan'] as $item) {
            $id = (int) ($item['member_id'] ?? 0);abort_unless($id > 0 && ! isset($seen[$id]), 422);$seen[$id] = true;
            $row = $db->table('clubunio.members')->where('tenant_id', 12)->where('id', $id)->lockForUpdate()->first();abort_unless($row, 409);
            $fill = $item['fill'] ?? [];$replace = $item['replace'] ?? [];
            abort_unless(! array_diff(array_keys($replace), ['birth_date']) && ! array_intersect_key($fill, $replace), 422);
            $rules = [
                'sfv_person_id' => 'sometimes|required|string|regex:/^[0-9]{1,30}$/D',
                'pass_number' => 'sometimes|required|string|regex:/^[0-9]{1,30}$/D',
                'js_number' => 'sometimes|required|string|regex:/^[0-9]{1,30}$/D',
                'ahv' => 'sometimes|required|string|regex:/^756[0-9]{10}$/D',
                'birth_date' => 'sometimes|required|date_format:Y-m-d|before_or_equal:today',
                'email' => 'sometimes|required|email:rfc|max:254',
                'phone_private' => 'sometimes|required|string|max:50', 'phone_business' => 'sometimes|required|string|max:50', 'mobile' => 'sometimes|required|string|max:50',
                'street' => 'sometimes|required|string|max:255', 'city' => 'sometimes|required|string|max:255', 'postal_code' => 'sometimes|required|string|max:20',
                'country_id' => 'sometimes|required|integer', 'nationality_id' => 'sometimes|required|integer',
            ];
            abort_unless(($fill || $replace) && ! array_diff(array_keys($fill), array_keys($rules)), 422);
            $values = Validator::make($fill + $replace, $rules)->validate();
            $allDone = true;
            foreach ($values as $field => $value) {
                $actual = $field === 'ahv' ? (trim((string) $row->ahv_encrypted) === '' ? null : preg_replace('/\D/', '', Crypt::decryptString($row->ahv_encrypted))) : $row->$field;
                if ((string) $actual !== (string) $value) $allDone = false;
            }
            if ($associationVerifyOnly ?? false) abort_unless($allDone, 409);
            if ($allDone) {$already++;continue;}
            $version = hash_hmac('sha256', json_encode((array) $row, JSON_THROW_ON_ERROR), (string) config('app.key'));
            abort_unless(is_string($item['row_version'] ?? null) && hash_equals($version, $item['row_version']), 409);
            $write = [];
            foreach ($values as $field => $value) {
                $column = $field === 'ahv' ? 'ahv_encrypted' : $field;
                if (array_key_exists($field, $fill)) abort_unless(trim((string) $row->$column) === '', 409);
                else {
                    abort_unless($field === 'birth_date' && in_array('federation_birth_date_authorised', $item['evidence'] ?? [], true), 422);
                }
                if ($field === 'ahv') {
                    abort_unless(AssociationMemberImport::validAhv($value), 422);$hash = hash('sha256', $value);
                    abort_if(isset($ahvOwners[$hash]) && array_diff($ahvOwners[$hash], [$id]), 409);
                    $ahvOwners[$hash][] = $id;$write[$column] = Crypt::encryptString($value);
                } else {
                    if (in_array($field, ['sfv_person_id', 'pass_number', 'js_number'], true)) abort_if($db->table('clubunio.members')->where('tenant_id', 12)->where($field, $value)->where('id', '<>', $id)->exists(), 409);
                    if (in_array($field, ['country_id', 'nationality_id'], true)) abort_unless($db->table('clubunio.countries')->where('tenant_id', 12)->where('id', $value)->exists(), 422);
                    if ($field === 'street') abort_if(trim((string) $row->house_number) !== '', 409);
                    $write[$column] = $value;
                }
                if (array_key_exists($field, $fill)) $filled[$field] = ($filled[$field] ?? 0) + 1;
                else $replaced[$field] = ($replaced[$field] ?? 0) + 1;
            }
            $db->table('clubunio.members')->where('tenant_id', 12)->where('id', $id)->update($write + ['updated_at' => now()]);
            $before = (array) $row;$after = (array) $db->table('clubunio.members')->where('tenant_id', 12)->where('id', $id)->first();
            foreach (array_merge(array_keys($write), ['updated_at']) as $field) unset($before[$field], $after[$field]);
            abort_unless($before === $after, 409);
            $db->table('clubunio.object_changes')->insert(['tenant_id' => 12, 'actor_id' => 106, 'object_type' => 'members', 'object_id' => $id,
                'before_value' => json_encode(['empty_fields' => array_keys($fill), 'authorised_replacements' => array_keys($replace)], JSON_THROW_ON_ERROR),
                'after_value' => json_encode(['operation' => 'association_authorised_20261203', 'filled_fields' => array_keys($fill), 'replaced_fields' => array_keys($replace),
                    'source_sha256' => $associationPlan['source_sha256'], 'authority' => $associationPlan['authority']], JSON_THROW_ON_ERROR)]);
            $changed++;
        }
        $authorize();return ['changed_members' => $changed, 'already_applied' => $already, 'filled_fields' => $filled, 'replaced_fields' => $replaced, 'outbound_work' => 0];
    }));
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['type' => $e::class, 'status' => method_exists($e, 'getStatusCode') ? $e->getStatusCode() : null, 'line' => $e->getLine(),
        'sqlstate' => $e instanceof Illuminate\Database\QueryException ? ($e->errorInfo[0] ?? null) : null,
        'query_shape' => $e instanceof Illuminate\Database\QueryException ? $e->getSql() : null,
        'frames' => array_values(array_map(fn ($f) => basename($f['file'] ?? '').':'.($f['line'] ?? 0), array_filter($e->getTrace(), fn ($f) => ! str_contains($f['file'] ?? '', '/vendor/'))))]).PHP_EOL);exit(1);
}
