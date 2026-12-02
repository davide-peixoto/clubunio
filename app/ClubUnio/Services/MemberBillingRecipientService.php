<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Member, MemberRepresentative, Registration, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

/** Delivery nomination is separate from login, financial access and contact ownership. */
class MemberBillingRecipientService
{
    public function enabled(Tenant $tenant): bool
    {
        return app(RepresentativeService::class)->enabled($tenant);
    }

    private function invalid(string $key = 'selection_required'): never
    {
        throw ValidationException::withMessages(['billing_recipient_key' => trans('billing_recipients.'.$key)]);
    }

    public function isMinor(?string $birthDate): bool
    {
        if ($birthDate === null || $birthDate === '') return false;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
        if (! $date || $date->format('Y-m-d') !== $birthDate) return true;
        return CarbonImmutable::parse($birthDate, 'Europe/Zurich')->addYearsNoOverflow(18)->toDateString() > now('Europe/Zurich')->toDateString();
    }

    private function selfAllowed(?string $birthDate, ?string $company = null): bool
    {
        return trim((string)$company)!=='' || (!$this->isMinor($birthDate) && $birthDate!==null && $birthDate!=='');
    }

    public function selection(Member $member): ?string
    {
        return match ($member->billing_recipient_mode) {
            'self' => 'self',
            'representative' => $member->billing_representative_id ? 'representative:'.$member->billing_representative_id : null,
            default => null,
        };
    }

