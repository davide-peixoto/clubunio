<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

/** One-time local nomination repair. Never invokes representative/login/sync workflows. */
final class LegacyBillingRecipientMigrationService
{
    private const MEMBER_FIELDS = ['id', 'tenant_id', 'first_name', 'last_name', 'company', 'birth_date', 'email',
        'mother_name', 'mother_email', 'mother_mobile', 'father_name', 'father_email', 'father_mobile',
        'billing_recipient_id', 'billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision', 'archived_at'];
    private const MAX_REPRESENTATIVES = 5000;

    private function db() { return DB::connection('clubunio'); }

    public function preview(Account $actor, Tenant $tenant, int $afterId = 0, int $limit = 100): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $afterId, $limit) {
            $this->scope($afterId, $limit);
            $actor = $this->authorize($actor, $tenant);
            $this->schema();
            return $this->plan($actor, $tenant, $afterId, $limit, false)['public'];
        });
    }

    public function apply(Account $actor, Tenant $tenant, string $planHash, int $afterId = 0, int $limit = 100): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $planHash, $afterId, $limit) {
            $this->scope($afterId, $limit);
            if (! preg_match('/^[a-f0-9]{64}$/D', $planHash)) $this->fail('apply_requires_hash');
            $this->authorize($actor, $tenant);
            $rights = $this->schema();
            return $this->db()->transaction(function () use ($actor, $tenant, $planHash, $afterId, $limit, $rights) {
                $this->db()->table('clubora.tenants')->where('id', $tenant->id)->lockForUpdate()->firstOrFail();
                $actor = $this->authorize($actor, $tenant, true);
                $plan = $this->plan($actor, $tenant, $afterId, $limit, true);
                if (! hash_equals($plan['public']['plan_hash'], $planHash)) $this->fail('plan_changed');
                $changed = 0; $recorded = 0;
                foreach ($plan['private'] as $row) {
                    if (in_array($row['public']['action'], ['already_migrated', 'ledger_review', 'conflict'], true)) continue;
                    $this->persist($actor, $tenant, $row, $rights);
                    $recorded++;
                    if ($row['public']['action'] !== 'review') $changed++;
                }
                $this->authorize($actor, $tenant, true);
                if ($plan['public']['evaluated_on'] !== now('Europe/Zurich')->toDateString()) $this->fail('plan_changed');
                return $plan['public'] + ['applied' => true, 'changed' => $changed, 'ledger_created' => $recorded];
            });
        });
    }

    private function authorize(Account $actor, Tenant $tenant, bool $lock = false): Account
    {
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403, trans('billing_recipients.migration.unauthorized'));
        $query = Account::whereKey($actor->id)->where('active', true)->where('api_only', false);
        if ($lock) $query->sharedLock();
        $fresh = $query->first();
        $membership = $this->db()->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)
            ->where('account_id', $actor->id)->whereIn('role', ModulePermissionService::FULL_BACKOFFICE_ROLES);
        if ($lock) $membership->sharedLock();
        abort_unless($fresh && ($membership->exists() || app(OwnerSupport::class)->allows($fresh, $tenant))
            && $this->db()->table('clubora.tenants')->where('id', $tenant->id)->exists(),
            403, trans('billing_recipients.migration.unauthorized'));
        // A fresh office membership or explicitly validated owner support capability is mandatory.
        app(ModulePermissionService::class)->authorize($fresh, $tenant, 'members', 'update');
        return $fresh;
    }

    private function schema(): array
    {
        $schema = $this->db()->getSchemaBuilder();
        $tables = [
            'members' => self::MEMBER_FIELDS,
            'billing_recipients' => ['id', 'tenant_id', 'active', 'email_field'],
            'representative_relation_types' => ['id', 'tenant_id', 'code', 'active'],
            'canonical_contacts' => ['id', 'tenant_id', 'kind', 'name', 'contact_name', 'email', 'login_email', 'mobile', 'revision', 'created_at', 'updated_at'],
            'member_representatives' => ['id', 'tenant_id', 'member_id', 'contact_id', 'relation_type_id', 'state', 'is_legal', 'login_enabled',
                'right_view', 'right_schedule', 'right_documents', 'right_billing', 'right_update', 'valid_from', 'valid_until',
                'approved_by', 'approved_at', 'revision', 'created_at', 'updated_at'],
            'representative_billing_migrations' => ['id', 'tenant_id', 'member_id', 'source_hash', 'state', 'reason',
                'selected_representative_id', 'actor_id', 'revision', 'created_at', 'updated_at'],
            'object_changes' => ['tenant_id', 'actor_id', 'object_type', 'object_id', 'before_value', 'after_value'],
        ];
        foreach ($tables as $table => $fields) {
            if (! $schema->hasTable('clubora.'.$table) || ! $schema->hasColumns('clubora.'.$table, $fields)) $this->fail('schema_unavailable');
        }
        return array_values(array_filter($schema->getColumnListing('clubora.member_representatives'), fn ($field) => str_starts_with($field, 'right_')));
    }

    private function scope(int $afterId, int $limit): void
    {
        Validator::make(['after' => $afterId, 'limit' => $limit], ['after' => 'required|integer|min:0', 'limit' => 'required|integer|min:1|max:100'],
            ['*' => trans('billing_recipients.migration.invalid_input')])->validate();
    }

    private function plan(Account $actor, Tenant $tenant, int $after, int $limit, bool $lock): array
    {
        $table = fn ($name) => $this->db()->table('clubora.'.$name)->where('tenant_id', $tenant->id);
        $read = function ($query, bool $update = false) use ($lock) {
            if ($lock) $update ? $query->lockForUpdate() : $query->sharedLock();
            return $query->get();
        };
        $members = $read($table('members')->where('id', '>', $after)->orderBy('id')->limit($limit + 1)->select(self::MEMBER_FIELDS), true);
        $more = $members->count() > $limit;
        $members = $members->take($limit);
        $ids = $members->pluck('id');
        $recipients = $read($table('billing_recipients')->whereIn('id', $members->pluck('billing_recipient_id')->filter()->unique())->orderBy('id'))->keyBy('id');
        $types = $read($table('representative_relation_types')->orderBy('id')->limit(self::MAX_REPRESENTATIVES + 1))->keyBy('id');
        if ($types->count() > self::MAX_REPRESENTATIVES) $this->fail('invalid_input');
        $representatives = $read($table('member_representatives')->whereIn('member_id', $ids)->orderBy('id')->limit(self::MAX_REPRESENTATIVES + 1));
        if ($representatives->count() > self::MAX_REPRESENTATIVES) $this->fail('invalid_input');
        $contacts = $read($table('canonical_contacts')->whereIn('id', $representatives->pluck('contact_id')->unique())->orderBy('id'))->keyBy('id');
        $ledgers = $read($table('representative_billing_migrations')->whereIn('member_id', $ids)->orderBy('member_id'))->keyBy('member_id');
        $rows = []; $private = []; $fingerprints = [];
        $counts = array_fill_keys(['self', 'reuse', 'copy', 'review', 'already_migrated', 'ledger_review', 'conflict'], 0);
        $today = now('Europe/Zurich')->toDateString();
        foreach ($members as $member) {
            $reps = $representatives->where('member_id', $member->id)->values();
            $recipient = $recipients->get($member->billing_recipient_id);
            $ledger = $ledgers->get($member->id);
            $decision = $this->decision($member, $recipient, $types, $reps, $contacts, $today);
            $sourceMember = clone $member;
            $sourceReps = $reps;
            if ($ledger?->state === 'migrated') {
                // Reconstruct only this migration's own expected changes, not arbitrary edits.
                $sourceMember->billing_recipient_mode = 'legacy';
                $sourceMember->billing_representative_id = null;
                $sourceMember->billing_recipient_revision = (int) $sourceMember->billing_recipient_revision - 1;
                if (str_starts_with($ledger->reason, 'copy_')) $sourceReps = $sourceReps->where('id', '!=', $ledger->selected_representative_id)->values();
            }
            $sourceHash = $this->sourceHash($sourceMember, $recipient, $types, $sourceReps, $contacts);
            $original = $decision;
            if ($ledger) {
                if (! hash_equals($ledger->source_hash, $sourceHash)) $decision = $this->review('ledger_source_changed', 'conflict');
                elseif ($ledger->state === 'migrated' && ! $this->canonicalMatches($member, $ledger, $recipient, $types, $reps, $contacts, $today)) {
                    $decision = $this->review('ledger_canonical_changed', 'conflict');
                } else {
                    $decision = ['action' => $ledger->state === 'migrated' ? 'already_migrated' : 'ledger_review', 'reason' => $ledger->reason,
                        'representative_id' => $ledger->selected_representative_id ? (int) $ledger->selected_representative_id : null];
                    $original = ['action' => $ledger->state === 'review' ? 'review' : (str_starts_with($ledger->reason, 'copy_') ? 'copy' : (str_starts_with($ledger->reason, 'reuse_') ? 'reuse' : 'self')),
                        'reason' => $ledger->reason, 'representative_id' => str_starts_with($ledger->reason, 'reuse_') ? (int) $ledger->selected_representative_id : null];
                }
            }
            if ($decision['action'] === 'conflict') $original = $decision;
            $public = ['member_id' => (int) $member->id, 'action' => $decision['action'], 'reason' => $decision['reason'],
                'reason_label' => trans('billing_recipients.migration.reason.'.$decision['reason']),
                'selected_representative_id' => $decision['representative_id'] ?? null, 'source_hash' => $sourceHash];
            $rows[] = $public; $counts[$public['action']]++;
            $private[] = ['public' => $public, 'member' => $member, 'decision' => $decision];
            $fingerprints[] = ['member_id' => (int) $member->id, 'source_hash' => $sourceHash,
                'action' => $original['action'], 'reason' => $original['reason'], 'representative_id' => $original['representative_id'] ?? null];
        }
        $public = ['version' => 1, 'tenant_id' => (int) $tenant->id, 'actor_id' => (int) $actor->id,
            'scope' => ['after_id' => $after, 'limit' => $limit], 'evaluated_on' => $today, 'counts' => $counts,
            'rows' => $rows, 'next_after_id' => $rows ? end($rows)['member_id'] : null, 'has_more' => $more];
        $public['plan_hash'] = $this->hash(['version' => 1, 'tenant_id' => (int) $tenant->id, 'actor_id' => (int) $actor->id,
            'scope' => $public['scope'], 'evaluated_on' => $today, 'rows' => $fingerprints, 'has_more' => $more]);
        return ['public' => $public, 'private' => $private];
    }

    private function decision(object $member, ?object $recipient, Collection $types, Collection $reps, Collection $contacts, string $today): array
    {
        if ($member->archived_at !== null) return $this->review('archived_member');
        if ($member->billing_recipient_mode !== 'legacy') return $this->review('already_canonical');
        if ($member->billing_representative_id !== null || (int) $member->billing_recipient_revision < 1) return $this->review('inconsistent_selection');
        if (! $recipient || ! $recipient->active) return $this->review('missing_billing_recipient');
        $field = $recipient->email_field;
        if (! in_array($field, ['email', 'mother_email', 'father_email'], true)) return $this->review('invalid_email_field');
        $name = $field === 'email' ? trim($member->company ?: $member->first_name.' '.$member->last_name) : trim((string) $member->{str_replace('_email', '_name', $field)});
        if (! $this->validName($name)) return $this->review('missing_name');
        $email = $this->email($member->$field);
        if ($email === null) return $this->review('invalid_email');
        if ($field === 'email') {
            $birth = (string) $member->birth_date;
            if ($birth === '' && trim((string) $member->company) !== '') return ['action' => 'self', 'reason' => 'self', 'representative_id' => null];
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
            if (! $date || $date->format('Y-m-d') !== $birth || $birth > $today) return $this->review('invalid_birth_date');
            if (CarbonImmutable::parse($birth, 'Europe/Zurich')->addYearsNoOverflow(18)->toDateString() > $today) return $this->review('minor_self');
            return ['action' => 'self', 'reason' => 'self', 'representative_id' => null];
        }
        $role = str_replace('_email', '', $field);
        $otherName = $member->{($role === 'mother' ? 'father' : 'mother').'_name'};
        if (trim((string) $otherName) !== '' && $this->name($otherName) === $this->name($name)) return $this->review('ambiguous_legacy_parents');
        $matchingTypes = $types->filter(fn ($type) => $type->code === $role && $type->active);
        if ($matchingTypes->count() !== 1) return $this->review($matchingTypes->isEmpty() ? 'missing_relation_type' : 'ambiguous_relation_type');
        $type = $matchingTypes->sole();
        $sameRole = collect();
        foreach ($reps as $rep) {
            $contact = $contacts->get($rep->contact_id); $relation = $types->get($rep->relation_type_id);
            if (! $contact || ! $relation) return $this->review('invalid_representative_reference');
            $sameIdentity = $this->name($contact->name) === $this->name($name) && $this->email($contact->email) === $email;
            if ($relation->code === $role) $sameRole->push($rep);
            elseif ($sameIdentity) return $this->review('relation_conflict');
        }
        if ($sameRole->count() > 1) return $this->review('ambiguous_representatives');
        if ($sameRole->isNotEmpty()) {
            $rep = $sameRole->sole(); $contact = $contacts->get($rep->contact_id);
            if (! $this->current($rep, $contact, $types->get($rep->relation_type_id), $today)
                || $contact->kind !== 'person' || $this->name($contact->name) !== $this->name($name) || $this->email($contact->email) !== $email) {
                return $this->review('representative_conflict');
            }
            return ['action' => 'reuse', 'reason' => 'reuse_'.$role, 'representative_id' => (int) $rep->id];
        }
        $mobile = trim((string) $member->{$role.'_mobile'});
        if (mb_strlen($mobile) > 50 || preg_match('/[\x00-\x1f\x7f]/', $mobile)) return $this->review('invalid_mobile');
        return ['action' => 'copy', 'reason' => 'copy_'.$role, 'representative_id' => null,
            'contact' => ['kind' => 'person', 'name' => $name, 'contact_name' => null, 'email' => $email, 'login_email' => null, 'mobile' => $mobile ?: null],
            'relation_type_id' => (int) $type->id];
    }

    private function current(object $rep, ?object $contact, ?object $type, string $today): bool
    {
        return $contact && $type && $type->active && $rep->is_legal && $rep->state === 'approved' && $rep->approved_by !== null && $rep->approved_at !== null
            && ($rep->valid_from === null || $rep->valid_from <= $today) && ($rep->valid_until === null || $rep->valid_until >= $today)
            && $this->validName((string) $contact->name) && $this->email($contact->email) !== null;
    }

    private function canonicalMatches(object $member, object $ledger, ?object $recipient, Collection $types, Collection $reps, Collection $contacts, string $today): bool
    {
        if ($ledger->reason === 'self') return $member->billing_recipient_mode === 'self' && $member->billing_representative_id === null;
        if ($member->billing_recipient_mode !== 'representative' || (int) $member->billing_representative_id !== (int) $ledger->selected_representative_id) return false;
        $rep = $reps->firstWhere('id', $ledger->selected_representative_id);
        $contact = $rep ? $contacts->get($rep->contact_id) : null;
        $type = $rep ? $types->get($rep->relation_type_id) : null;
        if (! $rep || ! $this->current($rep, $contact, $type, $today)) return false;
        if (str_starts_with($ledger->reason, 'reuse_')) return true;
        $role = substr($ledger->reason, 5);
        if (! in_array($role, ['mother', 'father'], true) || $type->code !== $role || (int) $rep->revision !== 1
            || (int) $contact->revision !== 1 || $contact->kind !== 'person' || $contact->login_email !== null || $contact->contact_name !== null
            || $rep->login_enabled || $rep->valid_from !== null || $rep->valid_until !== null || (int) $rep->approved_by !== (int) $ledger->actor_id
            || $contact->name !== trim((string) $member->{$role.'_name'}) || $contact->email !== $this->email($member->{$role.'_email'})
            || ($contact->mobile ?: null) !== (trim((string) $member->{$role.'_mobile'}) ?: null)) return false;
        foreach (get_object_vars($rep) as $field => $value) if (str_starts_with($field, 'right_') && $value) return false;
        return CarbonImmutable::parse($rep->approved_at)->equalTo(CarbonImmutable::parse($ledger->created_at));
    }

    private function sourceHash(object $member, ?object $recipient, Collection $types, Collection $reps, Collection $contacts): string
    {
        $parents = $types->filter(fn ($type) => in_array($type->code, ['mother', 'father'], true))->values()->all();
        return $this->hash(['member' => (array) $member, 'recipient' => $recipient,
            'parent_types' => $parents, 'representatives' => $reps->map(fn ($rep) => ['rep' => $rep,
                'contact' => $contacts->get($rep->contact_id), 'type' => $types->get($rep->relation_type_id)])->values()->all()]);
    }

    private function persist(Account $actor, Tenant $tenant, array $row, array $rights): void
    {
        $member = $row['member']; $decision = $row['decision']; $action = $row['public']['action'];
        $now = now()->toIso8601String();
        $selected = $decision['representative_id'] ?? null; $contactId = null;
        if ($action === 'copy') {
            $contactId = $this->db()->table('clubora.canonical_contacts')->insertGetId($decision['contact']
                + ['tenant_id' => $tenant->id, 'revision' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $selected = $this->db()->table('clubora.member_representatives')->insertGetId(array_fill_keys($rights, false)
                + ['tenant_id' => $tenant->id, 'member_id' => $member->id, 'contact_id' => $contactId, 'relation_type_id' => $decision['relation_type_id'],
                    'is_legal' => true, 'login_enabled' => false, 'state' => 'approved', 'valid_from' => null, 'valid_until' => null,
                    'approved_by' => $actor->id, 'approved_at' => $now, 'revision' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        if ($action !== 'review') {
            $updated = $this->db()->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $member->id)
                ->where('billing_recipient_mode', 'legacy')->whereNull('billing_representative_id')->where('billing_recipient_revision', $member->billing_recipient_revision)
                ->update(['billing_recipient_mode' => $action === 'self' ? 'self' : 'representative', 'billing_representative_id' => $selected,
                    'billing_recipient_revision' => (int) $member->billing_recipient_revision + 1]);
            if ($updated !== 1) $this->fail('plan_changed');
        }
        $ledger = $this->db()->table('clubora.representative_billing_migrations')->insertGetId([
            'tenant_id' => $tenant->id, 'member_id' => $member->id, 'source_hash' => $row['public']['source_hash'],
            'state' => $action === 'review' ? 'review' : 'migrated', 'reason' => $decision['reason'],
            'selected_representative_id' => $selected, 'actor_id' => $actor->id, 'revision' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit($actor, $tenant, 'representative_billing_migrations', $ledger, ['member_id' => (int) $member->id,
            'state' => $action === 'review' ? 'review' : 'migrated', 'reason' => $decision['reason'], 'selected_representative_id' => $selected, 'revision' => 1]);
        if ($action !== 'review') $this->audit($actor, $tenant, 'members', (int) $member->id,
            ['billing_recipient_mode' => $action === 'self' ? 'self' : 'representative', 'billing_representative_id' => $selected,
                'billing_recipient_revision' => (int) $member->billing_recipient_revision + 1, 'migration_id' => $ledger],
            ['billing_recipient_mode' => $member->billing_recipient_mode, 'billing_representative_id' => $member->billing_representative_id,
                'billing_recipient_revision' => (int) $member->billing_recipient_revision]);
        if ($contactId) {
            $this->audit($actor, $tenant, 'canonical_contacts', $contactId, ['revision' => 1, 'migration_id' => $ledger]);
            $this->audit($actor, $tenant, 'member_representatives', $selected, ['member_id' => (int) $member->id,
                'contact_id' => $contactId, 'state' => 'approved', 'is_legal' => true, 'login_enabled' => false,
                'rights' => array_fill_keys($rights, false), 'revision' => 1, 'migration_id' => $ledger]);
        }
    }

    private function audit(Account $actor, Tenant $tenant, string $type, int $id, array $after, ?array $before = null): void
    {
        $this->db()->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => $type, 'object_id' => $id, 'before_value' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_value' => json_encode(['operation' => 'legacy_billing_recipient_migration'] + $after, JSON_THROW_ON_ERROR)]);
    }

    private function review(string $reason, string $action = 'review'): array { return ['action' => $action, 'reason' => $reason, 'representative_id' => null]; }
    private function email(mixed $value): ?string { $email = mb_strtolower(trim((string) $value)); return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null; }
    private function name(mixed $value): string { return mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $value))); }
    private function validName(string $value): bool { return $value !== '' && mb_strlen($value) <= 255 && ! preg_match('/[\x00-\x1f\x7f]/', $value); }

    private function hash(mixed $value): string
    {
        $normalize = function ($item) use (&$normalize) {
            if (is_object($item)) $item = get_object_vars($item);
            if (! is_array($item)) return $item;
            if (! array_is_list($item)) ksort($item);
            return array_map($normalize, $item);
        };
        $key = (string) config('app.key');
        if (trim($key) === '') $this->fail('schema_unavailable');
        return hash_hmac('sha256', json_encode($normalize($value), JSON_THROW_ON_ERROR), $key);
    }

    private function fail(string $key): never { throw ValidationException::withMessages(['billing_migration' => trans('billing_recipients.migration.'.$key)]); }
}
