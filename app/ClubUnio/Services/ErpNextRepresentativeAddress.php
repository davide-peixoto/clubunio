<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\{Account, Member, Tenant};
use Illuminate\Support\Facades\{DB, Validator};

final class ErpNextRepresentativeAddress
{
    private function key(Member $member, array $identity): array
    {
        return ['tenant_id' => $member->tenant_id, 'member_id' => $member->id,
            'representative_id' => $identity['representative_id']];
    }

    public function fingerprint(array $values): string
    {
        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function read(Member $member, array $identity): ?object
    {
        return DB::connection('clubunio')->table('clubora.erpnext_representative_addresses')
            ->where($this->key($member, $identity))->where('identity_hash', $this->fingerprint($identity))->first();
    }

    public function formVersion(Member $member, array $identity, ?object $address): string
    {
        return $this->fingerprint([app(MemberBillingRecipientService::class)->version($member),
            $identity, $address]);
    }

    public function save(Account $actor, Tenant $tenant, int $id, array $input): void
    {
        abort_unless(ErpNextSites::enabled(), 404);
        $fields = ['street' => 'required|string|max:120', 'house_number' => 'nullable|string|max:20',
            'postal_code' => ['required', 'regex:/\A[1-9][0-9]{3}\z/'], 'city' => 'required|string|max:120'];
        $labels = [];
        foreach ($fields as $key => $rule) {
            $labels[$key] = trans('erpnext.recipient_address.'.$key);
            if (is_string($input[$key] ?? null)) {
                $input[$key] = trim($input[$key]);
            }
        }
        $data = Validator::make($input, $fields + ['version' => 'required|string|size:64'], [], $labels)->validate();
        $db = DB::connection('clubunio');
        $db->transaction(function () use ($db, $actor, $tenant, $id, $data): void {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(ErpNextSites::class)->activeSite((int) $tenant->id), 404);
            AccountingProvider::require($tenant, AccountingProvider::ERPNEXT);
            $member = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('archived_at')
                ->lockForUpdate()->findOrFail($id);
            app(RepresentativeService::class)->authorize($actor, $tenant, $member);
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'members', 'update');
            $identity = app(MemberBillingRecipientService::class)->identity($member);
            abort_unless($identity['representative_id']
                && hash_equals($this->formVersion($member, $identity, $this->read($member, $identity)), $data['version']),
                409, trans('billing_recipients.conflict'));
            unset($data['version']);
            $address = $db->table('clubora.erpnext_representative_addresses');
            $key = $this->key($member, $identity);
            $before = (clone $address)->where($key)->first();
            $address->updateOrInsert($key, $data + ['identity_hash' => $this->fingerprint($identity), 'updated_at' => now(),
                'created_at' => $before?->created_at ?? now()]);
            $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'members', 'object_id' => $id,
                'after_value' => json_encode(['operation' => 'erpnext_recipient_address_confirmed',
                    'representative_id' => $identity['representative_id']], JSON_THROW_ON_ERROR)]);
        });
    }
}
