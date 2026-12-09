<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, LegacyTrainingPlan, Member, Tenant};
use Illuminate\Support\Facades\DB;

/** Operator-approved fallback for existing migration reviews; no delivery or identity grants. */
final class MigrationCompletionService
{
    public function run(Account $actor, Tenant $tenant, ?string $expected = null): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $expected) {
            $db = DB::connection('clubunio');
            return $db->transaction(function () use ($actor, $tenant, $expected, $db) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $authorize = function () use ($actor, $tenant) {
                    abort_unless($actor->fresh()?->hasUnrestrictedBackofficeAccess($tenant)
                        && app(MigrationReviewList::class)->allowed($actor, $tenant, 'members'), 403);
                    abort_if(request()->attributes->has('clubunio_impersonation')
                        || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
                    app(ModulePermissionService::class)->authorize($actor, $tenant, 'training', 'sync');
                };
                $authorize();
                $members = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('archived_at')
                    ->where('billing_recipient_mode', 'legacy')->whereNull('billing_representative_id')
                    ->whereIn('id', app(MemberAccessService::class)->activeMembers($tenant)->select('clubora.members.id'))
                    ->whereIn('id', $db->table('clubora.representative_billing_migrations')->where('tenant_id', $tenant->id)
                        ->where('state', 'review')->select('member_id'))->orderBy('id')->lockForUpdate()->get();
                $rows = LegacyTrainingPlan::where('tenant_id', $tenant->id)->orderBy('id')->lockForUpdate()->get();
                $billing = app(MemberBillingRecipientService::class);
                $self = []; $available = 0; $fingerprints = []; $verified = 0;
                foreach ($members as $member) {
                    $options = $billing->options($member);
                    $fingerprints[] = [$member->getAttributes(), $billing->version($member)];
                    if (count($options) > 1) { $available++; continue; }
                    $self[] = $member;
                }
                // Usable legacy parent evidence must be processed before defaulting to self.
                $parents = app(MemberParentReviewMigration::class)->run($actor, $tenant);
                abort_unless($parents['counts']['eligible'] === 0, 409);
                foreach ($rows as $row) {
                    $plan = $row->adoptedPlan();
                    $fingerprints[] = [$row->getAttributes(), $plan];
                    if ($plan) $verified++;
                }
                $today = now('Europe/Zurich')->toDateString();
                $hash = hash_hmac('sha256', json_encode([$tenant->id, $actor->id, $today, $fingerprints, $parents['plan_hash']], JSON_THROW_ON_ERROR), (string) config('app.key'));
                if ($expected !== null) {
                    abort_unless(preg_match('/^[a-f0-9]{64}$/D', $expected) && hash_equals($hash, $expected), 409);
                    foreach ($self as $member) {
                        $before = $member->only(['billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision']);
                        $after = ['billing_recipient_mode' => 'self', 'billing_representative_id' => null,
                            'billing_recipient_revision' => (int) $member->billing_recipient_revision + 1];
                        abort_unless($db->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $member->id)
                            ->where('billing_recipient_mode', 'legacy')->where('billing_recipient_revision', $member->billing_recipient_revision)->update($after) === 1, 409);
                        $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                            'object_type' => 'members', 'object_id' => $member->id, 'before_value' => json_encode($before, JSON_THROW_ON_ERROR),
                            'after_value' => json_encode($after + ['operation' => 'no_representative_self_20261208'], JSON_THROW_ON_ERROR)]);
                    }
                    $authorize(); abort_unless($today === now('Europe/Zurich')->toDateString(), 409);
                }
                return ['tenant_id' => (int) $tenant->id, 'self_fallback' => count($self), 'representative_available' => $available,
                    'plan_links' => 0, 'verified_plan_links' => $verified, 'applied' => $expected !== null, 'plan_hash' => $hash];
            });
        });
    }
}
