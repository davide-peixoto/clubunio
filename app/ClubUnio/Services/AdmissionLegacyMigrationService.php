<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Registration, RegistrationStatus, Tenant};
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Validation\ValidationException;

/** Explicit, reviewed local backfill only. No acceptance, notifications or provider work. */
final class AdmissionLegacyMigrationService
{
    private const VERSION = 1;
    private const PROVENANCE = 'admission_legacy_migration';
    private const OPEN = ['submitted', 'review', 'trial', 'pool'];

    private function db() { return DB::connection('clubunio'); }

    public function plan(Account $actor, Tenant $tenant): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant) {
            $this->authorize($actor, $tenant);
            return $this->describe($actor, $tenant, $this->snapshot($tenant));
        });
    }

    /** Pass the entire unmodified dry plan, not just a count or a list of IDs. */
    public function apply(Account $actor, Tenant $tenant, array $dryPlan): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function () use ($actor, $tenant, $dryPlan) {
            $this->authorize($actor, $tenant);
            if (! is_array($dryPlan['rows'] ?? null)) $this->fail('invalid_fields');
            return $this->db()->transaction(function () use ($actor, $tenant, $dryPlan) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $actor = $this->authorize($actor, $tenant, true);
                $snapshot = $this->snapshot($tenant, true);
                $current = $this->describe($actor, $tenant, $snapshot);
                $reviewed = $current;
                if (! $this->same($current, $dryPlan)) {
                    // Only undo our own pristine inserts in memory to validate an exact replay.
                    $reviewed = $this->describe($actor, $tenant, $this->beforeOwnInserts($snapshot, $dryPlan));
                    if (! $this->same($reviewed, $dryPlan)) $this->fail('stale');
                }
                if (! $reviewed['policy_enabled']) {
                    throw ValidationException::withMessages(['process' => trans('registration_process.not_configured')]);
                }
                $changed = 0;
                foreach ($reviewed['rows'] as $row) {
                    if ($row['action'] !== 'enroll' || $this->process($snapshot, $row['registration_id'])) continue;
                    $raw = collect($snapshot['registrations'])->firstWhere('id', $row['registration_id']);
                    $registration = (new Registration)->newFromBuilder($raw);
                    $status = collect($snapshot['registration_statuses'])->firstWhere('id', $registration->status_id);
                    // Never use the unscoped belongsTo lookup in track(), including for bad legacy FKs.
                    $registration->setRelation('status', (new RegistrationStatus)->newFromBuilder($status));
                    request()->attributes->remove(RegistrationProcessService::class.'.enabled.'.$tenant->id);
                    request()->attributes->remove(RegistrationProcessService::class.'.installed');
                    $process = app(RegistrationProcessService::class)->track($tenant, $registration);
                    if (! $process || ! $process->wasRecentlyCreated) $this->fail('stale');
                    $stored = (array) $this->db()->table('clubora.registration_processes')->where('tenant_id', $tenant->id)->where('id', $process->id)->first();
                    $details = ['provenance' => ['service' => self::PROVENANCE, 'version' => self::VERSION,
                        'plan_fingerprint' => $reviewed['plan_fingerprint'], 'input_fingerprint' => $reviewed['input_fingerprint'],
                        'source_fingerprint' => $this->hash($raw), 'process_fingerprint' => $this->hash($stored)],
                        'state' => $process->only(['stage', 'license_state', 'applicant_consent', 'member_id', 'season_id'])
                            + ['team_season_id' => $registration->team_season_id, 'technical_lead_member_id' => $registration->technical_lead_member_id]];
                    $this->db()->table('clubora.registration_process_events')->insert(['tenant_id' => $tenant->id,
                        'process_id' => $process->id, 'actor_id' => $actor->id, 'operation' => 'start', 'process_revision' => $process->revision,
                        'details_encrypted' => Crypt::encryptString(json_encode($details, JSON_THROW_ON_ERROR))]);
                    $this->db()->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                        'object_type' => 'registration_processes', 'object_id' => $process->id,
                        'after_value' => json_encode(['registration_id' => $registration->id, 'operation' => 'start', 'revision' => $process->revision,
                            'provenance' => self::PROVENANCE, 'plan_fingerprint' => $reviewed['plan_fingerprint']], JSON_THROW_ON_ERROR)]);
                    $changed++;
                }
                $this->authorize($actor, $tenant, true);
                return $reviewed + ['applied' => true, 'changed' => $changed, 'events_created' => $changed, 'audit_created' => $changed];
            });
        });
    }

    private function authorize(Account $actor, Tenant $tenant, bool $lock = false): Account
    {
        abort_if(request()->attributes->get('clubunio_impersonation') !== null
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        $query = Account::whereKey($actor->id)->where('active', true)->where('api_only', false);
        if ($lock) $query->sharedLock();
        $fresh = $query->first();
        $membership = $this->db()->table('clubora.tenant_accounts')->where('tenant_id', $tenant->id)
            ->where('account_id', $actor->id)->whereIn('role', ModulePermissionService::FULL_BACKOFFICE_ROLES);
        if ($lock) $membership->sharedLock();
        abort_unless($fresh && ($membership->exists() || app(OwnerSupport::class)->allows($fresh, $tenant))
            && Tenant::whereKey($tenant->id)->exists(), 403);
        app(ModulePermissionService::class)->authorize($fresh, $tenant, 'registrations', 'configure');
        app(ModulePermissionService::class)->authorize($fresh, $tenant, 'registrations', 'approve');
        return $fresh;
    }

    private function snapshot(Tenant $tenant, bool $lock = false): array
    {
        $snapshot = [];
        foreach (['registration_process_policies', 'registration_statuses', 'registration_process_options',
            'registrations', 'registration_processes', 'registration_process_events'] as $table) {
            if (! $this->db()->getSchemaBuilder()->hasTable('clubora.'.$table)) $this->fail('invalid_fields');
            $query = $this->db()->table('clubora.'.$table)->where('tenant_id', $tenant->id)->orderBy('id');
            if ($lock) $query->lockForUpdate();
            $snapshot[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function describe(Account $actor, Tenant $tenant, array $snapshot): array
    {
        $statuses = collect($snapshot['registration_statuses'])->keyBy('id');
        $counts = array_fill_keys(['enroll', 'already_managed', 'skip_accepted', 'skip_closed', 'skip_inactive', 'manual_review'], 0);
        $counts['flagged'] = 0;
        $rows = [];
        foreach ($snapshot['registrations'] as $r) {
            $status = $statuses->get($r['status_id']);
            $key = $status['workflow_key'] ?? null;
            $p = $this->process($snapshot, $r['id']);
            $flags = [];
            if (! $status) $flags[] = 'missing_status';
            elseif (! $status['active']) $flags[] = 'inactive_status';
            if ($status && ! in_array($key, [...self::OPEN, 'accepted', 'rejected'], true)) $flags[] = 'unknown_workflow_key';
            if ($key && collect($snapshot['registration_statuses'])->where('workflow_key', $key)->count() !== 1) $flags[] = 'ambiguous_workflow_key';
            if ($r['accepted_at'] && $key !== 'accepted') $flags[] = 'accepted_status_mismatch';
            if ($key === 'accepted' && ! $r['accepted_at']) $flags[] = 'accepted_timestamp_missing';
            if ($r['member_id'] && ! $r['accepted_at'] && $key !== 'accepted') $flags[] = 'member_on_open_application';
            if ($p && (($p['stage'] === 'accepted') !== (bool) ($r['accepted_at'] || $key === 'accepted'))) $flags[] = 'process_acceptance_mismatch';
            $action = match (true) {
                (bool) $r['accepted_at'], $key === 'accepted' => 'skip_accepted',
                ! $r['active'] => 'skip_inactive',
                $key === 'rejected' => 'skip_closed',
                $flags !== [] => 'manual_review',
                $p !== null => 'already_managed',
                default => 'enroll',
            };
            if ($action === 'enroll') {
                // Missing initial display lookups must be repaired explicitly, never invented here.
                foreach (['stage' => ['submitted', 'sport_review', 'trial', 'pool'], 'license' => ['not_started'], 'consent' => ['pending']] as $category => $codes) {
                    foreach ($codes as $code) {
                        if (! collect($snapshot['registration_process_options'])->contains(fn ($o) => $o['category'] === $category && $o['code'] === $code && $o['active'])) {
                            $flags[] = 'missing_process_lookup';
                            break 2;
                        }
                    }
                }
                if ($flags) $action = 'manual_review';
            }
            $rows[] = ['registration_id' => (int) $r['id'], 'workflow_key' => $key, 'action' => $action, 'flags' => $flags];
            $counts[$action]++;
            if ($flags) $counts['flagged']++;
        }
        $plan = ['version' => self::VERSION, 'tenant_id' => (int) $tenant->id, 'actor_id' => (int) $actor->id,
            'policy_enabled' => (bool) ($snapshot['registration_process_policies'][0]['enabled'] ?? false),
            'counts' => $counts, 'rows' => $rows, 'input_fingerprint' => $this->hash($snapshot)];
        return $plan + ['plan_fingerprint' => $this->hash($plan)];
    }

    private function process(array $snapshot, int $registrationId): ?array
    {
        return collect($snapshot['registration_processes'])->firstWhere('registration_id', $registrationId);
    }

    private function beforeOwnInserts(array $snapshot, array $dryPlan): array
    {
        foreach ($dryPlan['rows'] ?? [] as $row) {
            if (! is_array($row) || ($row['action'] ?? null) !== 'enroll' || ! is_int($row['registration_id'] ?? null)) continue;
            $p = $this->process($snapshot, $row['registration_id']);
            if (! $p) continue;
            $events = collect($snapshot['registration_process_events'])->where('process_id', $p['id']);
            if ($events->count() !== 1) continue;
            $event = $events->first();
            if ($event['operation'] !== 'start' || (int) $event['actor_id'] !== (int) ($dryPlan['actor_id'] ?? 0)) continue;
            try {
                $details = json_decode(Crypt::decryptString($event['details_encrypted']), true, flags: JSON_THROW_ON_ERROR);
            } catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException $e) {
                continue;
            }
            $proof = $details['provenance'] ?? [];
            $raw = collect($snapshot['registrations'])->firstWhere('id', $row['registration_id']);
            if (($proof['service'] ?? null) !== self::PROVENANCE || ($proof['version'] ?? null) !== self::VERSION
                || ($proof['plan_fingerprint'] ?? null) !== ($dryPlan['plan_fingerprint'] ?? null)
                || ($proof['source_fingerprint'] ?? null) !== $this->hash($raw)
                || ($proof['process_fingerprint'] ?? null) !== $this->hash($p)) continue;
            $snapshot['registration_processes'] = array_values(array_filter($snapshot['registration_processes'], fn ($item) => $item['id'] !== $p['id']));
            $snapshot['registration_process_events'] = array_values(array_filter($snapshot['registration_process_events'], fn ($item) => $item['id'] !== $event['id']));
        }
        return $snapshot;
    }

    private function same(array $actual, array $expected): bool { return hash_equals($this->hash($actual), $this->hash($expected)); }

    private function hash(mixed $value): string
    {
        $canonical = function (mixed $item) use (&$canonical): mixed {
            if (! is_array($item)) return $item;
            if (! array_is_list($item)) ksort($item);
            return array_map($canonical, $item);
        };
        return hash('sha256', json_encode($canonical($value), JSON_THROW_ON_ERROR));
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['process' => trans('registration_process.errors.'.$key)]);
    }
}
