<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Durable member writes; a timed-out POST is only reconciled, never repeated. */
class BexioContactSyncService
{
    private const LEGACY_FIELDS = ['company', 'first_name', 'last_name', 'street', 'house_number', 'postal_code', 'city',
        'country_id', 'email', 'mother_email', 'father_email', 'billing_recipient_id', 'phone_private',
        'phone_business', 'mobile', 'website'];

    public const FIELDS = [...self::LEGACY_FIELDS, 'billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision', 'birth_date', 'archived_at'];

    public function operations()
    {
        return DB::connection('clubunio')->table('clubora.bexio_contact_operations');
    }

    public function enabled(Tenant $tenant): bool
    {
        if (! config('clubunio-bexio-contacts.enabled') || $tenant->fresh()?->accounting_provider !== AccountingProvider::BEXIO) {
            return false;
        }
        foreach (['BEXIO_ACTIVE', 'BEXIO_AKTIV', 'BEXIO_ENABLED'] as $key) {
            $row = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', $key)->first();
            if ($row) {
                return in_array(mb_strtolower(trim(Crypt::decryptString($row->encrypted_value))), ['1', 'ja', 'yes', 'true', 'on', 'aktiv'], true);
            }
        }

        return false;
    }

    public function projection(Member $member): string
    {
        if (app(BexioBillingRecipientService::class)->canonicalEnabled($member)) {
            $current = $member->exists ? Member::where('tenant_id', $member->tenant_id)->findOrFail($member->id) : $member;

            return hash('sha256', json_encode([$current->only(self::FIELDS),
                app(BexioBillingRecipientService::class)->deliveryVersion($current), $current->country?->code], JSON_THROW_ON_ERROR));
        }

        return hash('sha256', json_encode([$member->only(self::LEGACY_FIELDS), $member->billingRecipient?->email_field,
            $member->country?->code], JSON_THROW_ON_ERROR));
    }

    public function remember(Account $actor, Tenant $tenant, Member $member, ?array $before): ?int
    {
        try {
            $enabled = $this->enabled($tenant);
        } catch (DecryptException) {
            $enabled = $tenant->fresh()?->accounting_provider === AccountingProvider::BEXIO;
        }
        if (! $enabled) {
            return null;
        }
        abort_unless((int) $member->tenant_id === (int) $tenant->id, 403);
        $fields = app(BexioBillingRecipientService::class)->canonicalEnabled($member) ? self::FIELDS : self::LEGACY_FIELDS;
        if ($before !== null && ! array_filter($fields, fn ($field) => $this->mutationValue($field, $before[$field] ?? null) !== $this->mutationValue($field, $member->$field))) {
            return null;
        }

        return app(SyncWorkService::class)->remember($actor, $tenant, 'member_contact', $member->id,
            ['projection' => $this->projection($member->fresh()), 'mutation' => (string) Str::uuid()]);
    }

    private function mutationValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($field === 'birth_date') {
            return CarbonImmutable::parse($value)->toDateString();
        }
        if ($field === 'archived_at') {
            return CarbonImmutable::parse($value)->toISOString();
        }

