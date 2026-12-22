<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Mobile\MobilePushOutbox;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TeamPlanningService
{
    private ?bool $eventRemovalSchema = null;

    protected function removalSchemaAvailable(): bool
    {
        return $this->eventRemovalSchema ??= \Illuminate\Support\Facades\Schema::connection('clubunio')->hasColumn('clubora.team_events', 'deleted_at');
    }
    public static function seedOptions(int $tenant): void
    {
        $groups = [
            'kind' => ['TRAINING' => 'Training', 'MEISTERSCHAFT' => 'Meisterschaft', 'FREUNDSCHAFTSSPIEL' => 'Freundschaftsspiel', 'CUP' => 'Cup', 'TURNIER' => 'Turnier', 'EVENT' => 'Veranstaltung'],
            'mode' => ['ANMELDEN' => 'Anmelden', 'ABMELDEN' => 'Abmelden'],
            'status' => ['AKTIV' => 'Aktiv', 'ABGESAGT' => 'Abgesagt'],
            'participation' => ['DABEI' => 'Dabei', 'ABWESEND' => 'Abwesend', 'OFFEN' => 'Offen', 'NICHT_AUFGEBOT' => 'Nicht aufgeboten'],
            'attendance' => ['OFFEN' => 'Offen', 'ANWESEND' => 'Anwesend', 'FEHLT' => 'Fehlt', 'ENTSCHULDIGT' => 'Entschuldigt'],
            'absence' => ['ABWESEND' => 'Abwesend', 'KRANK' => 'Krank', 'FERIEN' => 'Ferien', 'SCHULE' => 'Schule', 'ARBEIT' => 'Arbeit', 'VERLETZT' => 'Verletzt', 'ANDERES' => 'Anderes'],
        ];
        foreach ($groups as $category => $values) {
            foreach ($values as $code => $name) {
                DB::connection('clubunio')->table('clubora.planning_options')->insertOrIgnore(compact('category', 'code', 'name') + ['tenant_id' => $tenant]);
            }
        }
    }

    public function table(Tenant $tenant, string $table, bool $withRemoved = false)
    {
        $query = DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id', $tenant->id);
        if ($table === 'team_events' && ! $withRemoved && $this->removalSchemaAvailable()) { $query->whereNull('clubora.team_events.deleted_at'); }
        return app(\App\ClubUnio\Mobile\MobileSeasonScope::class)->table($query, $tenant, $table);
    }

    public function seriesRevision(Tenant $tenant, object $event, ?Collection $rows = null): ?string
    {
        if (! $event->series_key) { return null; }
        $rows ??= $this->table($tenant, 'team_events')->where('team_season_id', $event->team_season_id)
            ->where('series_key', $event->series_key)->orderBy('id')->get();
        return hash('sha256', json_encode([$tenant->id, $event->team_season_id, $event->series_key, $rows->all()], JSON_THROW_ON_ERROR));
    }

    public function removeEvent(Account $actor, Tenant $tenant, int $id, array $input): array
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input) {
            $this->lock($tenant);
            $this->authorizeOperation($actor, $tenant, 'deactivate');
            abort_unless($this->removalSchemaAvailable(), 503, __('Terminentfernung noch nicht freigeschaltet.'));
            $event = $this->event($actor, $tenant, $id, true, 'deactivate');
            $d = Validator::make($input, ['revision' => 'required|integer|min:1', 'scope' => 'required|in:single,future,all',
                'series_revision' => 'nullable|regex:/^[0-9a-f]{64}$/'])->validate();
            $this->conflict($event, $d);
            $query = $this->table($tenant, 'team_events')->where('team_season_id', $event->team_season_id);
            if ($d['scope'] === 'single') { $query->where('id', $id); }
            else {
                abort_unless($event->series_key && isset($d['series_revision']), 422, __('Serienstand fehlt.'));
                $revision = $this->seriesRevision($tenant, $event);
                abort_unless(hash_equals($revision, $d['series_revision']), 409, __('Serie wurde inzwischen geaendert.'));
                $query->where('series_key', $event->series_key);
                if ($d['scope'] === 'future') { $query->where('starts_at', '>', now()->toIso8601String()); }
            }
            $rows = $query->orderBy('id')->get();
            abort_if($rows->isEmpty(), 409, __('Keine passenden Termine zum Entfernen vorhanden.'));
            foreach ($rows as $row) {
                $this->table($tenant, 'team_events')->where('id', $row->id)->update([
                    'deleted_at' => now()->toIso8601String(), 'updated_at' => now()->toIso8601String(), 'revision' => $row->revision + 1]);
                app(TeamTrainingOccurrenceService::class)->synchronize($actor, $tenant, $row,
                    (object) array_replace((array) $row, ['deleted_at' => now()->toIso8601String(), 'revision' => $row->revision + 1]));
                $this->audit($actor, $tenant, 'team_events', (int) $row->id, (int) $row->revision, (int) $row->revision + 1);
            }
            app(PlanningChangeSignal::class)->changed($tenant);
            return $rows->pluck('id')->map(fn ($v) => (int) $v)->all();
        });
    }

    public function enter(Account $actor, Tenant $tenant): void
    {
        $this->authorizeOperation($actor, $tenant, 'view');
    }

    public function authorizeOperation(Account $actor, Tenant $tenant, string $function): void
    {
        abort_unless(array_key_exists($function, PermissionCatalog::functions('planning')), 403);
        if (app(ModulePermissionService::class)->allows($actor, $tenant, 'planning', $function)) {
            return;
        }
        abort_if(app(ModulePermissionService::class)->isProfile($actor, $tenant), 403);
        $fresh = app(PortalReadContext::class)->freshActor($actor);
        $access = app(MemberAccessService::class);
        abort_unless($fresh?->active
            && in_array($access->membership($fresh, $tenant)?->role, ['member', 'parent', 'trainer', 'technical_lead'], true)
            && $access->canEnter($fresh, $tenant), 403);
    }

    public function teams(Account $actor, Tenant $tenant, bool $manage = false, string $function = 'update')
    {
        $this->enter($actor, $tenant);
        $q = $this->table($tenant, 'team_seasons')->where('active', true);
        app(TrainerWebSeasonScope::class)->seasonRecords($q, $actor, $tenant);
        if (app(ModulePermissionService::class)->allows($actor, $tenant, 'planning', $manage ? $function : 'view')) {
            return $q;
        }
        if (app(MemberAccessService::class)->membership($actor, $tenant)?->role === 'profile') {
            return $q->whereRaw('1=0');
        }
        $access = app(MemberAccessService::class);
        $responsible = $access->responsibleTeams($actor, $tenant);
        $own = $manage ? null : $access->represented($actor, $tenant, false, 'schedule')->select('clubora.members.id');

        return $q->where(function ($q) use ($tenant, $responsible, $own, $manage) {
            $q->whereIn('id', $responsible);
            if (! $manage) {
                foreach (['team_players', 'team_staff'] as $table) {
                    $q->orWhereIn('id', $this->table($tenant, $table)->where('active', true)->whereIn('member_id', $own)->select('team_season_id'));
                }
            }
        });
    }

    public function event(Account $actor, Tenant $tenant, int $id, bool $manage = false, string $function = 'update'): object
    {
        $this->enter($actor, $tenant);
        $row = $this->table($tenant, 'team_events')->where('id', $id)->first();
        $invited = ! $manage && $this->invitedEvents($actor, $tenant)->where('event_id', $id)->exists();
        abort_unless($row && ($invited || $this->teams($actor, $tenant, $manage, $function)->where('id', $row->team_season_id)->exists()), 404);

        return $row;
    }

    public function invitedEvents(Account $actor, Tenant $tenant)
    {
        $this->enter($actor, $tenant);
        if (app(MemberAccessService::class)->membership($actor, $tenant)?->role === 'profile') {
            return $this->table($tenant, 'team_invitations')->whereRaw('1=0');
        }

        $query = $this->table($tenant, 'team_invitations')->whereIn('member_id', app(MemberAccessService::class)->represented($actor, $tenant, false, 'schedule')->select('clubora.members.id'));
        $scope = app(TrainerWebSeasonScope::class);
        if ($scope->applies($actor, $tenant)) {
            $events = $this->table($tenant, 'team_events')->whereIn('team_season_id', $scope->currentTeams($tenant)->select('id'));
            $query->whereIn('event_id', $events->select('id'));
        }

        return $query;
    }

    public function options(Tenant $tenant): array
    {
        return $this->table($tenant, 'planning_options')->orderBy('sort_order')->orderBy('name')->get()->groupBy('category')->map(fn ($rows) => $rows->keyBy('code'))->all();
    }

    private function optionRule(Tenant $tenant, string $category, ?array $codes = null): array
    {
        return ['required', Rule::in($codes ?? $this->table($tenant, 'planning_options')->where('category', $category)->where('active', true)->pluck('code')->all())];
    }

    public function conflict(?object $row, array $input): void
    {
        if ($row && (int) ($input['revision'] ?? 0) !== $row->revision) {
            throw ValidationException::withMessages(['revision' => __('Dieser Eintrag wurde inzwischen geändert. Bitte neu öffnen.')]);
        }
    }

    public function lock(Tenant $tenant): void
    {
        // All event, participation and absence writes share a lock to make reconciliation atomic.
        DB::connection('clubunio')->table('clubora.tenants')->where('id', $tenant->id)->lockForUpdate()->firstOrFail();
    }

    public function saveEvent(Account $actor, Tenant $tenant, ?int $id, array $input, bool $seriesWrite = false): int
    {
        $this->authorizeOperation($actor, $tenant, $id ? 'update' : 'create');

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input, $seriesWrite) {
            $this->lock($tenant);
            $this->authorizeOperation($actor, $tenant, $id ? 'update' : 'create');
            $old = $id ? $this->event($actor, $tenant, $id, true) : null;
            if (($input['status'] ?? null) === 'ABGESAGT' && $old?->status !== 'ABGESAGT') {
                $this->authorizeOperation($actor, $tenant, 'cancel');
            }
            if ($old?->status === 'ABGESAGT' && ($input['status'] ?? null) === 'AKTIV') {
                $this->authorizeOperation($actor, $tenant, 'restore');
            }
            $this->conflict($old, $input);
            $options = $this->table($tenant, 'planning_options')->where('active', true)
                ->whereIn('category', ['kind', 'mode', 'status'])->get(['category', 'code'])
                ->groupBy('category')->map(fn ($rows) => $rows->pluck('code')->all())->all();
            $data = Validator::make($input, [
                'team_season_id' => ['required', 'integer', Rule::in($this->teams($actor, $tenant, true, $id ? 'update' : 'create')->pluck('id')->all())],
                'title' => 'required|string|max:255', 'kind' => $this->optionRule($tenant, 'kind', $options['kind'] ?? []),
                'starts_at' => 'required|date_format:Y-m-d\TH:i', 'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
                'deadline_at' => 'required|date_format:Y-m-d\TH:i|before_or_equal:starts_at',
                'location' => 'nullable|string|max:255', 'description' => 'nullable|string|max:4000',
                'mode' => $this->optionRule($tenant, 'mode', $options['mode'] ?? []), 'status' => $this->optionRule($tenant, 'status', $options['status'] ?? []),
                'capacity' => 'nullable|integer|min:1|max:1000',
            ])->validate();
            if ($old && (int) $old->team_season_id !== (int) $data['team_season_id']) {
                throw ValidationException::withMessages(['team_season_id' => __('Für eine andere Mannschaft bitte einen neuen Termin erstellen.')]);
            }
            if ($old && ($data['capacity'] ?? null) && (int) $data['capacity'] !== (int) $old->capacity
                && $this->effectiveCount($tenant, $old) > $data['capacity']) {
                throw ValidationException::withMessages(['capacity' => __('Die neue Kapazitaet ist kleiner als die Anzahl bestehender Anmeldungen.')]);
            }
            foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) {
                $data[$field] = Time::parse($data[$field], 'Europe/Zurich')->toIso8601String();
            }
            $data['revision'] = ($old->revision ?? 0) + 1;
            $data['updated_at'] = now()->toIso8601String();
            if ($old?->series_key && ! $seriesWrite) {
                $data['series_exception'] = true;
            }
            if ($old) {
                $this->table($tenant, 'team_events')->where('id', $id)->update($data);
            } else {
                $id = $this->table($tenant, 'team_events')->insertGetId($data + ['tenant_id' => $tenant->id]);
            }
            $event = $this->table($tenant, 'team_events')->where('id', $id)->first();
            if ($old) {
                app(TeamTrainingOccurrenceService::class)->synchronize($actor, $tenant, $old, $event);
            }
            $this->reconcile($tenant, $event);
            $this->audit($actor, $tenant, 'team_events', $id, $old?->revision, $data['revision']);
            if ($old?->status !== 'ABGESAGT' || $event->status !== 'ABGESAGT') {
                $this->message($tenant, $event, $event->status === 'ABGESAGT' ? 'team.cancelled' : ($old ? 'team.changed' : 'team.created'));
            }
            app(PlanningChangeSignal::class)->changed($tenant);

            return $id;
        });
    }

    public function createSeries(Account $actor, Tenant $tenant, array $input): array
    {
        $this->authorizeOperation($actor, $tenant, 'create');
        $count = Validator::make($input, ['repeat_count' => 'nullable|integer|min:1|max:26'])->validate()['repeat_count'] ?? 1;

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $input, $count) {
            $ids = [];
            $key = $count > 1 ? (string) Str::uuid() : null;
            // Advance in Swiss calendar weeks, not fixed UTC hours, across daylight-saving changes.
            for ($week = 0; $week < $count; $week++) {
                $row = $input;
                if ($week > 0) {
                    foreach (['starts_at', 'ends_at', 'deadline_at'] as $field) {
                        $row[$field] = Time::parse($input[$field], 'Europe/Zurich')->addWeeks($week)->format('Y-m-d\TH:i');
                    }
                }
                $ids[] = $this->saveEvent($actor, $tenant, null, $row);
            }
            $this->table($tenant, 'team_events')->whereIn('id', $ids)->update(['series_key' => $key]);

            return $ids;
        });
    }

    public function roster(Tenant $tenant, object $event)
    {
        return app(MemberAccessService::class)->activeMembers($tenant)->where(function ($q) use ($tenant, $event) {
            $q->whereIn('id', $this->table($tenant, 'team_invitations')->where('event_id', $event->id)->select('member_id'));
            foreach (['team_players', 'team_staff'] as $table) {
                $q->orWhereIn('id', $this->table($tenant, $table)->where('team_season_id', $event->team_season_id)->where('active', true)->select('member_id'));
            }
        })->orderBy('last_name')->orderBy('first_name');
    }

    public function locked(object $event): bool
    {
        return $event->status !== 'AKTIV' || Time::parse($event->starts_at)->isPast()
            || ($event->deadline_at && Time::parse($event->deadline_at)->isPast());
    }

    public function participate(Account $actor, Tenant $tenant, int $id, int $member, array $input): void
    {
        $this->authorizeOperation($actor, $tenant, 'update');
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $member, $input) {
            $this->lock($tenant);
            $this->authorizeOperation($actor, $tenant, 'update');
            $event = $this->event($actor, $tenant, $id);
            $manager = $this->teams($actor, $tenant, true)->where('id', $event->team_season_id)->exists();
            abort_unless($this->roster($tenant, $event)->whereKey($member)->exists(), 404);
            abort_unless($manager || app(MemberAccessService::class)->represented($actor, $tenant, false, 'schedule')->whereKey($member)->exists(), 403);
            abort_unless($event->status === 'AKTIV', 409);
            if (! $manager && $this->locked($event)) {
                throw ValidationException::withMessages(['status' => __('Die Frist ist abgelaufen. Bitte das Trainerteam kontaktieren.')]);
            }
            $query = $this->table($tenant, 'team_participations')->where('event_id', $id)->where('member_id', $member);
            $old = (clone $query)->first();
            $this->conflict($old, $input);
            if (! $old && (int) ($input['revision'] ?? 0) !== 0) {
                abort(409);
            }
            if (! $manager && $old?->status === 'NICHT_AUFGEBOT') {
                abort(403);
            }
            $data = Validator::make($input, ['status' => $this->optionRule($tenant, 'participation'),
                'attendance' => $manager ? $this->optionRule($tenant, 'attendance') : 'prohibited',
                'comment' => 'nullable|string|max:1000'])->validate();
            if (! $manager && ! in_array($data['status'], ['DABEI', 'ABWESEND'], true)) {
                abort(403);
            }
            if ($data['status'] === 'DABEI' && $event->capacity) {
                $count = $this->effectiveCount($tenant, $event, $member);
                if ($count >= $event->capacity) {
                    throw ValidationException::withMessages(['status' => __('Die maximale Teilnehmerzahl ist erreicht.')]);
                }
            }
            $data['comment_encrypted'] = empty($data['comment']) ? null : Crypt::encryptString($data['comment']);
            unset($data['comment']);
            $data += ['source' => $manager ? 'trainer' : 'manual', 'original_status' => null, 'original_comment_encrypted' => null,
                'revision' => ($old->revision ?? 0) + 1, 'updated_at' => now()->toIso8601String()];
            if ($old) {
                $query->update($data);
            } else {
                $query->insert($data + ['tenant_id' => $tenant->id, 'event_id' => $id, 'member_id' => $member]);
            }
            $this->audit($actor, $tenant, 'team_participations', $old->id ?? $id, $old?->revision, $data['revision']);
        });
    }

    public function effectiveCount(Tenant $tenant, object $event, ?int $except = null): int
    {
        $participations = $this->table($tenant, 'team_participations')->where('event_id', $event->id)
            ->whereColumn('member_id', 'clubora.members.id')->selectRaw('1');

        return $this->roster($tenant, $event)->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->where(function ($q) use ($participations, $event) {
                $q->whereExists((clone $participations)->where('status', 'DABEI'));
                if ($event->mode === 'ABMELDEN') {
                    $q->orWhereNotExists((clone $participations)->whereNotNull('status'));
                }
            })->count()
            + $this->table($tenant, 'team_guests')->where('event_id', $event->id)->whereNull('deleted_at')->where('status', 'DABEI')->count();
    }

    public function absences(Account $actor, Tenant $tenant)
    {
        $this->enter($actor, $tenant);
        $access = app(MemberAccessService::class);
        $role = $access->membership($actor, $tenant)?->role;
        if (in_array($role, ['admin', 'office'], true)) {
            return $this->table($tenant, 'team_absences')->whereNull('deleted_at');
        }
        $own = $role === 'profile' ? collect() : $access->represented($actor, $tenant, false, 'schedule')->pluck('id');
        $teams = $this->teams($actor, $tenant, true, 'view')->pluck('id');

        $query = app(TrainerWebSeasonScope::class)->absences($this->table($tenant, 'team_absences'), $actor, $tenant);

        return $query->whereNull('deleted_at')->where(function ($q) use ($tenant, $own, $teams) {
            $q->whereIn('member_id', $own);
            foreach (['team_players', 'team_staff'] as $table) {
                $q->orWhereIn('member_id', $this->table($tenant, $table)->where('active', true)->whereIn('team_season_id', $teams)->select('member_id'));
            }
        });
    }

    public function absenceMembers(Account $actor, Tenant $tenant, string $function)
    {
        abort_unless(in_array($function, ['create', 'update'], true), 403);
        $this->authorizeOperation($actor, $tenant, $function);
        $access = app(MemberAccessService::class);
        $members = $access->activeMembers($tenant);
        if (app(ModulePermissionService::class)->allows($actor, $tenant, 'planning', $function)) {
            return $members;
        }
        $teams = $access->responsibleTeams($actor, $tenant);

        return $members->where(function ($query) use ($access, $actor, $tenant, $teams) {
            $query->whereIn('clubora.members.id', $access->represented($actor, $tenant, false, 'schedule')->select('clubora.members.id'));
            foreach (['team_players', 'team_staff'] as $table) {
                $query->orWhereIn('clubora.members.id', $this->table($tenant, $table)
                    ->where('active', true)->whereIn('team_season_id', $teams)->select('member_id'));
            }
        });
    }

    public function saveAbsence(Account $actor, Tenant $tenant, ?int $id, array $input, bool $delete = false): array
    {
        $this->authorizeOperation($actor, $tenant, $delete ? 'deactivate' : ($id ? 'update' : 'create'));

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input, $delete) {
            $this->lock($tenant);
            $this->authorizeOperation($actor, $tenant, $delete ? 'deactivate' : ($id ? 'update' : 'create'));
            $scope = app(TrainerWebSeasonScope::class);
            $old = $id ? $scope->absences($this->table($tenant, 'team_absences'), $actor, $tenant)->where('id', $id)->whereNull('deleted_at')->first() : null;
            if ($id) {
                abort_unless($old, 404);
            }
            $this->conflict($old, $input);
            $member = (int) ($old->member_id ?? $input['member_id'] ?? 0);
            $members = $delete
                ? (app(ModulePermissionService::class)->allows($actor, $tenant, 'planning', 'deactivate')
                    ? app(MemberAccessService::class)->activeMembers($tenant)
                    : app(MemberAccessService::class)->represented($actor, $tenant, false, 'schedule'))
                : $this->absenceMembers($actor, $tenant, $id ? 'update' : 'create');
            abort_unless($members->whereKey($member)->exists(), 403);
            if ($delete) {
                $data = ['deleted_at' => now()->toIso8601String()];
            } else {
                $data = Validator::make($input, ['starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
                    'kind' => $this->optionRule($tenant, 'absence'), 'note' => 'nullable|string|max:1000'])->validate();
                $scope->validateAbsence($actor, $tenant, $data['starts_on'], $data['ends_on']);
                if (array_key_exists('starts_at', $input) || array_key_exists('ends_at', $input)) {
                    $window = Validator::make($input, ['starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at'])->validate();
                    foreach (['starts_at' => 'starts_on', 'ends_at' => 'ends_on'] as $time => $date) {
                        $value = Time::parse($window[$time])->setTimezone('Europe/Zurich');
                        if ($value->toDateString() !== $data[$date]) {
                            throw ValidationException::withMessages([$time => __('Datum und Uhrzeit passen nicht zusammen.')]);
                        }
                        $data[$time] = $value->toIso8601String();
                    }
                } elseif (($old->starts_at ?? null) !== null) {
                    // A date-only editor must not silently expand a precise mobile absence.
                    if ($data['starts_on'] !== $old->starts_on || $data['ends_on'] !== $old->ends_on) {
                        throw ValidationException::withMessages(['starts_on' => __('Diese Absenz enthaelt Uhrzeiten. Zeitraum in der App bearbeiten.')]);
                    }
                }
                $data['note_encrypted'] = empty($data['note']) ? null : Crypt::encryptString($data['note']);
                unset($data['note']);
            }
            $data += ['revision' => ($old->revision ?? 0) + 1, 'updated_at' => now()->toIso8601String()];
            if ($old) {
                $this->table($tenant, 'team_absences')->where('id', $id)->update($data);
            } else {
                $id = $this->table($tenant, 'team_absences')->insertGetId($data + ['tenant_id' => $tenant->id, 'member_id' => $member]);
            }
            $teams = [];
            foreach (['team_players', 'team_staff'] as $table) {
                $teams = array_merge($teams, $this->table($tenant, $table)->where('member_id', $member)->where('active', true)->pluck('team_season_id')->all());
            }
            $skipped = 0;
            $new = $this->table($tenant, 'team_absences')->where('id', $id)->first();
            $periods = $this->table($tenant, 'team_absences')->where('member_id', $member)->whereNull('deleted_at')
                ->get();
            foreach ($this->table($tenant, 'team_events')->where('ends_at', '>', now()->toIso8601String())->where(function ($q) use ($tenant, $teams, $member) {
                $q->whereIn('id', $this->table($tenant, 'team_invitations')->where('member_id', $member)->select('event_id'));
                $q->orWhereIn('team_season_id', $teams)->orWhereIn('id', $this->table($tenant, 'team_participations')->where('member_id', $member)->where('source', 'absence')->select('event_id'));
            })->get() as $event) {
                if ($this->locked($event)) {
                    if (($old && $this->absenceOverlaps($old, $event)) || $this->absenceOverlaps($new, $event)) {
                        $skipped++;
                    }
                } else {
                    $this->reconcileEvent($tenant, $event, $member, $periods);
                }
            }
            $this->audit($actor, $tenant, 'team_absences', $id, $old?->revision, $data['revision']);

            return ['id' => $id, 'skipped' => $skipped];
        });
    }

    public function reconcile(Tenant $tenant, object $event, ?int $only = null): void
    {
        $this->reconcileEvent($tenant, $event, $only);
    }

    private function absenceOverlaps(object $period, object $event): bool
    {
        if (($period->starts_at ?? null) !== null) {
            return Time::parse($period->starts_at)->lt(Time::parse($event->ends_at))
                && Time::parse($period->ends_at)->gt(Time::parse($event->starts_at));
        }
        $date = Time::parse($event->starts_at)->setTimezone('Europe/Zurich')->toDateString();
        return $period->starts_on <= $date && $period->ends_on >= $date;
    }

    private function reconcileEvent(Tenant $tenant, object $event, ?int $only = null, ?Collection $periods = null): void
    {
        if ($this->locked($event)) {
            return;
        }
        $date = Time::parse($event->starts_at)->setTimezone('Europe/Zurich')->toDateString();
        $roster = $this->roster($tenant, $event)->when($only, fn ($q) => $q->whereKey($only))->pluck('id');
        $existing = $this->table($tenant, 'team_participations')->where('event_id', $event->id)
            ->when($only, fn ($q) => $q->where('member_id', $only))->get()->keyBy('member_id');
        $ids = $roster->merge($existing->where('source', 'absence')->keys())->unique()->filter(fn ($id) => ! $only || $id === $only);
        $periods ??= $this->table($tenant, 'team_absences')->whereNull('deleted_at')->whereIn('member_id', $ids)
            ->where('starts_on', '<=', Time::parse($event->ends_at)->setTimezone('Europe/Zurich')->toDateString())
            ->where('ends_on', '>=', $date)->get();
        $absent = $periods->filter(fn ($period) => $this->absenceOverlaps($period, $event))->pluck('member_id')->all();
        $absent = array_fill_keys($absent, true);
        $rosterIds = array_fill_keys($roster->all(), true);
        foreach ($ids as $member) {
            $old = $existing[$member] ?? null;
            if ($old?->source === 'trainer' || $old?->status === 'NICHT_AUFGEBOT') {
                continue;
            }
            $query = $this->table($tenant, 'team_participations')->where('event_id', $event->id)->where('member_id', $member);
            if (isset($absent[$member], $rosterIds[$member])) {
                if ($old?->source === 'absence') {
                    continue;
                }
                $data = ['status' => 'ABWESEND', 'source' => 'absence', 'comment_encrypted' => null,
                    'original_status' => $old?->status, 'original_comment_encrypted' => $old?->comment_encrypted,
                    'revision' => ($old->revision ?? 0) + 1, 'updated_at' => now()->toIso8601String()];
                if ($old) {
                    $query->update($data);
                } else {
                    $query->insert($data + ['tenant_id' => $tenant->id, 'event_id' => $event->id, 'member_id' => $member]);
                }
            } elseif ($old?->source === 'absence') {
                if ($old->original_status === null) {
                    $query->delete();
                } else {
                    $query->update(['status' => $old->original_status, 'comment_encrypted' => $old->original_comment_encrypted,
                        'source' => 'manual', 'original_status' => null, 'original_comment_encrypted' => null, 'revision' => $old->revision + 1, 'updated_at' => now()->toIso8601String()]);
                }
            }
        }
    }

    public function audit(Account $actor, Tenant $tenant, string $type, int $id, ?int $before, int $after): void
    {
        // Audit metadata intentionally excludes health/absence reasons and participation comments.
        $this->table($tenant, 'object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => $type, 'object_id' => $id,
            'before_value' => $before ? json_encode(['revision' => $before]) : null, 'after_value' => json_encode(['revision' => $after])]);
    }

    public function message(Tenant $tenant, object $event, string $key): bool
    {
        $source = ['event_id' => $event->id, 'revision' => $event->revision, 'event_key' => $key];
        $log = $this->table($tenant, 'team_planning_messages');
        $inserted = (clone $log)->insertOrIgnore(['tenant_id' => $tenant->id] + $source);
        if (! $inserted) {
            return false;
        }
        $recipients = $this->notificationRecipients($tenant, $event)->pluck('a.id');
        $messages = app(MessageTemplateService::class)->renderForAccounts($tenant, $key, 'push', $this->notificationValues($tenant, $event), $recipients->all());
        foreach (array_filter($messages) as $account => $message) {
            $this->table($tenant, 'notifications')->insert(['tenant_id' => $tenant->id, 'account_id' => $account, 'title' => $message['title'], 'body' => $message['body'], 'object_type' => 'team_event', 'object_id' => $event->id]);
        }
        if (config('clubunio-mobile-push.enabled') && $messages) {
            $sourceId = (int) $log->where($source)->value('id');
            $this->queueNotificationPush($tenant, $event, 'team-event:'.$sourceId, array_keys(array_filter($messages)));
        }

        return true;
    }

    public function notificationValues(Tenant $tenant, object $event): array
    {
        return [
            'verein' => $tenant->name,
            'termin' => $event->title,
            'datum' => Time::parse($event->starts_at)->setTimezone('Europe/Zurich')->format('d.m.Y H:i'),
            'mannschaft' => $this->table($tenant, 'team_seasons')->where('id', $event->team_season_id)->value('label') ?? '',
        ];
    }

    public function notificationRecipients(Tenant $tenant, object $event, ?int $member = null)
    {
        $members = $this->roster($tenant, $event)->when($member !== null, fn ($q) => $q->whereKey($member))
            ->reorder()->select('clubora.members.id');
        $accounts = $this->table($tenant, 'tenant_accounts')->where('portal_enabled', true)->select('account_id');
        return DB::connection('clubunio')->table('clubora.account_member_links as l')
            ->join('clubora.accounts as a', 'a.id', '=', 'l.account_id')
            ->join('clubora.members as m', fn ($j) => $j->on('m.id', '=', 'l.member_id')->on('m.tenant_id', '=', 'l.tenant_id'))
            ->where('l.tenant_id', $tenant->id)->where('l.state', 'approved')->where('a.active', true)
            ->whereIn('l.member_id', $members)->whereIn('a.id', $accounts)
            ->where(fn ($q) => $q->where('l.kind', 'self')->orWhere(fn ($q) => app(ParentAccessPolicy::class)->scope($q, 'l', 'm', 'schedule')))
            ->distinct();
    }

    public function queueNotificationPush(Tenant $tenant, object $event, string $publication, array $recipientIds): int
    {
        if (! config('clubunio-mobile-push.enabled') || ! $recipientIds) return 0;

        $outbox = app(MobilePushOutbox::class);
        $count = 0;
        foreach (Account::whereIn('id', $recipientIds)->where('active', true)->where('api_only', false)->get() as $account) {
            $count += $outbox->enqueue($account, $tenant, 'planning', (int) $event->id, $publication);
        }

        return $count;
    }

    public function reminders(Tenant $tenant): int
    {
        return DB::connection('clubunio')->transaction(function () use ($tenant) {
            $this->lock($tenant);
            $count = 0;
            foreach ($this->table($tenant, 'team_events')->where('status', 'AKTIV')->where('starts_at', '>', now()->toIso8601String())
                ->where(fn ($query) => $query->where('starts_at', '<=', now()->addDay()->toIso8601String())
                    ->orWhereBetween('deadline_at', [now()->toIso8601String(), now()->addDay()->toIso8601String()]))->get() as $event) {
                if (Time::parse($event->starts_at)->lte(now()->addDay())) {
                    $count += (int) $this->message($tenant, $event, 'team.reminder');
                }
                if ($event->deadline_at && Time::parse($event->deadline_at)->isFuture() && Time::parse($event->deadline_at)->lte(now()->addDay())) {
                    $count += (int) $this->message($tenant, $event, 'team.deadline');
                }
            }

            return $count;
        });
    }
}
