<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, CanonicalContact, Member, MemberRepresentative, Registration, RepresentativeRelationType, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};

class RepresentativeService
{
    public const RIGHTS = ['view', 'schedule', 'documents', 'billing', 'update'];
    public const TYPES = ['mother', 'father', 'grandmother', 'grandfather', 'foster_family', 'organisation', 'authorized_contact'];

    public function enabled(?Tenant $tenant = null): bool
    {
        $ids = config('clubunio-representatives.tenant_ids', []);
        return config('clubunio-representatives.enabled', false) === true && $ids !== []
            && ($tenant === null || in_array((int) $tenant->id, $ids, true));
    }
    private function db() { return DB::connection('clubunio'); }

    public function relationOptions(Tenant $tenant): array
    {
        if (! $this->enabled($tenant)) return [];
        return RepresentativeRelationType::where('tenant_id', $tenant->id)->where('active', true)->orderBy('id')
            ->get()->mapWithKeys(fn ($type) => [$type->id => $type->label])->all();
    }

    public function authorize(Account $actor, Tenant $tenant, Member $member): void
    {
        abort_unless($this->enabled($tenant), 503);
        app(MemberPersonalAccessService::class)->authorize($actor, $tenant, $member);
        abort_if($actor->fresh()?->api_only, 403);
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
    }

