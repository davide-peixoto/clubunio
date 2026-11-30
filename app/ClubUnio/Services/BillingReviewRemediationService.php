<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, MemberStatus, Tenant};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit operator-reviewed corrections; never dispatches contact or login workflows. */
final class BillingReviewRemediationService
{
    private function db() { return DB::connection('clubunio'); }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['billing_remediation' => trans('billing_recipients.remediation.'.$key)]);
    }

    private function authorize(Account $actor, Tenant $tenant, bool $lock = false): Account
    {
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        $query = Account::whereKey($actor->id)->where('active', true)->where('api_only', false);
        $membership = $this->db()->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)
            ->where('account_id', $actor->id)->whereIn('role', ['admin', 'office']);
        if ($lock) { $query->sharedLock(); $membership->sharedLock(); }
        $fresh = $query->first();
        abort_unless($fresh && ($membership->exists() || app(OwnerSupport::class)->allows($fresh, $tenant))
            && Tenant::whereKey($tenant->id)->exists(), 403);
        $permissions = app(ModulePermissionService::class);
        $permissions->authorize($fresh, $tenant, 'members', 'update');
        abort_unless($permissions->allowsModel($fresh, $tenant, MemberStatus::class, 'update'), 403);
        return $fresh;
    }

    private function ids(array $ids): array
    {
        if (count($ids) > 100 || array_filter($ids, fn ($id) => ! is_int($id) || $id < 1)
            || count(array_unique($ids)) !== count($ids)) $this->fail('invalid_input');
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public function preview(Account $actor, Tenant $tenant, int $statusId, array $companyIds): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $statusId, $companyIds) {
            $actor = $this->authorize($actor, $tenant);
            return $this->plan($actor, $tenant, $statusId, $this->ids($companyIds), false)['public'];
        });
    }

    public function apply(Account $actor, Tenant $tenant, int $statusId, array $companyIds, string $planHash): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $statusId, $companyIds, $planHash) {
            if (! preg_match('/^[a-f0-9]{64}$/D', $planHash)) $this->fail('conflict');
            $this->authorize($actor, $tenant);
            $ids = $this->ids($companyIds);
            return $this->db()->transaction(function () use ($actor, $tenant, $statusId, $ids, $planHash) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $actor = $this->authorize($actor, $tenant, true);
                $plan = $this->plan($actor, $tenant, $statusId, $ids, true);
                if (! hash_equals($plan['public']['plan_hash'], $planHash)) $this->fail('conflict');
                $statusChanged = 0; $companiesChanged = 0;
                if (! $plan['status']->ends_membership) {
                    $updated = $this->db()->table('clubora.member_statuses')->where('tenant_id', $tenant->id)->where('id', $statusId)
                        ->where('ends_membership', false)->update(['ends_membership' => true, 'updated_at' => now()]);
                    if ($updated !== 1) $this->fail('conflict');
                    $this->audit($actor, $tenant, 'member_statuses', $statusId, ['ends_membership' => false],
                        ['ends_membership' => true], $planHash);
                    $statusChanged = 1;
                }
                foreach ($plan['companies'] as $member) {
                    if ($member->billing_recipient_mode === 'self') continue;
                    $before = ['billing_recipient_mode' => $member->billing_recipient_mode,
                        'billing_representative_id' => $member->billing_representative_id,
                        'billing_recipient_revision' => (int) $member->billing_recipient_revision];
                    $after = ['billing_recipient_mode' => 'self', 'billing_representative_id' => null,
                        'billing_recipient_revision' => (int) $member->billing_recipient_revision + 1];
                    $updated = $this->db()->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $member->id)
                        ->where('billing_recipient_mode', 'legacy')->whereNull('billing_representative_id')
                        ->where('billing_recipient_revision', $member->billing_recipient_revision)->update($after);
                    if ($updated !== 1) $this->fail('conflict');
                    $this->audit($actor, $tenant, 'members', (int) $member->id, $before, $after, $planHash);
                    $companiesChanged++;
                }
                $this->authorize($actor, $tenant, true);
                if (now('Europe/Zurich')->toDateString() !== $plan['public']['evaluated_on']) $this->fail('conflict');
                return $plan['public'] + ['applied' => true, 'status_changed' => $statusChanged,
                    'companies_changed' => $companiesChanged, 'ledger_rewritten' => false, 'external_work_created' => false];
            });
        });
    }

    private function plan(Account $actor, Tenant $tenant, int $statusId, array $ids, bool $lock): array
    {
        if ($statusId < 1 || ($ids && ! app(MemberBillingRecipientService::class)->enabled($tenant))) $this->fail('invalid_input');
        $table = fn ($name) => $this->db()->table('clubora.'.$name)->where('tenant_id', $tenant->id);
        $statusQuery = $table('member_statuses')->where('id', $statusId);
        if ($lock) $statusQuery->lockForUpdate();
        $status = $statusQuery->first();
        if (! $status || (int) $status->legacy_id !== 4 || $status->code !== 'legacy_4' || $status->name !== 'Verstorben'
            || ! $status->active || $status->restores_membership) $this->fail('invalid_status');
        $memberQuery = $table('members')->whereIn('id', $ids)->orderBy('id');
        if ($lock) $memberQuery->lockForUpdate();
        $members = $memberQuery->get();
        if ($members->count() !== count($ids)) $this->fail('invalid_company');
        $ledgersQuery = $table('representative_billing_migrations')->whereIn('member_id', $ids)->orderBy('member_id');
        $recipientsQuery = $table('billing_recipients')->whereIn('id', $members->pluck('billing_recipient_id')->filter()->unique())->orderBy('id');
        $statusesQuery = $table('member_statuses')->whereIn('id', $members->pluck('status_id')->filter()->unique())->orderBy('id');
        if ($lock) { $ledgersQuery->sharedLock(); $recipientsQuery->sharedLock(); $statusesQuery->sharedLock(); }
        $ledgers = $ledgersQuery->get()->keyBy('member_id');
        $recipients = $recipientsQuery->get()->keyBy('id');
        $statuses = $statusesQuery->get()->keyBy('id');
        $today = now('Europe/Zurich')->toDateString(); $rows = []; $changes = 0;
        foreach ($members as $member) {
            $ledger = $ledgers->get($member->id); $recipient = $recipients->get($member->billing_recipient_id);
            $memberStatus = $statuses->get($member->status_id);
            $company = trim((string) $member->company);
            if ($company === '' || mb_strlen($company) > 255 || preg_match('/[\x00-\x1f\x7f]/', $company)
                || $member->birth_date !== null || ! filter_var($member->email, FILTER_VALIDATE_EMAIL)
                || $member->archived_at !== null || ($member->exit_date !== null && $member->exit_date <= $today)
                || ! $memberStatus || $memberStatus->ends_membership || (int) $member->status_id === $statusId
                || ! $recipient || ! $recipient->active || $recipient->email_field !== 'email'
                || ! $ledger || $ledger->state !== 'review' || $ledger->reason !== 'invalid_birth_date'
                || $ledger->selected_representative_id !== null
                || ! in_array($member->billing_recipient_mode, ['legacy', 'self'], true)
                || $member->billing_representative_id !== null || (int) $member->billing_recipient_revision < 1) $this->fail('invalid_company');
            $needed = $member->billing_recipient_mode === 'legacy';
            if ($needed) $changes++;
            $rows[] = ['member_id' => (int) $member->id, 'action' => $needed ? 'nominate_self' : 'already_self'];
        }
        $affected = $table('members')->where('status_id', $statusId)->count();
        $current = $table('members')->where('status_id', $statusId)->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhere('exit_date', '>', $today))->count();
        $public = ['version' => 1, 'tenant_id' => (int) $tenant->id, 'actor_id' => (int) $actor->id,
            'evaluated_on' => $today, 'status_id' => $statusId, 'status_change_needed' => ! $status->ends_membership,
            'status_members_total' => $affected, 'status_members_currently_included' => $status->ends_membership ? 0 : $current,
            'company_ids' => $ids, 'company_changes' => $changes, 'rows' => $rows];
        $key = (string) config('app.key');
        if ($key === '') $this->fail('invalid_input');
        $public['plan_hash'] = hash_hmac('sha256', json_encode([$public, $status, $members->all(), $ledgers->all(),
            $recipients->all(), $statuses->all()], JSON_THROW_ON_ERROR), $key);
        return ['public' => $public, 'status' => $status, 'companies' => $members];
    }

    private function audit(Account $actor, Tenant $tenant, string $type, int $id, array $before, array $after, string $planHash): void
    {
        $this->db()->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => $type, 'object_id' => $id, 'before_value' => json_encode($before, JSON_THROW_ON_ERROR),
            'after_value' => json_encode($after + ['operation' => 'billing_review_remediation_20261130', 'plan_hash' => $planHash], JSON_THROW_ON_ERROR)]);
    }
}
