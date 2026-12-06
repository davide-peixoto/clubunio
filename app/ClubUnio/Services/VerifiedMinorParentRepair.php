<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Member, MemberRepresentative, Tenant};
use Illuminate\Support\Facades\DB;

/** Operator-approved repair of one existing, confirmed legal parent; never a bulk grant. */
final class VerifiedMinorParentRepair
{
    public function repair(Account $operator, Tenant $tenant, Account $parent, Member $member, int $representativeId, int $revision): array
    {
        return DB::connection('clubunio')->transaction(function () use ($operator, $tenant, $parent, $member, $representativeId, $revision) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $member = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($member->id);
            $service = app(RepresentativeService::class);
            $service->authorize($operator, $tenant, $member);
            $parent = Account::lockForUpdate()->findOrFail($parent->id);
            abort_unless($parent->active && ! $parent->api_only && app(ParentAccessService::class)->minor($member), 409);
            $rep = MemberRepresentative::where('tenant_id', $tenant->id)->where('member_id', $member->id)->lockForUpdate()->findOrFail($representativeId);
            $contact = $rep->contact()->firstOrFail();
            $kind = $rep->relationType()->value('code');
            abort_unless($rep->state === 'approved' && $rep->is_legal && in_array($kind, ['father', 'mother'], true)
                && $contact->kind === 'person', 409);
            $email = mb_strtolower(trim((string) $member->{$kind.'_email'}));
            abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strtolower(trim($parent->username)) === $email
                && mb_strtolower(trim((string) $contact->email)) === $email, 409);
            $db = DB::connection('clubunio');
            abort_unless($db->table('clubora.account_parent_email_proofs')->where('account_id', $parent->id)
                ->where('email', $email)->whereNotNull('verified_at')->exists(), 409);
            $membership = $db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)->lockForUpdate()->first();
            abort_unless($membership && $membership->role !== 'profile', 409);
            $changed = false;
            if (! $rep->login_enabled || ! $rep->right_view || ! $rep->right_schedule || $contact->login_email !== $email) {
                abort_unless((int) $rep->revision === $revision, 409);
                $input = array_intersect_key($contact->getAttributes(), array_flip(['kind', 'name', 'contact_name', 'email', 'login_email', 'mobile']));
                $input += array_intersect_key($rep->getAttributes(), array_flip(['relation_type_id', 'is_legal', 'login_enabled', 'valid_from', 'valid_until', 'state', 'revision', 'right_view', 'right_schedule', 'right_documents', 'right_billing', 'right_update']));
                $input = array_replace($input, ['login_email' => $email, 'login_enabled' => true, 'right_view' => true, 'right_schedule' => true]);
                $service->save($operator, $tenant, $member, $representativeId, $input);
                $changed = true;
            }
            if (! $membership->portal_enabled) {
                $values = ['portal_enabled' => true];
                if (isset($membership->revision)) $values['revision'] = $membership->revision + 1;
                $db->table('clubora.tenant_accounts')->where('id', $membership->id)->update($values);
                $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $operator->id,
                    'object_type' => 'tenant_accounts', 'object_id' => $membership->id,
                    'before_value' => json_encode(['portal_enabled' => false]),
                    'after_value' => json_encode(['portal_enabled' => true, 'operation' => 'verified_minor_parent_repair'])]);
                $changed = true;
            }
            app(ParentAccessService::class)->synchronize($parent, $tenant);
            abort_unless(app(MemberAccessService::class)->represented($parent, $tenant, false, 'schedule')->whereKey($member->id)->exists(), 409);
            return ['changed' => $changed, 'schedule_access' => true];
        });
    }
}