    private function rules(Tenant $tenant): array
    {
        return ['kind' => ['required', Rule::in(['person', 'organisation'])], 'name' => 'required|string|max:255',
            'contact_name' => 'required_if:kind,organisation|nullable|string|max:255', 'email' => 'nullable|email:rfc|max:254',
            'login_email' => 'required_if:login_enabled,1|nullable|email:rfc|max:254', 'mobile' => 'nullable|string|max:50',
            'relation_type_id' => ['required', 'integer', Rule::exists('clubunio.clubora.representative_relation_types', 'id')
                ->where(fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true))],
            'is_legal' => 'required|boolean', 'login_enabled' => 'required|boolean',
            'valid_from' => 'nullable|date_format:Y-m-d', 'valid_until' => 'nullable|date_format:Y-m-d'];
    }

    private function validate(Tenant $tenant, array $input, bool $office): array
    {
        $rules = $this->rules($tenant);
        if ($office) {
            $rules += ['revision' => 'required|integer|min:0', 'state' => ['required', Rule::in(['pending', 'approved', 'revoked'])]];
            foreach (self::RIGHTS as $right) $rules['right_'.$right] = 'required|boolean';
        } else {
            $rules['client_key'] = 'sometimes|uuid';
        }
        if (array_diff(array_keys($input), array_keys($rules))) {
            throw ValidationException::withMessages(['representatives' => trans('representatives.invalid_fields')]);
        }
        $data = Validator::make($input, $rules, ['client_key.uuid' => trans('billing_recipients.invalid_client_key')], $this->attributes())->validate();
        foreach (['is_legal', 'login_enabled', ...array_map(fn ($right) => 'right_'.$right, self::RIGHTS)] as $field) {
            if (array_key_exists($field, $data)) $data[$field] = (bool) $data[$field];
        }
        if (! empty($data['valid_from']) && ! empty($data['valid_until']) && $data['valid_until'] < $data['valid_from']) {
            throw ValidationException::withMessages(['valid_until' => trans('representatives.invalid_period')]);
        }
        if (trim($data['name']) === '' || ($data['kind'] === 'organisation' && trim($data['contact_name'] ?? '') === '')) {
            throw ValidationException::withMessages(['representatives' => trans('representatives.named_contact_required')]);
        }
        foreach (['email', 'login_email'] as $field) $data[$field] = empty($data[$field]) ? null : mb_strtolower(trim($data[$field]));
        // A person's login address is their own address, never an organisation mailbox.
        if ($data['kind'] === 'person' && $data['login_enabled'] && $data['email'] !== $data['login_email']) {
            throw ValidationException::withMessages(['login_email' => trans('representatives.personal_email_required')]);
        }
        if ($data['kind'] === 'organisation' && $data['login_enabled'] && $data['email'] === $data['login_email']) {
            throw ValidationException::withMessages(['login_email' => trans('representatives.personal_email_required')]);
        }
        return $data;
    }

    private function attributes(): array
    {
        $keys = ['kind', 'name', 'contact_name', 'email', 'login_email', 'mobile', 'relation_type_id', 'is_legal', 'login_enabled', 'valid_from', 'valid_until', 'state', 'revision'];
        $attributes = array_combine($keys, array_map(fn ($key) => trans('representatives.'.$key), $keys));
        $attributes['representatives'] = trans('representatives.title');
        foreach (self::RIGHTS as $right) $attributes['right_'.$right] = trans('representatives.'.$right);
        return $attributes;
    }

    /** Intake stays encrypted on the registration; it is not an authority source. */
    public function intake(Tenant $tenant, array $values): array
    {
        abort_unless($this->enabled($tenant), 503);
        Validator::make($values, ['representatives' => 'sometimes|array|max:20'], [], $this->attributes())->validate();
        $rows = [];
        $keys = [];
        foreach ($values['representatives'] ?? [] as $row) {
            if (! is_array($row)) throw ValidationException::withMessages(['representatives' => trans('representatives.invalid_fields')]);
            $data = $this->validate($tenant, $row, false);
            if (isset($data['client_key'])) {
                $key = strtolower($data['client_key']);
                if (isset($keys[$key])) throw ValidationException::withMessages(['representatives' => trans('billing_recipients.duplicate_client_key')]);
                $keys[$key] = true;
            }
            $rows[] = $data;
        }
        $this->requireLegal($values['birth_date'] ?? null, $rows);
        return $rows;
    }

    public function requireLegal(?string $birth, array $rows): void
    {
        if (! $birth) return;
        $today = now('Europe/Zurich')->toDateString();
        if (CarbonImmutable::parse($birth, 'Europe/Zurich')->addYearsNoOverflow(18)->toDateString() <= $today) return;
        foreach ($rows as $row) {
            if (($row['is_legal'] ?? false) && ($row['state'] ?? 'approved') === 'approved'
                && empty($row['revoked']) && (empty($row['valid_from']) || substr((string) $row['valid_from'], 0, 10) <= $today)
                && (empty($row['valid_until']) || substr((string) $row['valid_until'], 0, 10) >= $today)) return;
        }
        throw ValidationException::withMessages(['representatives' => trans('representatives.legal_required')]);
    }

    /** Login capabilities are never a billing-recipient nomination or an address source. */
    public function assertIntakeBilling(array $values, ?string $emailField): void
    {
        $validSource = in_array($emailField, ['email', 'mother_email', 'father_email'], true);
        $email = $validSource ? ($values[$emailField] ?? null) : null;
        $nameField = match ($emailField) { 'mother_email' => 'mother_name', 'father_email' => 'father_name', default => null };
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($nameField !== null && trim((string) ($values[$nameField] ?? '')) === '')) {
            throw ValidationException::withMessages(['billing_recipient_id' => trans('representatives.billing_nomination_required')]);
        }
    }

    /** Preserve legacy data, but never use it to bypass an explicit canonical replacement. */
    public function validateMember(Tenant $tenant, Member $member, array $values): void
    {
        if (! $this->enabled($tenant)) return;
        $rows = $member->exists ? MemberRepresentative::where('tenant_id', $tenant->id)->where('member_id', $member->id)->get()->toArray() : [];
        if ($rows) $this->requireLegal($values['birth_date'] ?? null, $rows);
        else $this->intake($tenant, $values);
    }

    public function saveRelation(Account $actor, Tenant $tenant, ?int $id, array $input): RepresentativeRelationType
    {
        abort_unless($this->enabled($tenant) && ! $actor->api_only && $actor->fresh()?->hasUnrestrictedBackofficeAccess($tenant), 403);
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        return $this->db()->transaction(function () use ($actor, $tenant, $id, $input) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->fresh()?->hasUnrestrictedBackofficeAccess($tenant), 403);
            $rules = ['code' => 'required|string|max:64|regex:/^[a-z][a-z0-9_]*$/D', 'name_de' => 'required|string|max:255',
                'name_en' => 'required|string|max:255', 'active' => 'required|boolean', 'revision' => 'required|integer|min:0'];
            if (array_diff(array_keys($input), array_keys($rules))) throw ValidationException::withMessages(['code' => trans('representatives.invalid_fields')]);
            $attributes = [];
            foreach (array_keys($rules) as $field) $attributes[$field] = trans('representatives.'.$field);
            $data = Validator::make($input, $rules, [], $attributes)->validate();
            $row = $id ? RepresentativeRelationType::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id) : new RepresentativeRelationType;
            abort_unless((int) ($row->revision ?? 0) === (int) $data['revision'], 409, trans('representatives.conflict'));
            abort_if(RepresentativeRelationType::where('tenant_id', $tenant->id)->where('code', $data['code'])
                ->when($id, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, trans('representatives.duplicate_code'));
            $before = $row->exists ? $row->getAttributes() : null;
            $row->forceFill(array_replace($data, ['tenant_id' => $tenant->id, 'revision' => $data['revision'] + 1]))->save();
            $this->db()->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'representative_relation_types', 'object_id' => $row->id,
                'before_value' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
                'after_value' => json_encode($row->getAttributes(), JSON_THROW_ON_ERROR)]);
            return $row;
        });
    }

    public function save(Account $actor, Tenant $tenant, Member $member, ?int $id, array $input, ?\Closure $reauthorize = null): MemberRepresentative
    {
        $this->authorize($actor, $tenant, $member);
        return $this->db()->transaction(function () use ($actor, $tenant, $member, $id, $input, $reauthorize) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if ($reauthorize) $reauthorize();
            $member = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($member->id);
            $this->authorize($actor, $tenant, $member);
            $data = $this->validate($tenant, $input, true);
            $row = $id ? MemberRepresentative::where('tenant_id', $tenant->id)->where('member_id', $member->id)->lockForUpdate()->findOrFail($id) : new MemberRepresentative;
            abort_unless((int) ($row->revision ?? 0) === (int) $data['revision'], 409, trans('representatives.conflict'));
            $before = $row->exists ? $row->getAttributes() : null;
            // Revocation is terminal for this grant, including its already-linked logins.
            if ($row->exists && $row->state === 'revoked' && $data['state'] !== 'revoked') abort(422, trans('representatives.revoked_terminal'));
            $all = MemberRepresentative::where('tenant_id', $tenant->id)->where('member_id', $member->id)
                ->when($id, fn ($q) => $q->where('id', '!=', $id))->get()->toArray();
            $this->requireLegal($member->birth_date?->toDateString(), [...$all, $data]);
            $contact = $row->exists ? CanonicalContact::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($row->contact_id) : new CanonicalContact;
            $fields = ['kind', 'name', 'contact_name', 'email', 'login_email', 'mobile'];
            $contact->forceFill(array_intersect_key($data, array_flip($fields)) + ['tenant_id' => $tenant->id]);
            $contact->revision = $row->exists ? $contact->revision + 1 : 1;
            $contact->save();
            $row->forceFill(array_diff_key($data, array_flip([...$fields, 'revision'])) + ['tenant_id' => $tenant->id,
                'member_id' => $member->id, 'contact_id' => $contact->id, 'revision' => $data['revision'] + 1,
                'approved_by' => $data['state'] === 'approved' ? $actor->id : null,
                'approved_at' => $data['state'] === 'approved' ? now() : null])->save();
            $this->audit($actor, $tenant, $row, $before, 'representative_saved');
            app(BexioContactSyncService::class)->rememberContact($actor, $tenant, (int) $contact->id);
            $this->cutoverAutomaticLinks($actor, $tenant, $member);
            $this->synchronizeExisting($tenant, [$data['login_email']]);
            return $row;
        });
    }

    /** Review transaction owns the approval; never called from public submission. */
    public function accept(Account $actor, Tenant $tenant, Registration $registration, Member $member): void
    {
        if (! $this->enabled($tenant)) return;
        if ($this->db()->transactionLevel() === 0) throw new \LogicException('Representatives require acceptance transaction');
        abort_unless((int) $registration->tenant_id === (int) $tenant->id && (int) $member->tenant_id === (int) $tenant->id, 403);
        abort_unless(app(RegistrationReviewService::class)->canReview($actor, $tenant, $registration), 403);
        $values = app(RegistrationDataService::class)->values($registration);
        $rows = $this->intake($tenant, $values);
        app(MemberBillingRecipientService::class)->validateIntake($tenant, $values, $rows);
        $map = $this->persistRows($actor, $tenant, $member, $rows, $registration);
        app(MemberBillingRecipientService::class)->acceptRegistration($actor, $tenant, $registration, $member, $values, $map);
    }

    /**
     * Office creation only; the caller nominates billing separately in the same transaction.
     * @return array<string, int> Intake UUID to persisted representative ID.
     */
    public function createForMember(Account $actor, Tenant $tenant, Member $member, array $normalizedRows): array
    {
        if ($this->db()->transactionLevel() === 0) throw new \LogicException('Representatives require member transaction');
        abort_unless((int) $member->tenant_id === (int) $tenant->id && $member->exists, 403);
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        $member = Member::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('archived_at')->lockForUpdate()->findOrFail($member->id);
        $this->authorize($actor, $tenant, $member);
        if ($normalizedRows === []) return [];
        $rows = $this->intake($tenant, ['representatives' => $normalizedRows]);
        $existing = MemberRepresentative::where('tenant_id', $tenant->id)->where('member_id', $member->id)->get()->toArray();
        $this->requireLegal($member->birth_date?->toDateString(), [...$existing, ...$rows]);
        return $this->persistRows($actor, $tenant, $member, $rows);
    }

    private function persistRows(Account $actor, Tenant $tenant, Member $member, array $rows, ?Registration $registration = null): array
    {
        $emails = [];
        $map = [];
        foreach ($rows as $data) {
            $contact = new CanonicalContact;
            $fields = ['kind', 'name', 'contact_name', 'email', 'login_email', 'mobile'];
            $contact->forceFill(array_intersect_key($data, array_flip($fields)) + ['tenant_id' => $tenant->id, 'revision' => 1])->save();
            $row = new MemberRepresentative;
            $row->forceFill(array_diff_key($data, array_flip([...$fields, 'client_key'])) + ['tenant_id' => $tenant->id, 'member_id' => $member->id,
                'contact_id' => $contact->id, 'state' => 'approved', 'revision' => 1, 'approved_by' => $actor->id,
                'approved_at' => now(), 'registration_id' => $registration?->id,
                'right_view' => true, 'right_schedule' => false, 'right_documents' => false, 'right_billing' => false, 'right_update' => false])->save();
            if (isset($data['client_key'])) $map[$data['client_key']] = (int) $row->id;
            $this->audit($actor, $tenant, $row, null, $registration ? 'registration_accepted' : 'member_representatives_created');
            $emails[] = $data['login_email'];
        }
        if ($rows) $this->cutoverAutomaticLinks($actor, $tenant, $member);
        $this->synchronizeExisting($tenant, $emails);
        return $map;
    }

    private function cutoverAutomaticLinks(Account $actor, Tenant $tenant, Member $member): void
    {
        $links = $this->db()->table('clubora.account_member_links')->where('tenant_id', $tenant->id)->where('member_id', $member->id)
            ->where('kind', 'parent')->where('source', 'verified_parent_login')->whereNull('reviewed_by')->lockForUpdate()->get();
        foreach ($links as $link) {
            $values = ['source' => 'canonical_representative_login', 'revision' => $link->revision + 1, 'updated_at' => now()];
            $this->db()->table('clubora.account_member_links')->where('id', $link->id)->update($values);
            $this->db()->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'account_member_links', 'object_id' => $link->id,
                'before_value' => json_encode(['source' => $link->source, 'revision' => $link->revision], JSON_THROW_ON_ERROR),
                'after_value' => json_encode(['source' => $values['source'], 'revision' => $values['revision'], 'operation' => 'representative_cutover'], JSON_THROW_ON_ERROR)]);
        }
    }

    private function synchronizeExisting(Tenant $tenant, array $emails): void
    {
        if (! app(ParentAccessService::class)->enabled()) return;
        $ids = $this->db()->table('clubora.account_parent_email_proofs')->whereIn('email', array_filter($emails))->pluck('account_id');
        foreach (Account::whereIn('id', $ids)->where('active', true)->where('api_only', false)->get() as $account) {
            app(ParentAccessService::class)->synchronize($account, $tenant);
        }
    }

    private function audit(Account $actor, Tenant $tenant, MemberRepresentative $row, ?array $before, string $operation): void
    {
        // Avoid copying contact PII to the general object log.
        $this->db()->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => 'member_representatives', 'object_id' => $row->id,
            'before_value' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'after_value' => json_encode($row->getAttributes() + ['operation' => $operation,
                'contact_revision' => (int) $row->contact()->value('revision')], JSON_THROW_ON_ERROR)]);
    }
}