    private function current(MemberRepresentative $row, Member $member): bool
    {
        $today = now('Europe/Zurich')->toDateString();
        return (int) $row->tenant_id === (int) $member->tenant_id && (int) $row->member_id === (int) $member->id
            && $row->is_legal && $row->state === 'approved' && $row->approved_by !== null && $row->approved_at !== null
            && (! $row->valid_from || $row->valid_from->toDateString() <= $today)
            && (! $row->valid_until || $row->valid_until->toDateString() >= $today)
            && (int) $row->relationType?->tenant_id === (int) $member->tenant_id && $row->relationType?->active
            && (int) $row->contact?->tenant_id === (int) $member->tenant_id
            && trim((string) $row->contact?->name) !== ''
            && filter_var($row->contact?->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function options(Member $member): array
    {
        $options = [];
        if (($this->selfAllowed($member->birth_date?->toDateString(), $member->company) || app(BillingReviewRules::class)->supplierMember($member) || app(BillingReviewRules::class)->sponsorMember($member))) $options['self'] = trans('billing_recipients.self');
        if (! $member->exists) return $options;
        $rows = MemberRepresentative::where('tenant_id', $member->tenant_id)->where('member_id', $member->id)
            ->where('state', 'approved')->where('is_legal', true)->with(['contact', 'relationType'])->orderBy('id')->get();
        foreach ($rows as $row) {
            if ($this->current($row, $member)) $options['representative:'.$row->id] = $row->contact->name.' ('.$row->relationType->label.')';
        }
        return $options;
    }

    public function identity(Member $member): array
    {
        $member = Member::withoutGlobalScopes()->where('tenant_id', $member->tenant_id)->whereNull('archived_at')->findOrFail($member->id);
        $tenant = Tenant::findOrFail($member->tenant_id);
        abort_unless($this->enabled($tenant), 503);
        if ($member->billing_recipient_mode === 'self') {
            if (! ($this->selfAllowed($member->birth_date?->toDateString(), $member->company) || app(BillingReviewRules::class)->supplierMember($member) || app(BillingReviewRules::class)->sponsorMember($member)) || ! filter_var($member->email, FILTER_VALIDATE_EMAIL)) $this->invalid('invalid_self');
            return ['recipient_id' => null, 'field' => 'email', 'representative_id' => null,
                'name' => trim($member->company ?: $member->first_name.' '.$member->last_name), 'email' => trim($member->email)];
        }
        if ($member->billing_recipient_mode !== 'representative' || ! $member->billing_representative_id) $this->invalid('migration_required');
        $row = MemberRepresentative::where('tenant_id', $member->tenant_id)->where('member_id', $member->id)
            ->with(['contact', 'relationType'])->find($member->billing_representative_id);
        if (! $row || ! $this->current($row, $member)) $this->invalid('not_available');
        return ['recipient_id' => $row->id, 'field' => 'representative', 'representative_id' => $row->id,
            'name' => $row->contact->name, 'email' => $row->contact->email];
    }

    /** Includes mutable contact/grant facts, so stale forms cannot confirm a different recipient. */
    public function version(Member $member): string
    {
        $fresh = $member->exists ? Member::withoutGlobalScopes()->where('tenant_id', $member->tenant_id)->findOrFail($member->id) : $member;
        $rows = $fresh->exists ? MemberRepresentative::where('tenant_id', $fresh->tenant_id)->where('member_id', $fresh->id)
            ->with(['contact', 'relationType'])->orderBy('id')->get()->map(fn ($row) => [$row->getAttributes(),
                $row->contact?->getAttributes(), $row->relationType?->getAttributes()])->all() : [];
        return hash('sha256', json_encode([$fresh->only(['id','tenant_id','birth_date','email','company','first_name','last_name',
            'archived_at','billing_recipient_mode','billing_representative_id','billing_recipient_revision']),
            now('Europe/Zurich')->toDateString(), $rows], JSON_THROW_ON_ERROR));
    }

    public function validateIntake(Tenant $tenant, array $values, array $rows): string
    {
        abort_unless($this->enabled($tenant), 503);
        $selection = $values['billing_recipient_key'] ?? null;
        if ($selection === 'self') {
            if (! $this->selfAllowed($values['birth_date'] ?? null, $values['company'] ?? null) || ! filter_var($values['email'] ?? null, FILTER_VALIDATE_EMAIL)) $this->invalid('invalid_self');
            return 'self';
        }
        if (! is_string($selection) || ! preg_match('/^representative:([a-zA-Z0-9-]{1,64})$/D', $selection, $match)) $this->invalid();
        $candidates = array_values(array_filter($rows, fn ($row) => ($row['client_key'] ?? null) === $match[1]));
        if (count($candidates) !== 1) $this->invalid('not_available');
        $row = $candidates[0];
        $today = now('Europe/Zurich')->toDateString();
        if (! ($row['is_legal'] ?? false) || ($row['state'] ?? 'approved') !== 'approved'
            || (! empty($row['valid_from']) && $row['valid_from'] > $today)
            || (! empty($row['valid_until']) && $row['valid_until'] < $today)
            || trim($row['name'] ?? '') === '' || ! filter_var($row['email'] ?? null, FILTER_VALIDATE_EMAIL)) $this->invalid('not_available');
        return $selection;
    }

    public function intakeOptions(Tenant $tenant, array $rows, ?string $birthDate, ?string $company = null): array
    {
        $options = $this->selfAllowed($birthDate, $company) ? ['self' => trans('billing_recipients.self')] : [];
        $today = now('Europe/Zurich')->toDateString();
        $counts = array_count_values(array_filter(array_column($rows, 'client_key'), 'is_string'));
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['client_key'] ?? null) || ($counts[$row['client_key']] ?? 0) !== 1
                || ! ($row['is_legal'] ?? false) || ($row['state'] ?? 'approved') !== 'approved'
                || (! empty($row['valid_from']) && $row['valid_from'] > $today)
                || (! empty($row['valid_until']) && $row['valid_until'] < $today)
                || trim($row['name'] ?? '') === '' || ! filter_var($row['email'] ?? null, FILTER_VALIDATE_EMAIL)) continue;
            $options['representative:'.$row['client_key']] = $row['name'];
        }
        return $options;
    }

    /** The caller owns the tenant/member lock and normal create/update authorization. */
    public function applyToMember(Account $actor, Tenant $tenant, Member $member, string $selection, bool $creating = false): void
    {
        abort_unless($this->enabled($tenant) && DB::connection('clubunio')->transactionLevel() > 0, 409);
        app(RepresentativeService::class)->authorize($actor, $tenant, $member);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'members', $creating ? 'create' : 'update');
        $this->assign($actor, $tenant, $member, $selection);
    }

    private function assign(Account $actor, Tenant $tenant, Member $member, string $selection): void
    {
        if (! array_key_exists($selection, $this->options($member))) $this->invalid('not_available');
        if ($selection === 'self' && ! filter_var($member->email, FILTER_VALIDATE_EMAIL)) $this->invalid('invalid_self');
        $id = $selection === 'self' ? null : (int) substr($selection, strlen('representative:'));
        if ($member->billing_recipient_mode === ($id ? 'representative' : 'self') && (int) $member->billing_representative_id === (int) $id) return;
        $before = $member->only(['billing_recipient_mode','billing_representative_id','billing_recipient_revision']);
        $member->forceFill(['billing_recipient_mode' => $id ? 'representative' : 'self', 'billing_representative_id' => $id,
            'billing_recipient_revision' => (int) ($member->billing_recipient_revision ?? 0) + 1])->save();
        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => 'members', 'object_id' => $member->id, 'before_value' => json_encode($before, JSON_THROW_ON_ERROR),
            'after_value' => json_encode($member->only(array_keys($before)) + ['operation' => 'billing_recipient_nominated'], JSON_THROW_ON_ERROR)]);
    }

    public function save(Account $actor, Tenant $tenant, int $memberId, array $input, ?\Closure $reauthorize = null): Member
    {
        abort_unless($this->enabled($tenant), 503);
        if (array_diff(array_keys($input), ['billing_recipient_key','version'])) $this->invalid();
        Validator::make($input, ['billing_recipient_key' => 'required|string|max:90', 'version' => 'required|string|size:64'], [],
            ['billing_recipient_key' => trans('billing_recipients.label')])->validate();
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $memberId, $input, $reauthorize) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if ($reauthorize) $reauthorize();
            $member = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('archived_at')->lockForUpdate()->findOrFail($memberId);
            app(RepresentativeService::class)->authorize($actor, $tenant, $member);
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'members', 'update');
            abort_unless(hash_equals($this->version($member), $input['version']), 409, trans('billing_recipients.conflict'));
            $before = $member->getAttributes();
            $this->assign($actor, $tenant, $member, $input['billing_recipient_key']);
            app(BexioContactSyncService::class)->remember($actor, $tenant, $member, $before);
            return $member;
        });
    }

    public function acceptRegistration(Account $actor, Tenant $tenant, Registration $registration, Member $member, array $values, array $clientKeyToRepId): void
    {
        abort_unless($this->enabled($tenant) && DB::connection('clubunio')->transactionLevel() > 0, 409);
        abort_unless((int) $registration->tenant_id === (int) $tenant->id && (int) $member->tenant_id === (int) $tenant->id
            && app(RegistrationReviewService::class)->canReview($actor, $tenant, $registration), 403);
        $rows = app(RepresentativeService::class)->intake($tenant, $values);
        $selection = $this->validateIntake($tenant, $values, $rows);
        if ($selection !== 'self') {
            $key = substr($selection, strlen('representative:'));
            $id = $clientKeyToRepId[$key] ?? null;
            if (! is_int($id) || $id < 1) $this->invalid('not_available');
            $selection = 'representative:'.$id;
        }
        $this->assign($actor, $tenant, $member, $selection);
        // Member intake fields were saved earlier; queue the final projection even for an unchanged self nomination.
        app(BexioContactSyncService::class)->remember($actor, $tenant, $member, null);
    }
}
