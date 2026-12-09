<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{TeamSeason, Tenant, TrainingSlot};
use Carbon\CarbonImmutable as Time;

/** Local source facts only: never fetch SFV, never write planning records. */
class AutomaticTeamPlanningSources
{
    public function candidates(Tenant $tenant, TeamSeason $team, string $from, string $to, bool $includeTraining = true): array
    {
        abort_unless((int) $team->tenant_id === (int) $tenant->id, 404);
        validator(compact('from', 'to'), ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from'])->validate();
        if (Time::parse($from)->diffInDays(Time::parse($to)) > 30) $this->limit();
        $result = [...($includeTraining ? $this->trainingCandidates($tenant, $team, $from, $to) : []), ...$this->sfvCandidates($tenant, $team, $from, $to),
            ...array_filter($this->positiveCancellations($tenant, $team, $from, $to), fn ($entry) => $includeTraining || $entry['kind'] === 'sfv')];
        if (count($result) > $this->maximum()) $this->limit();
        return $result;
    }

    private function trainingCandidates(Tenant $tenant, TeamSeason $team, string $from, string $to): array
    {
        $projection = app(PitchPlanningProjection::class);
        $period = app(ActiveTrainingPlan::class)->period($tenant);
        if (! $period) return [];
        $slots = TrainingSlot::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('team_season_id', $team->id)
            ->where('period_id', $period->id)->where('active', true)->with(['weekday', 'teamSeason.team', 'teamSeason.season', 'field'])
            ->limit($this->maximum() + 1)->get()->keyBy('id');
        if ($slots->count() > $this->maximum()) $this->limit();
        if ($slots->isEmpty()) return [];
        $neutral = FacilityPlanningMode::neutral($tenant);
        $hasScenario = $slots->contains(fn ($slot) => $slot->field_id && ($slot->all_fields || $slot->without_main || $slot->synthetic_only));
        $variant = ! $neutral && $hasScenario ? app(SignageService::class)->trainingVariant($tenant) : null;
        $slots = $slots->filter(fn ($slot) => (! $slot->field_id || $slot->field?->active)
            && (! $slot->field_id || $neutral || ($variant && $slot->$variant)
                || (! $slot->all_fields && ! $slot->without_main && ! $slot->synthetic_only)));
        $entries = [];
        $schema = \Illuminate\Support\Facades\DB::connection('clubunio')->getSchemaBuilder();
        $exceptionRows = $schema->hasTable('clubora.pitch_training_exceptions')
            ? $projection->table('pitch_training_exceptions', $tenant)->whereIn('training_slot_id', $slots->keys())
                ->where(fn ($q) => $q->whereBetween('original_date', [$from, $to])->orWhereBetween('date', [$from, $to]))
                ->limit($this->maximum() + 1)->get() : collect();
        if ($exceptionRows->count() > $this->maximum()) $this->limit();
        $exceptions = $exceptionRows->groupBy('training_slot_id');
        $areaIds = $slots->pluck('area_id')->merge($exceptionRows->pluck('area_id'))->filter()->unique();
        $areas = $areaIds->isNotEmpty() && $schema->hasTable('clubora.pitch_areas')
            ? $projection->table('pitch_areas', $tenant)->whereIn('id', $areaIds)->get()->keyBy('id') : collect();
        // Regular and indoor slots can have no field and no signage scenario flags.
        // Recurrence and dated exceptions still use the same authoritative projection.
        foreach ($slots as $slot) {
            $own = ($exceptions->get($slot->id) ?? collect())->keyBy('original_date');
            $dates = [];
            for ($day = Time::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) $dates[] = $day->toDateString();
            foreach ($own as $exception) $dates[] = $exception->original_date;
            foreach (array_unique($dates) as $original) {
                if (! $projection->occurs($slot, $original)) continue;
                $exception = $own->get($original);
                if ($exception?->cancelled) continue;
                if ($slot->field_id) $entry = $projection->training($slot, $original, $exception, $areas);
                else $entry = $this->withoutField($slot, $original, $exception);
                if ($entry) $entries[$entry['key']] = $entry;
            }
        }
        $fieldLabels = \App\ClubUnio\Models\TrainingOption::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where('category', 'field')->where('active', true)->whereIn('id', collect($entries)->pluck('field_id')->filter()->unique())->pluck('name', 'id');
        $result = [];
        foreach ($entries as $entry) {
            $start = Time::parse($entry['starts_at_iso']);
            if ($entry['date'] < $from || $entry['date'] > $to || $start->lte(now())
                || $entry['date'] < substr((string) $team->season?->starts_on, 0, 10)
                || $entry['date'] > substr((string) $team->season?->ends_on, 0, 10)) continue;
            $slot = $slots[$entry['source_id']];
            $location = trim((string) $slot->hall) ?: (string) $slot->field?->name;
            if ($entry['field_id']) {
                if (! $fieldLabels->has($entry['field_id'])) continue;
                $location = $fieldLabels->get($entry['field_id']);
            }
            $result[] = ['key' => $entry['key'], 'kind' => 'training', 'source_id' => (int) $slot->id,
                'original_date' => $entry['original_date'], 'input' => $this->input((int) $team->id,
                    trans('automatic_planning.training_title', [], config('clubunio-languages.default', 'de')),
                    'TRAINING', $entry['starts_at_iso'], $entry['ends_at_iso'], $location)];
        }
        return $result;
    }

    private function sfvCandidates(Tenant $tenant, TeamSeason $team, string $from, string $to): array
    {
        $projection = app(PitchPlanningProjection::class);
        $result = [];
        $sfvTeam = (int) $team->team?->sfv_team_id;
        if ($sfvTeam && \Illuminate\Support\Facades\Schema::connection('clubunio')->hasTable('clubora.sfv_schedule')) {
            $matches = $projection->table('sfv_schedule', $tenant)->where(fn ($q) => $q->where('team_a_id', $sfvTeam)->orWhere('team_b_id', $sfvTeam))
                ->where('starts_at', '>=', Time::parse($from, 'Europe/Zurich')->toIso8601String())
                ->where('starts_at', '<', Time::parse($to, 'Europe/Zurich')->addDay()->toIso8601String())->orderBy('match_id')
                ->limit($this->maximum() + 1)->get();
            if ($matches->count() > $this->maximum()) $this->limit();
            foreach ($matches as $match) {
                if (! $match->match_id || Time::parse($match->starts_at)->lte(now())
                    || ! in_array(mb_strtolower(trim((string) $match->state)), ['angesetzt', 'neu angesetzt', 'noch nicht ausgetragen'], true)) continue;
                $type = mb_strtolower($match->match_type ?? '');
                $kind = str_contains($type, 'freundschaft') ? 'FREUNDSCHAFTSSPIEL' : (str_contains($type, 'cup') ? 'CUP' : (str_contains($type, 'turnier') ? 'TURNIER' : 'MEISTERSCHAFT'));
                $result[] = ['key' => 'sfv:'.$match->match_id, 'kind' => 'sfv', 'source_id' => (int) $match->id,
                    'match_id' => (int) $match->match_id, 'sfv_revision' => (int) $match->revision, 'original_date' => null,
                    'input' => $this->input((int) $team->id, $match->title, $kind, $match->starts_at,
                        Time::parse($match->starts_at)->addMinutes((int) config('automatic_planning.match_duration_minutes', 120))->toIso8601String(), $match->location)];
            }
        }
        return $result;
    }

    private function input(int $team, string $title, string $kind, string $start, string $end, ?string $location): array
    {
        $format = fn ($date) => Time::parse($date)->tz('Europe/Zurich')->format('Y-m-d\TH:i');
        return ['team_season_id' => $team, 'title' => $title, 'kind' => $kind, 'starts_at' => $format($start),
            'ends_at' => $format($end), 'deadline_at' => $format($start), 'location' => $location,
            'description' => null, 'mode' => 'ABMELDEN', 'status' => 'AKTIV', 'capacity' => null];
    }

    private function positiveCancellations(Tenant $tenant, TeamSeason $team, string $from, string $to): array
    {
        $db = \Illuminate\Support\Facades\DB::connection('clubunio');
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('clubora.automatic_team_planning_sources')) return [];
        $links = $db->table('clubora.automatic_team_planning_sources as a')
            ->join('clubora.team_events as e', fn ($j) => $j->on('e.tenant_id', '=', 'a.tenant_id')
                ->on('e.team_season_id', '=', 'a.team_season_id')->on('e.id', '=', 'a.event_id'))
            ->where('a.tenant_id', $tenant->id)->where('a.team_season_id', $team->id)->where('a.managed', true)
            ->where('e.starts_at', '>=', Time::parse($from, 'Europe/Zurich')->toIso8601String())
            ->where('e.starts_at', '<', Time::parse($to, 'Europe/Zurich')->addDay()->toIso8601String())
            ->limit($this->maximum() + 1)->get(['a.*']);
        if ($links->count() > $this->maximum()) $this->limit();
        $hasExceptions = $schema->hasTable('clubora.pitch_training_exceptions');
        $hasSfv = $schema->hasTable('clubora.sfv_schedule');
        $result = [];
        foreach ($links as $link) {
            $cancelled = false;
            if ($link->source_kind === 'training' && $hasExceptions) {
                $cancelled = $db->table('clubora.pitch_training_exceptions')->where('tenant_id', $tenant->id)
                    ->where('training_slot_id', $link->source_id)->where('original_date', $link->original_date)->where('cancelled', true)->exists();
            } elseif ($hasSfv && $link->source_kind === 'sfv' && preg_match('/^sfv:([1-9][0-9]*)$/D', $link->source_key, $match)) {
                $fact = $db->table('clubora.sfv_schedule')->where('tenant_id', $tenant->id)->where('id', $link->source_id)->where('match_id', $match[1])->first();
                // Only positively named cancellations, never missing facts or postponements.
                $cancelled = $fact && in_array(mb_strtolower(trim((string) $fact->state)), ['abgesagt', 'annulliert'], true);
            }
            if ($cancelled) $result[] = ['key' => $link->source_key, 'kind' => $link->source_kind,
                'source_id' => (int) $link->source_id, 'original_date' => $link->original_date, 'cancel' => true,
                'input' => ['team_season_id' => (int) $team->id]];
        }
        return $result;
    }

    private function maximum(): int
    {
        return max(1, min(1000, (int) config('automatic_planning.max_candidates', 1000)));
    }

    private function limit(): never
    {
        throw \Illuminate\Validation\ValidationException::withMessages(['automatic_planning' => trans('automatic_planning.range')]);
    }

    private function withoutField(TrainingSlot $slot, string $original, ?object $exception): ?array
    {
        if (! $slot->starts_at || ! $slot->ends_at) return null;
        $minutes = (int) Time::parse($slot->starts_at)->diffInMinutes(Time::parse($slot->ends_at), false);
        if ($minutes <= 0) $minutes += 1440;
        $date = $exception?->date ?? $original;
        $start = Time::parse($date.' '.($exception?->starts_at ?? $slot->starts_at), 'Europe/Zurich');
        return ['key' => 'training:'.$slot->id.':'.$original, 'source_id' => (int) $slot->id, 'original_date' => $original,
            'date' => $date, 'field_id' => $exception?->field_id, 'starts_at_iso' => $start->toIso8601String(),
            'ends_at_iso' => $start->addMinutes($exception?->duration_minutes ?? $minutes)->toIso8601String()];
    }
}