        return (string) $value;
    }

    /** Parent calls after a selected representative/contact mutation, within its transaction. */
    public function rememberRecipient(Account $actor, Tenant $tenant, int $representativeId): array
    {
        return $this->rememberNominatedMembers($actor, $tenant, $representativeId,
            fn ($query) => $query->where('billing_representative_id', $representativeId));
    }

    /** Shared-contact hook: include every current nomination, not merely the edited representative row. */
    public function rememberContact(Account $actor, Tenant $tenant, int $contactId): array
    {
        return $this->rememberNominatedMembers($actor, $tenant, $contactId,
            fn ($query) => $query->whereExists(fn ($rep) => $rep->selectRaw('1')->from('clubora.member_representatives as billing_rep')
                ->whereColumn('billing_rep.id', 'clubora.members.billing_representative_id')
                ->whereColumn('billing_rep.member_id', 'clubora.members.id')
                ->whereColumn('billing_rep.tenant_id', 'clubora.members.tenant_id')
                ->where('billing_rep.tenant_id', $tenant->id)->where('billing_rep.contact_id', $contactId)));
    }

    private function rememberNominatedMembers(Account $actor, Tenant $tenant, int $sourceId, \Closure $scope): array
    {
        $memberScope = (new Member)->forceFill(['tenant_id' => $tenant->id]);
        if (! app(BexioBillingRecipientService::class)->canonicalEnabled($memberScope) || ! config('clubunio-bexio-contacts.enabled')) {
            return [];
        }
        abort_if($sourceId < 1, 422);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $scope) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $query = Member::where('tenant_id', $tenant->id)->whereNull('archived_at')->where('billing_recipient_mode', 'representative');
            $scope($query);
            $members = $query->orderBy('id')->limit(501)->lockForUpdate()->get();
            abort_if($members->count() > 500, 422);
            $work = [];
            foreach ($members as $member) {
                if ($id = $this->remember($actor, $tenant, $member, null)) {
                    $work[] = $id;
                }
            }

            return $work;
        });
    }

    public function assertReady(Member $member): void
    {
        if (Schema::connection('clubunio')->hasTable('clubora.sync_work_items')
            && app(SyncWorkService::class)->table()->where('tenant_id', $member->tenant_id)
                ->where('operation', 'member_contact')->where('object_id', $member->id)
                ->whereIn('state', ['pending', 'running', 'attention'])->exists()) {
            throw ValidationException::withMessages(['contact_id' => trans('bexio_contacts.blocked')]);
        }
    }

    public function request(Account $actor, Tenant $tenant, int $memberId): int
    {
        app(SyncWorkService::class)->authorize($actor, $tenant);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'members', 'view');

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $memberId) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $member = Member::where('tenant_id', $tenant->id)->whereNull('archived_at')->lockForUpdate()->findOrFail($memberId);
            $work = app(SyncWorkService::class)->table();
            $previous = $work->where('tenant_id', $tenant->id)->where('operation', 'member_contact')
                ->where('object_id', $memberId)->whereIn('state', ['pending', 'running', 'attention'])->lockForUpdate()->get();
            foreach ($previous as $row) {
                $op = $this->operations()->where('tenant_id', $tenant->id)->where('work_item_id', $row->id)->lockForUpdate()->first();
                // Never discard a leased job or a write whose external outcome is uncertain.
                abort_if($row->state === 'running' || ($op && ! in_array($op->state, ['prepared', 'superseded'], true)), 409);
                if ($op) {
                    $this->operations()->where('id', $op->id)->update(['state' => 'superseded', 'updated_at' => now()]);
                }
                app(SyncWorkService::class)->table()->where('id', $row->id)->where('tenant_id', $tenant->id)
                    ->update(['state' => 'closed', 'revision' => $row->revision + 1, 'updated_at' => now()]);
                DB::connection('clubunio')->table('clubora.sync_work_events')->insert([
                    'work_item_id' => $row->id, 'actor_id' => $actor->id, 'event' => 'superseded',
                ]);
            }
            $id = $this->remember($actor, $tenant, $member, null);
            if (! $id) {
                throw ValidationException::withMessages(['contact_id' => trans('bexio_contacts.inactive')]);
            }

            return $id;
        });
    }

    public function process(Account $actor, Tenant $tenant, object $work, array $input): bool
    {
        $permissions = app(ModulePermissionService::class);
        abort_unless($actor->fresh()?->active && ($permissions->allows($actor, $tenant, 'members', 'update')
            || $permissions->allows($actor, $tenant, 'members', 'create')
            || $permissions->allows($actor, $tenant, 'registrations', 'approve')), 403);
        abort_unless((int) $work->tenant_id === (int) $tenant->id && $work->operation === 'member_contact', 403);
        abort_unless($this->enabled($tenant), 409);
        $hash = app(BexioSandboxFixtureService::class)->optionalConnectionHash($tenant);
        abort_unless($hash && $work->connection_hash && hash_equals($work->connection_hash, $hash), 409);
        $member = Member::where('tenant_id', $tenant->id)->whereNull('archived_at')->findOrFail($work->object_id);
        $earlier = app(SyncWorkService::class)->table()->where('tenant_id', $tenant->id)->where('operation', 'member_contact')
            ->where('object_id', $member->id)->where('id', '<', $work->id)->whereIn('state', ['pending', 'running', 'attention'])->exists();
        abort_if($earlier, 409);
        $op = $this->operations()->where('tenant_id', $tenant->id)->where('work_item_id', $work->id)->first();
        if ($op && in_array($op->state, ['accepted', 'superseded'], true)) {
            return true;
        }
        if ($op && in_array($op->state, ['writing', 'uncertain'], true)) {
            return $this->reconcile($tenant, $member, $op);
        }
        if (! hash_equals((string) ($input['projection'] ?? ''), $this->projection($member))) {
            if ($op) {
                $this->operations()->where('id', $op->id)->update(['state' => 'superseded', 'updated_at' => now()]);
            }

            return true; // A newer member mutation has its own durable work item.
        }
        $client = app(BexioContactClient::class);
        if (! $op) {
            $owned = app(BexioContactPayload::class)->build($tenant, $member);
            $stored = $member->bexio_contact_id;
            abort_if($stored !== null && $stored !== '' && $stored !== 0 && ! preg_match('/^[1-9][0-9]{0,9}$/D', (string) $stored), 422);
            $remote = $stored ? $client->get($tenant, (int) $stored) : null;
            $remote ??= $client->findByNumber($tenant, (string) $owned['nr']);
            if ($remote) {
                abort_unless(self::number($remote['nr'] ?? '') === self::number($owned['nr']), 409);
                foreach (['user_id', 'owner_id'] as $key) {
                    if (isset($remote[$key])) {
                        $owned[$key] = $remote[$key];
                    }
                }
            }
            $preserve = ['contact_group_ids', 'contact_branch_ids', 'salutation_id', 'salutation_form', 'title_id',
                'birthday', 'language_id', 'remarks', 'mail_second', 'address_addition', 'fax', 'skype_name'];
            $fields = array_replace(array_intersect_key($remote ?? [], array_flip($preserve)), $owned);
            if (! $remote) {
                $fields['remarks'] = 'clubunio-member:'.bin2hex(random_bytes(24));
            }
            $state = ['fields' => $fields, 'owned' => array_keys($owned), 'create' => ! $remote];
            $id = $this->operations()->insertGetId(['tenant_id' => $tenant->id, 'member_id' => $member->id,
                'work_item_id' => $work->id, 'connection_hash' => $hash, 'projection_hash' => $input['projection'],
                'remote_id' => $remote['id'] ?? null, 'original_contact_id' => $stored ?: null,
                'payload_encrypted' => Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR))]);
            $op = $this->operations()->find($id);
            if ($remote && $this->matches($state, $remote)) {
                return $this->complete($tenant, $member, $op, $remote);
            }
        }
        abort_unless(config('clubunio-bexio-contacts.allow_writes'), 503);
        // Publish write intent under the member/tenant lock, then release all DB locks before HTTP.
        $ready = DB::connection('clubunio')->transaction(function () use ($tenant, $member, $op, $hash) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $current = Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($member->id);
            abort_if($current->archived_at, 409);
            abort_unless(hash_equals($hash, app(BexioSandboxFixtureService::class)->optionalConnectionHash($tenant) ?? ''), 409);
            if (! hash_equals($op->projection_hash, $this->projection($current))) {
                $this->operations()->where('id', $op->id)->update(['state' => 'superseded', 'updated_at' => now()]);

                return false;
            }
            abort_unless($this->operations()->where('id', $op->id)->where('state', 'prepared')
                ->update(['state' => 'writing', 'updated_at' => now()]) === 1, 409);

            return true;
        });
        if (! $ready) {
            return true;
        }
        $state = json_decode(Crypt::decryptString($op->payload_encrypted), true, 512, JSON_THROW_ON_ERROR);
        try {
            $result = $op->remote_id ? $client->update($tenant, (int) $op->remote_id, $state['fields']) : $client->create($tenant, $state['fields']);
            $id = $result['id'] ?? null;
            abort_unless(preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) && (! $op->remote_id || (int) $id === (int) $op->remote_id), 502);
            $this->operations()->where('id', $op->id)->update(['remote_id' => $id, 'updated_at' => now()]);
            $remote = $client->get($tenant, (int) $id);
            abort_unless($remote && $this->matches($state, $remote), 409);

            return $this->complete($tenant, $member, $op, $remote);
        } catch (\Throwable $error) {
            $this->operations()->where('id', $op->id)->update(['state' => 'uncertain', 'updated_at' => now()]);
            throw $error;
        }
    }

    private function reconcile(Tenant $tenant, Member $member, object $op): bool
    {
        $state = json_decode(Crypt::decryptString($op->payload_encrypted), true, 512, JSON_THROW_ON_ERROR);
        $client = app(BexioContactClient::class);
        $remote = $op->remote_id ? $client->get($tenant, (int) $op->remote_id) : $client->findByNumber($tenant, (string) $state['fields']['nr']);
        abort_unless($remote && $this->matches($state, $remote), 409);

        return $this->complete($tenant, $member, $op, $remote);
    }

    private function matches(array $state, array $remote): bool
    {
        if ($state['create'] && ($remote['remarks'] ?? '') !== $state['fields']['remarks']) {
            return false;
        }
        foreach ($state['owned'] as $key) {
            $expected = $state['fields'][$key] ?? null;
            $actual = $remote[$key] ?? null;
            if ($key === 'nr' ? self::number($expected) !== self::number($actual) : trim((string) $expected) !== trim((string) $actual)) {
                return false;
            }
        }

        return true;
    }

    private static function number(mixed $number): string
    {
        return ltrim(trim((string) $number), '0');
    }

    private function complete(Tenant $tenant, Member $member, object $op, array $remote): bool
    {
        return DB::connection('clubunio')->transaction(function () use ($tenant, $member, $op, $remote) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals($op->connection_hash, app(BexioSandboxFixtureService::class)->optionalConnectionHash($tenant) ?? ''), 409);
            $current = Member::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($member->id);
            abort_if($current->archived_at, 409);
            abort_unless(in_array((string) $current->bexio_contact_id, ['', (string) $op->original_contact_id, (string) $remote['id']], true), 409);
            DB::connection('clubunio')->table($current->getTable())->where('tenant_id', $tenant->id)->where('id', $current->id)
                ->update(['bexio_contact_id' => $remote['id']]);
            $this->operations()->where('tenant_id', $tenant->id)->where('id', $op->id)
                ->update(['state' => 'accepted', 'remote_id' => $remote['id'], 'updated_at' => now()]);

            return true;
        });
    }

    public function runOne(): bool
    {
        if (! config('clubunio-bexio-contacts.automatic') || ! config('clubunio-bexio-contacts.allow_writes')) {
            return false;
        }
        $row = app(SyncWorkService::class)->table()->where('operation', 'member_contact')->where('state', 'pending')->orderBy('id')->first();
        if (! $row) {
            return false;
        }
        try {
            $tenant = Tenant::findOrFail($row->tenant_id);
            $actor = Account::findOrFail($row->created_by);
            app(SyncWorkService::class)->runContact($actor, $tenant, $row->id);
        } catch (\Throwable) {
            // SyncWorkService records only the stable, non-personal error classification.
            app(SyncWorkService::class)->table()->where('id', $row->id)->where('tenant_id', $row->tenant_id)->where('state', 'pending')
                ->update(['state' => 'attention', 'error_code' => 'operation_failed', 'revision' => DB::connection('clubunio')->raw('revision + 1'), 'updated_at' => now()]);
        }

        return true;
    }
}
