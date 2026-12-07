<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, TeamSeason, Tenant};
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class AutomaticTeamPlanningService
{
    public function enabledForTenant(?Tenant $tenant): bool
    {
        return $tenant && config('automatic_planning.enabled', false)
            && in_array((int) $tenant->id, array_map('intval', config('automatic_planning.tenant_ids', [])), true);
    }

    public function saveAssignment(Account $actor, Tenant $tenant, ?int $id, array $input): TeamSeason
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(fn () => $this->saveAssignmentFresh($actor, $tenant, $id, $input));
    }

    private function saveAssignmentFresh(Account $actor, Tenant $tenant, ?int $id, array $input): TeamSeason
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input) {
            $keys = ['automatic_planning_enabled', 'automatic_planning_revision', 'automatic_planning_command_key'];
            $assignment = array_diff_key($input, array_flip($keys));
            $record = app(TeamAssignmentService::class)->save($actor, $tenant, TeamSeason::class, $id, $assignment);
            if (array_key_exists('automatic_planning_enabled', $input)) {
                $data = Validator::make($input, ['automatic_planning_enabled' => 'required|boolean',
                    'automatic_planning_revision' => 'required|integer|min:0', 'automatic_planning_command_key' => 'required|uuid'])->validate();
                // Ordinary off-team saves must not acquire delegation/sync permissions or
                // require a settings table before the additive owner migration exists.
                $configured = \Illuminate\Support\Facades\Schema::connection('clubunio')->hasTable('clubora.automatic_team_planning_settings')
                    && $this->table($tenant, 'settings')->where('team_season_id', $record->id)->exists();
                if ($data['automatic_planning_enabled'] || $data['automatic_planning_revision'] > 0 || $configured) {
                    $this->configure($actor, $tenant, (int) $record->id, ['enabled' => $data['automatic_planning_enabled'],
                        'revision' => $data['automatic_planning_revision'], 'command_key' => $data['automatic_planning_command_key']]);
                }
            }
            return $record;
        });
    }

    public function table(Tenant $tenant, string $name)
    {
        return DB::connection('clubunio')->table('clubora.automatic_team_planning_'.$name)->where('tenant_id', $tenant->id);
    }

    public function state(Account $actor, Tenant $tenant, int $team): array
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'teams', 'view');
        TeamSeason::withoutGlobalScopes()->where('tenant_id', $tenant->id)->findOrFail($team);
        $row = \Illuminate\Support\Facades\Schema::connection('clubunio')->hasTable('clubora.automatic_team_planning_settings')
            ? $this->table($tenant, 'settings')->where('team_season_id', $team)->first() : null;
        return ['automatic_planning_enabled' => (bool) ($row->enabled ?? false), 'automatic_planning_revision' => (int) ($row->revision ?? 0)];
    }

    /** The enabling user explicitly delegates only their own current rights. */
    public function configure(Account $actor, Tenant $tenant, int $team, array $input): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(fn () => $this->configureFresh($actor, $tenant, $team, $input));
    }

    private function configureFresh(Account $actor, Tenant $tenant, int $team, array $input): array
    {
        $data = Validator::make($input, ['enabled' => 'required|boolean', 'revision' => 'required|integer|min:0', 'command_key' => 'required|uuid'])->validate();
        if ($data['enabled'] && ! $this->enabledForTenant($tenant)) $this->fail('unavailable');
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $team, $data) {
            app(TeamPlanningService::class)->lock($tenant);
            $actor = $actor->fresh();
            abort_unless($actor?->active && ! $actor->api_only, 403, trans('automatic_planning.identity'));
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'teams', 'update');
            $record = TeamSeason::withoutGlobalScopes()->where('tenant_id', $tenant->id)->findOrFail($team);
            if ($data['enabled']) $this->delegate($actor, $tenant, $team);
            $hash = hash('sha256', json_encode([$actor->id, $team, $data['enabled'], $data['revision']], JSON_THROW_ON_ERROR));
            $replay = $this->table($tenant, 'events')->where('command_key', $data['command_key'])->first();
            if ($replay) {
                if (! hash_equals($replay->command_hash, $hash)) $this->fail('replay_conflict');
                return json_decode($replay->data, true, flags: JSON_THROW_ON_ERROR);
            }
            $query = $this->table($tenant, 'settings')->where('team_season_id', $record->id);
            $old = (clone $query)->lockForUpdate()->first();
            if ((int) ($old->revision ?? 0) !== (int) $data['revision']) $this->fail('conflict');
            $values = ['enabled' => (bool) $data['enabled'], 'delegated_actor_id' => $actor->id,
                'revision' => ($old->revision ?? 0) + 1, 'updated_at' => now()->toIso8601String()];
            if ($old) $query->update($values);
            else $query->insert($values + ['tenant_id' => $tenant->id, 'team_season_id' => $team]);
            $result = ['automatic_planning_enabled' => $values['enabled'], 'automatic_planning_revision' => $values['revision']];
            $this->audit($actor, $tenant, $team, 'configure', null, $result, $data['command_key'], $hash);
            return $result;
        });
    }

    protected function delegate(Account $actor, Tenant $tenant, int $team): void
    {
        abort_unless($actor->active && ! $actor->api_only, 403, trans('automatic_planning.identity'));
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'teams', 'update');
        $planning = app(TeamPlanningService::class);
        foreach (['create', 'update', 'sync'] as $function) {
            $planning->authorizeOperation($actor, $tenant, $function);
            abort_unless($planning->teams($actor, $tenant, true, $function)->where('id', $team)->exists(), 403, trans('automatic_planning.identity'));
        }
    }

    /** Scheduler entry: only stored opt-ins in explicitly allowed tenants, never an admin lookup. */
    public function runEnabled(int $limit = 100): array
    {
        Validator::make(['limit' => $limit], ['limit' => 'required|integer|min:1|max:100'])->validate();
        $result = ['processed' => 0, 'failed' => 0, 'failures' => [], 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'protected' => 0, 'review' => 0];
        $ids = array_values(array_filter(array_map('intval', config('automatic_planning.tenant_ids', [])), fn ($id) => $id > 0));
        if (! config('automatic_planning.enabled', false) || ! $ids) return $result;
        if (! \Illuminate\Support\Facades\Schema::connection('clubunio')->hasTable('clubora.automatic_team_planning_settings')) $this->fail('unavailable');
        $db = DB::connection('clubunio');
        $today = now('Europe/Zurich')->toDateString();
        $until = now('Europe/Zurich')->addDays((int) config('automatic_planning.horizon_days', 56) - 1)->toDateString();
        $base = $db->table('clubora.automatic_team_planning_settings as a')
            ->join('clubora.tenants as t', 't.id', '=', 'a.tenant_id')
            ->join('clubora.team_seasons as ts', fn ($j) => $j->on('ts.tenant_id', '=', 'a.tenant_id')->on('ts.id', '=', 'a.team_season_id'))
            ->join('clubora.teams as tm', fn ($j) => $j->on('tm.tenant_id', '=', 'ts.tenant_id')->on('tm.id', '=', 'ts.team_id'))
            ->join('clubora.seasons as s', fn ($j) => $j->on('s.tenant_id', '=', 'ts.tenant_id')->on('s.id', '=', 'ts.season_id'))
            ->whereIn('a.tenant_id', $ids)->where('a.enabled', true)->where('ts.active', true)->where('tm.active', true)->where('s.active', true)
            ->where('s.ends_on', '>=', $today)->where('s.starts_on', '<=', $until)
            ->orderByRaw('a.last_scanned_at IS NOT NULL')->orderBy('a.last_scanned_at')->orderBy('a.team_season_id');
        // Persistent scheduling metadata only; never a permission snapshot.
        $rows = $base->limit($limit)->get(['a.tenant_id', 'a.team_season_id']);
        foreach ($rows as $row) {
            try {
                $batch = $this->run(Tenant::findOrFail($row->tenant_id), (int) $row->team_season_id);
                $result['processed']++;
                foreach (['created', 'updated', 'unchanged', 'protected', 'review'] as $key) $result[$key] += $batch[$key] ?? 0;
            } catch (\Throwable $error) {
                $failureId = (string) \Illuminate\Support\Str::uuid();
                $status = $error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                    ? $error->getStatusCode() : ($error instanceof ValidationException ? 422 : 500);
                \Illuminate\Support\Facades\Log::warning('automatic_planning.failed', [
                    'failure_id' => $failureId, 'tenant_id' => (int) $row->tenant_id,
                    'team_season_id' => (int) $row->team_season_id, 'status' => $status,
                    'exception_class' => $error::class,
                ]);
                $result['failed']++;
                $result['failures'][] = ['tenant_id' => (int) $row->tenant_id, 'team_season_id' => (int) $row->team_season_id,
                    'status' => $status, 'failure_id' => $failureId];
            }
            $db->table('clubora.automatic_team_planning_settings')->where('tenant_id', $row->tenant_id)
                ->where('team_season_id', $row->team_season_id)->update(['last_scanned_at' => now()->toIso8601String()]);
        }
        return $result;
    }

    /** Rolling training window plus known season-wide SFV facts. Every batch rechecks delegation. */
    public function run(Tenant $tenant, int $team): array
    {
        if (! $this->enabledForTenant($tenant)) $this->fail('unavailable');
        $horizon = (int) config('automatic_planning.horizon_days', 56);
        $days = (int) config('automatic_planning.batch_days', 14);
        if ($horizon < 1 || $horizon > 90 || $days < 1 || $days > 31) $this->fail('range');
        $start = now('Europe/Zurich')->startOfDay()->toImmutable();
        $end = $start->addDays($horizon - 1);
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'protected' => 0, 'review' => 0, 'disabled' => false];
        for ($from = $start; $from->lte($end); $from = $until->addDay()) {
            $until = $from->addDays($days - 1)->min($end);
            $batch = DB::connection('clubunio')->transaction(fn () => $this->batch($tenant, $team, $from->toDateString(), $until->toDateString()));
            foreach (['created', 'updated', 'unchanged', 'protected', 'review'] as $key) $result[$key] += $batch[$key];
            if ($batch['disabled']) { $result['disabled'] = true; break; }
        }
        if (! $result['disabled']) {
            foreach ($this->seasonMatchWindows($tenant, $team, $end->addDay(), $days) as [$from, $to]) {
                $batch = DB::connection('clubunio')->transaction(fn () => $this->batch($tenant, $team, $from, $to, false));
                foreach (['created', 'updated', 'unchanged', 'protected', 'review'] as $key) $result[$key] += $batch[$key];
                if ($batch['disabled']) { $result['disabled'] = true; break; }
            }
        }
        return $result;
    }

    /** Sparse bounded windows: no provider calls and no projection of far-future training. */
    private function seasonMatchWindows(Tenant $tenant, int $team, Time $from, int $days): array
    {
        $record = TeamSeason::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->with(['team', 'season'])->findOrFail($team);
        if (! $record->team?->active || ! $record->season?->active) return [];
        if (substr((string) $record->season->starts_on, 0, 10) > now('Europe/Zurich')->toDateString()) return [];
        $from = $from->max(Time::parse($record->season->starts_on, 'Europe/Zurich')->startOfDay());
        $end = Time::parse($record->season->ends_on, 'Europe/Zurich')->endOfDay();
        if ($from->gt($end)) return [];
        $db = DB::connection('clubunio');
        $maximum = (int) config('automatic_planning.max_candidates', 1000);
        $facts = $db->table('clubora.sfv_schedule')->where('tenant_id', $tenant->id)
            ->when(! $record->team->sfv_team_id, fn ($q) => $q->whereRaw('1=0'))
            ->where(fn ($q) => $q->where('team_a_id', $record->team->sfv_team_id)->orWhere('team_b_id', $record->team->sfv_team_id))
            ->whereNotNull('starts_at')->whereBetween('starts_at', [$from->toIso8601String(), $end->toIso8601String()])
            ->limit($maximum + 1)->pluck('starts_at');
        // Retain old event dates as well: moved/missing facts must not silently disappear.
        $events = $db->table('clubora.automatic_team_planning_sources as a')
            ->join('clubora.team_events as e', fn ($j) => $j->on('e.tenant_id', '=', 'a.tenant_id')->on('e.id', '=', 'a.event_id')->on('e.team_season_id', '=', 'a.team_season_id'))
            ->where('a.tenant_id', $tenant->id)->where('a.team_season_id', $team)->where('a.source_kind', 'sfv')->where('a.managed', true)
            ->whereBetween('e.starts_at', [$from->toIso8601String(), $end->toIso8601String()])->limit($maximum + 1)->pluck('e.starts_at');
        if ($facts->count() > $maximum || $events->count() > $maximum) $this->fail('range');
        $dates = $facts->merge($events)->map(fn ($date) => Time::parse($date)->tz('Europe/Zurich')->toDateString())->unique()->sort()->values();
        $windows = [];
        foreach ($dates as $date) {
            if ($windows && $date <= $windows[array_key_last($windows)][1]) continue;
            $windows[] = [$date, Time::parse($date)->addDays($days - 1)->min($end)->toDateString()];
        }
        return $windows;
    }

    private function batch(Tenant $tenant, int $team, string $from, string $to, bool $includeTraining = true): array
    {
        $planning = app(TeamPlanningService::class);
        $planning->lock($tenant);
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'protected' => 0, 'review' => 0, 'disabled' => false];
        $setting = $this->table($tenant, 'settings')->where('team_season_id', $team)->lockForUpdate()->first();
        if (! $setting?->enabled) { $result['disabled'] = true; return $result; }
        $actor = Account::whereKey($setting->delegated_actor_id)->where('active', true)->where('api_only', false)->first();
        abort_unless($actor, 403, trans('automatic_planning.identity'));
        $this->delegate($actor, $tenant, $team);
        $record = TeamSeason::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('active', true)->with(['team', 'season'])->findOrFail($team);
        abort_unless($record->team?->active && $record->season?->active, 409, trans('automatic_planning.identity'));
        $from = max($from, substr((string) $record->season->starts_on, 0, 10));
        $to = min($to, substr((string) $record->season->ends_on, 0, 10));
        if ($from > $to) return $result;
        $candidates = app(AutomaticTeamPlanningSources::class)->candidates($tenant, $record, $from, $to, $includeTraining);
        if (count($candidates) > (int) config('automatic_planning.max_candidates', 1000)) $this->fail('range');
        $missing = DB::connection('clubunio')->table('clubora.automatic_team_planning_sources as a')
            ->join('clubora.team_events as e', fn ($j) => $j->on('e.tenant_id', '=', 'a.tenant_id')->on('e.id', '=', 'a.event_id')->on('e.team_season_id', '=', 'a.team_season_id'))
            ->where('a.tenant_id', $tenant->id)->where('a.team_season_id', $team)->where('a.managed', true)->where('e.status', 'AKTIV')
            ->when(! $includeTraining, fn ($q) => $q->where('a.source_kind', 'sfv'))
            ->whereNotIn('a.source_key', array_column($candidates, 'key'))->where('e.starts_at', '>', now()->toIso8601String())
            ->where('e.starts_at', '>=', Time::parse($from, 'Europe/Zurich')->toIso8601String())
            ->where('e.starts_at', '<', Time::parse($to, 'Europe/Zurich')->addDay()->toIso8601String())
            ->where(fn ($q) => $q->where('a.source_kind', '!=', 'sfv')->orWhereNotExists(fn ($known) => $known
                ->selectRaw('1')->from('clubora.sfv_schedule as known')->whereColumn('known.tenant_id', 'a.tenant_id')
                ->whereRaw("a.source_key = 'sfv:' || known.match_id")
                ->whereRaw('lower(trim(known.state)) IN (?, ?, ?)', ['angesetzt', 'neu angesetzt', 'noch nicht ausgetragen'])
                ->where('known.starts_at', '>', now()->toIso8601String())
                ->where('known.starts_at', '>=', Time::parse($record->season->starts_on, 'Europe/Zurich')->startOfDay()->toIso8601String())
                ->where('known.starts_at', '<', Time::parse($record->season->ends_on, 'Europe/Zurich')->addDay()->startOfDay()->toIso8601String())))
            ->get(['a.source_kind', 'e.starts_at']);
        $result['review'] = $missing->count();
        foreach ($candidates as $candidate) {
            if ((int) $candidate['input']['team_season_id'] !== $team) $this->fail('identity');
            if ($candidate['kind'] === 'training' && ! ($candidate['cancel'] ?? false)
                && ! $this->table($tenant, 'sources')->where('team_season_id', $team)->where('source_key', $candidate['key'])->exists()
                && $missing->contains(fn ($old) => $old->source_kind === 'training'
                    && Time::parse($old->starts_at)->tz('Europe/Zurich')->toDateString() === substr($candidate['input']['starts_at'], 0, 10))) {
                $result['protected']++; continue;
            }
            $result[$this->persist($actor, $tenant, $team, $candidate)]++;
        }
        // Absence is not proof of cancellation: plan/period switches, missing SFV facts,
        // field blocks and moved-in exceptions require a separate reviewed cancellation policy.
        return $result;
    }

    private function persist(Account $actor, Tenant $tenant, int $team, array $source): string
    {
        $planning = app(TeamPlanningService::class);
        $query = $this->table($tenant, 'sources')->where('team_season_id', $team)->where('source_key', $source['key']);
        $link = (clone $query)->lockForUpdate()->first();
        $events = fn () => $planning->table($tenant, 'team_events', true)->where('team_season_id', $team);
        $event = $link ? $events()->where('id', $link->event_id)->first() : null;
        $hash = hash('sha256', json_encode($source['input'], JSON_THROW_ON_ERROR));
        if ($link && (! $event || ! $link->managed || (int) $event->revision !== (int) $link->event_revision
            || ! hash_equals($link->event_hash, $this->eventHash($event)) || ($event->deleted_at ?? null) || ($event->series_exception ?? false))) {
            if ($link->managed) {
                $query->update(['managed' => false, 'revision' => $link->revision + 1, 'updated_at' => now()->toIso8601String()]);
                $this->audit($actor, $tenant, $team, 'protect', $source['key'], ['event_id' => $link->event_id]);
            }
            return 'protected';
        }
        if ($source['cancel'] ?? false) {
            if (! $link || ! $event) return 'protected';
            if ($event->status === 'ABGESAGT') return 'unchanged';
            $planning->authorizeOperation($actor, $tenant, 'cancel');
            abort_unless($planning->teams($actor, $tenant, true, 'cancel')->where('id', $team)->exists(), 403, trans('automatic_planning.identity'));
            $input = array_intersect_key((array) $event, array_flip(['team_season_id', 'title', 'kind', 'location', 'description', 'mode', 'capacity', 'revision']));
            foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) $input[$field] = Time::parse($event->$field)->tz('Europe/Zurich')->format('Y-m-d\TH:i');
            $input['status'] = 'ABGESAGT';
            $id = $planning->saveEvent($actor, $tenant, (int) $event->id, $input);
            $saved = $events()->where('id', $id)->firstOrFail();
            $query->update(['event_revision' => $saved->revision, 'event_hash' => $this->eventHash($saved), 'source_hash' => $hash,
                'revision' => $link->revision + 1, 'updated_at' => now()->toIso8601String()]);
            $this->audit($actor, $tenant, $team, 'update', $source['key'], ['event_id' => $id, 'revision' => $saved->revision, 'cancelled' => true]);
            return 'updated';
        }
        // Reappearing facts never silently restore an already cancelled event.
        if ($link && $event->status === 'ABGESAGT') return 'protected';
        if ($link && hash_equals($link->source_hash, $hash)) return 'unchanged';
        if (! $link) {
            if ($source['kind'] === 'sfv') $existing = $events()->where('sfv_match_id', $source['match_id'])->get();
            else {
                $date = substr($source['input']['starts_at'], 0, 10);
                // A legacy/manual training on that day may already be the same moved occurrence.
                // Never guess ownership or create a parallel event next to it.
                $existing = $events()->where('kind', 'TRAINING')
                    ->where('starts_at', '>=', Time::parse($date, 'Europe/Zurich')->toIso8601String())
                    ->where('starts_at', '<', Time::parse($date, 'Europe/Zurich')->addDay()->toIso8601String())
                    ->whereNotIn('id', $this->table($tenant, 'sources')->where('team_season_id', $team)->where('managed', true)->select('event_id'))->get();
            }
            if ($existing->isNotEmpty()) {
                if ($existing->count() === 1) {
                    $this->link($tenant, $team, $source, $existing->sole(), $hash, false);
                    $this->audit($actor, $tenant, $team, 'protect', $source['key'], ['event_id' => $existing->sole()->id]);
                }
                return 'protected';
            }
        }
        $input = $source['input'] + ['revision' => $event->revision ?? 0];
        if ($event) {
            // Only source-owned timing/title/location may change; local event settings remain.
            foreach (['description', 'mode', 'status', 'capacity'] as $field) $input[$field] = $event->$field;
        }
        if ($source['kind'] === 'sfv') {
            $id = app(SfvPlanningService::class)->import($actor, $tenant, $source['source_id'], $input
                + ['sfv_revision' => $source['sfv_revision'], 'event_revision' => $event->revision ?? 0]);
        } else $id = $planning->saveEvent($actor, $tenant, $event?->id, $input);
        $saved = $events()->where('id', $id)->firstOrFail();
        if ($link) $query->update(['event_revision' => $saved->revision, 'event_hash' => $this->eventHash($saved),
            'source_hash' => $hash, 'revision' => $link->revision + 1, 'updated_at' => now()->toIso8601String()]);
        else $this->link($tenant, $team, $source, $saved, $hash, true);
        $this->audit($actor, $tenant, $team, $link ? 'update' : 'create', $source['key'], ['event_id' => $id, 'revision' => $saved->revision]);
        return $link ? 'updated' : 'created';
    }

    private function link(Tenant $tenant, int $team, array $source, object $event, string $hash, bool $managed): void
    {
        $this->table($tenant, 'sources')->insert(['tenant_id' => $tenant->id, 'team_season_id' => $team,
            'source_key' => $source['key'], 'source_kind' => $source['kind'], 'source_id' => $source['source_id'],
            'original_date' => $source['original_date'], 'event_id' => $event->id, 'event_revision' => $event->revision,
            'event_hash' => $this->eventHash($event), 'source_hash' => $hash, 'managed' => $managed, 'revision' => 1]);
    }

    private function eventHash(object $event): string
    {
        $data = (array) $event; ksort($data);
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function audit(Account $actor, Tenant $tenant, int $team, string $operation, ?string $source, array $data, ?string $command = null, ?string $hash = null): void
    {
        $this->table($tenant, 'events')->insert(['tenant_id' => $tenant->id, 'team_season_id' => $team,
            'actor_id' => $actor->id, 'operation' => $operation, 'source_key' => $source,
            'command_key' => $command, 'command_hash' => $hash, 'data' => json_encode($data, JSON_THROW_ON_ERROR)]);
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['automatic_planning' => trans('automatic_planning.'.$key)]);
    }
}
