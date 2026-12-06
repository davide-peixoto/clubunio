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
            abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strtolower(trim($parent->username)) === $email, 409);
            $db = DB::connection('clubunio');
            abort_unless($db->table('clubora.account_parent_email_proofs')->where('account_id', $parent->id)
                ->where('email', $email)->whereNotNull('verified_at')->exists(), 409);
            $membership = $db->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)->lockForUpdate()->first();
            abort_unless($membership && $membership->role !== 'profile', 409);
            $changed = false;
            $create = false;
            if (mb_strtolower(trim((string) $contact->email)) !== $email) {
                // Do not replace a business/billing contact address with a personal login.
                $tokens = static function (string $name): array { $parts = preg_split('/\s+/u', mb_strtolower(trim($name))); sort($parts); return $parts; };
                $name = (string) $member->{$kind.'_name'};
                abort_unless(trim($name) !== '' && $tokens($contact->name) === $tokens($name)
                    && $tokens($parent->display_name) === $tokens($name) && (int) $rep->revision === $revision, 409);
                $existing = MemberRepresentative::where('tenant_id', $tenant->id)->where('member_id', $member->id)
                    ->where('relation_type_id', $rep->relation_type_id)->whereHas('contact', fn ($q) => $q->where('tenant_id', $tenant->id)
                        ->where('email', $email)->where('login_email', $email))->lockForUpdate()->get();
                abort_if($existing->count() > 1, 409);
                if ($existing->isNotEmpty()) {
                    $rep = $existing->first();
                    abort_unless($rep->state === 'approved' && $rep->is_legal, 409);
                    $contact = $rep->contact()->firstOrFail();
                    $representativeId = $rep->id;
                    $revision = $rep->revision;
                } else {
                    $create = true;
                }
            }
            if ($create || ! $rep->login_enabled || ! $rep->right_view || ! $rep->right_schedule || $contact->login_email !== $email) {
                abort_unless((int) $rep->revision === $revision, 409);
                $input = array_intersect_key($contact->getAttributes(), array_flip(['kind', 'name', 'contact_name', 'email', 'login_email', 'mobile']));
                $input += array_intersect_key($rep->getAttributes(), array_flip(['relation_type_id', 'is_legal', 'login_enabled', 'valid_from', 'valid_until', 'state', 'revision', 'right_view', 'right_schedule', 'right_documents', 'right_billing', 'right_update']));
                $input = array_replace($input, ['email' => $email, 'login_email' => $email, 'login_enabled' => true, 'right_view' => true, 'right_schedule' => true]);
                if ($create) $input = array_replace($input, ['revision' => 0, 'right_billing' => false, 'right_documents' => false, 'right_update' => false]);
                $saved = $service->save($operator, $tenant, $member, $create ? null : $representativeId, $input);
                $representativeId = $saved->id;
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
            abort_unless($db->table('clubora.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $parent->id)
                ->where('member_id', $member->id)->where('kind', 'parent')->where('state', 'approved')->where('representative_id', $representativeId)->exists(), 409);
            return ['changed' => $changed, 'schedule_access' => true, 'representative' => $representativeId];
        });
    }
}
