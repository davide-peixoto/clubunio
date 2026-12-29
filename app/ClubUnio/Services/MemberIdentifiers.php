<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Member, Tenant};
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Validation\ValidationException;

/** Dossier-only fields. Keep them out of the general member payload and audit snapshots. */
class MemberIdentifiers
{
    public const COLUMNS = ['sfv_person_id' => 'sfv_person_id', 'js_number' => 'js_number', 'ahv' => 'ahv_encrypted'];

    public function editable(?Account $actor, ?Tenant $tenant, Member $member): array
    {
        if (! $actor || ! $tenant || ! $member->exists || $member->archived_at || (int) $member->tenant_id !== (int) $tenant->id
            || app(OwnerSupport::class)->active() || request()->attributes->has('clubunio_impersonation')
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY))
            || ! app(ModulePermissionService::class)->allows($actor, $tenant, 'members', 'update')) {
            return [];
        }

        $fields = [];
        if (app(SfvMemberService::class)->allowed($actor, $tenant)) {
            $fields = array_intersect(['sfv_person_id', 'js_number'], array_keys($member->getAttributes()));
        }
        if (array_key_exists('ahv_encrypted', $member->getAttributes())
            && app(MemberAhvAccess::class)->readableIds($actor, $tenant, [$member->id])) {
            $fields[] = 'ahv';
        }

        return $fields;
    }

    public static function version(Member $member, array $fields): string
    {
        $columns = array_intersect_key(self::COLUMNS, array_flip($fields));
        return hash_hmac('sha256', json_encode([$member->id, $member->only(array_values($columns))], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** Called with the tenant and member locked, before saving any part of the form. */
    public function changes(Account $actor, Tenant $tenant, Member $member, array $input): array
    {
        $values = array_intersect_key($input, self::COLUMNS);
        abort_if(array_diff(array_keys($values), $this->editable($actor, $tenant, $member)), 403);
        if (! is_string($input['_identifiers_version'] ?? null)
            || ! hash_equals(self::version($member, array_keys($values)), $input['_identifiers_version'])) {
            throw ValidationException::withMessages(['company' => trans('association.stale')]);
        }

        $others = DB::connection('clubunio')->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', '<>', $member->id);
        $changes = [];
        foreach ($values as $field => $value) {
            if ($value !== null && ! is_string($value)) {
                throw ValidationException::withMessages([$field => trans($field === 'ahv' ? 'association.invalid_ahv' : 'association.digits')]);
            }
            $value = trim((string) $value);
            if ($field === 'ahv') {
                $changes += $this->ahvChange($member, $value, clone $others);
                continue;
            }
            if ($value === (string) $member->$field) continue;
            if ($value !== '' && ! preg_match('/^[0-9]{1,30}$/D', $value)) {
                throw ValidationException::withMessages([$field => trans('association.digits')]);
            }
            if ($value !== '' && (clone $others)->where($field, $value)->exists()) {
                throw ValidationException::withMessages([$field => trans('association.duplicate')]);
            }
            $changes[$field] = $value === '' ? null : $value;
        }

        return $changes;
    }

    private function ahvChange(Member $member, string $value, Builder $others): array
    {
        try {
            $current = MemberAhvAccess::number($member->ahv_encrypted);
        } catch (DecryptException) {
            // An unreadable value renders as a blank input. Only an explicit replacement may change it.
            $current = null;
        }
        if ($value === (string) $current) return [];
        if ($value === '') return ['ahv_encrypted' => null];

        $digits = str_replace(['.', ' '], '', $value);
        if (! preg_match('/^756(?:[. ]?[0-9]){10}$/D', $value) || ! AssociationMemberImport::validAhv($digits)) {
            throw ValidationException::withMessages(['ahv' => trans('association.invalid_ahv')]);
        }
        if ($digits === preg_replace('/\D/', '', (string) $current)) return [];

        try {
            foreach ($others->whereNotNull('ahv_encrypted')->select('ahv_encrypted')->cursor() as $other) {
                $plain = MemberAhvAccess::number($other->ahv_encrypted);
                if ($digits === preg_replace('/\D/', '', (string) $plain)) {
                    throw ValidationException::withMessages(['ahv' => trans('association.duplicate')]);
                }
            }
        } catch (DecryptException) {
            throw ValidationException::withMessages(['ahv' => trans('association.check_failed')]);
        }

        return ['ahv_encrypted' => Crypt::encryptString($digits)];
    }
}
