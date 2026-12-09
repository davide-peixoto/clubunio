<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Models\TrainingSlot;
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Synchronize only explicitly linked, dated occurrences; never infer ownership from names or times. */
class TeamTrainingOccurrenceService
{
    public function synchronize(Account $actor, Tenant $tenant, object $before, object $after): void
    {
        $wasCancelled = $before->status === 'ABGESAGT' || ! empty($before->deleted_at);
        $cancelled = $after->status === 'ABGESAGT' || ! empty($after->deleted_at);
        if ($wasCancelled === $cancelled) {
            return;
        }
        $db = DB::connection('clubunio');
        if (! Schema::connection('clubunio')->hasTable('clubora.automatic_team_planning_sources')) {
            return;
        }
        $links = $db->table('clubora.automatic_team_planning_sources')->where('tenant_id', $tenant->id)
            ->where('event_id', $before->id)->where('source_kind', 'training')->lockForUpdate()->get();
        if ($links->isEmpty()) {
            return;
        }
        if ($db->transactionLevel() === 0) {
            throw new \LogicException('Linked training writes require the team planning transaction and tenant lock.');
        }
        abort_if(request()->attributes->get('clubunio_impersonation'), 403);
        $this->require($links->count() === 1 && $before->kind === 'TRAINING' && $after->kind === 'TRAINING'
            && (int) $before->tenant_id === (int) $tenant->id && (int) $after->tenant_id === (int) $tenant->id
            && (int) $before->id === (int) $after->id
            && (int) $before->team_season_id === (int) $after->team_season_id, 'source_changed');
        $link = $links->sole();
        $this->require((int) $link->team_season_id === (int) $before->team_season_id
            && is_string($link->original_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $link->original_date)
            && $link->source_key === 'training:'.$link->source_id.':'.$link->original_date, 'source_changed');
        $slot = TrainingSlot::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            ->where('team_season_id', $before->team_season_id)->where('active', true)
            ->with(['weekday', 'teamSeason.team', 'teamSeason.season'])->lockForUpdate()->find($link->source_id);
        $projection = app(PitchPlanningProjection::class);
        $this->require($slot && $projection->occurs($slot, $link->original_date), 'source_changed');
        $this->require(Schema::connection('clubunio')->hasTable('clubora.pitch_training_exceptions'), 'not_ready');
        $exceptions = $projection->table('pitch_training_exceptions', $tenant)->where('training_slot_id', $slot->id)
            ->where('original_date', $link->original_date);
        $exception = (clone $exceptions)->lockForUpdate()->first();
        // Fieldless indoor appointments have no spatial capacity to release.
        if (! ($exception?->field_id ?? $slot->field_id)) {
            return;
        }
        $this->require($projection->ready(), 'not_ready');
        $entry = $projection->training($slot, $link->original_date, $exception);
        $this->require($entry !== null && $entry['key'] === $link->source_key, 'source_changed');
        if ($cancelled && $exception?->cancelled) {
            // Source-to-team synchronization must remain possible after a planner move/cancellation.
            // There is no new capacity change here and no claim on the planner's cancellation.
            return;
        }
        $journal = $projection->table('object_changes', $tenant)->where('object_type', 'team_training_occurrence')
            ->where('object_id', $before->id)->orderByDesc('id')->first();
        $decoded = $journal ? json_decode($journal->after_value, true) : null;
        $proof = is_array($decoded) ? $decoded : null;
        $this->require($this->trustedOrigin($tenant, $before, $link, $proof), 'untrusted_source');
        $this->require($this->sameTime($cancelled ? $before : $after, $entry), 'source_changed');
        // A second active team appointment cannot lose its reservation through this one.
        $others = $db->table('clubora.automatic_team_planning_sources as a')
            ->join('clubora.team_events as e', fn ($join) => $join->on('e.tenant_id', '=', 'a.tenant_id')
                ->on('e.id', '=', 'a.event_id')->on('e.team_season_id', '=', 'a.team_season_id'))
            ->where('a.tenant_id', $tenant->id)->where('a.source_kind', 'training')->where('a.source_id', $slot->id)
            ->where('a.original_date', $link->original_date)->where('e.id', '<>', $before->id)->where('e.status', 'AKTIV');
        if (Schema::connection('clubunio')->hasColumn('clubora.team_events', 'deleted_at')) {
            $others->whereNull('e.deleted_at');
        }
        $this->require(! $others->exists(), 'shared_source');
        if (! $cancelled) {
            $this->require($exception && $exception->cancelled, 'restore_changed');
            $this->require(is_array($proof) && ($proof['cancelled'] ?? false) === true
                && ($proof['source_key'] ?? null) === $entry['key']
                && (int) ($proof['exception_id'] ?? 0) === (int) $exception->id
                && (int) ($proof['exception_revision'] ?? 0) === (int) $exception->revision
                && (int) ($proof['slot_revision'] ?? 0) === (int) $slot->revision
                && is_string($proof['exception_hash'] ?? null)
                && hash_equals($proof['exception_hash'], $this->exceptionHash($exception))
                && is_string($proof['event_placement_hash'] ?? null)
                && hash_equals($proof['event_placement_hash'], $this->placementHash($after)), 'restore_changed');
            $this->require(Time::parse($entry['starts_at_iso'])->isFuture(), 'restore_past');
            $field = $projection->table('training_options', $tenant)->where('id', $entry['field_id'])
                ->where('category', 'field')->where('active', true)->exists();
            $this->require($field && (! $exception->area_id || $projection->table('pitch_areas', $tenant)
                ->where('id', $exception->area_id)->where('field_id', $entry['field_id'])->exists()), 'restore_conflict');
            $this->require(PitchPlanningGeometry::conflicts($entry,
                $projection->entries($tenant, $entry['date'], Time::parse($entry['ends_at_iso'])->tz('Europe/Zurich')->toDateString()),
                $projection->fields($tenant)) === [], 'restore_conflict');
        }
        $beforeEntry = array_replace($entry, ['status' => $exception?->cancelled ? 'cancelled' : 'approved']);
        $data = array_intersect_key($entry, array_flip(['date', 'starts_at', 'duration_minutes', 'field_id', 'area_id']));
        $data += ['cancelled' => $cancelled, 'revision' => (int) ($exception?->revision ?? 0) + 1,
            'updated_at' => now()->toIso8601String()];
        if ($exception) {
            $exceptions->where('id', $exception->id)->update($data);
        } else {
            $exceptions->insert($data + ['tenant_id' => $tenant->id, 'training_slot_id' => $slot->id,
                'original_date' => $link->original_date, 'created_at' => now()->toIso8601String()]);
        }
        $saved = (clone $exceptions)->firstOrFail();
        $afterEntry = array_replace($projection->training($slot, $link->original_date, $saved),
            ['status' => $cancelled ? 'cancelled' : 'approved']);
        if (! $cancelled) {
            // A period/scenario change must not reactivate a team event with no effective booking.
            $visible = collect($projection->entries($tenant, $afterEntry['date'], $afterEntry['date']))
                ->firstWhere('key', $afterEntry['key']);
            $this->require($visible !== null && $visible['status'] === 'approved'
                && $visible['field_id'] === $afterEntry['field_id'] && $visible['area_id'] === $afterEntry['area_id']
                && $visible['starts_at_iso'] === $afterEntry['starts_at_iso']
                && $visible['ends_at_iso'] === $afterEntry['ends_at_iso'], 'restore_changed');
        }
        $projection->table('object_changes', $tenant)->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'object_type' => 'team_training_occurrence', 'object_id' => $before->id,
            'before_value' => $exception ? json_encode((array) $exception, JSON_THROW_ON_ERROR) : null,
            'after_value' => json_encode(['source_key' => $entry['key'], 'exception_id' => (int) $saved->id,
                'exception_revision' => (int) $saved->revision, 'slot_revision' => (int) $slot->revision,
                'cancelled' => $cancelled, 'exception_hash' => $this->exceptionHash($saved),
                'trusted_origin' => true, 'link_id' => (int) $link->id,
                'event_placement_hash' => $this->placementHash($cancelled ? $before : $after)], JSON_THROW_ON_ERROR)]);
        app(PitchPlanningService::class)->recordLinkedTrainingChange($actor, $tenant, $beforeEntry, $afterEntry,
            $cancelled ? 'cancelled' : 'created');
        app(PlanningChangeSignal::class)->changed($tenant);
    }

    private function sameTime(object $event, array $entry): bool
    {
        return Time::parse($event->starts_at)->equalTo(Time::parse($entry['starts_at_iso']))
            && Time::parse($event->ends_at)->equalTo(Time::parse($entry['ends_at_iso']));
    }

    private function trustedOrigin(Tenant $tenant, object $event, object $link, ?array $proof): bool
    {
        if ((bool) ($link->managed ?? false)) {
            return true;
        }
        if (($proof['trusted_origin'] ?? false) === true && ($proof['source_key'] ?? null) === $link->source_key
            && (int) ($proof['link_id'] ?? 0) === (int) $link->id) {
            return true;
        }
        if (! Schema::connection('clubunio')->hasTable('clubora.automatic_team_planning_events')) {
            return false;
        }
        $creation = DB::connection('clubunio')->table('clubora.automatic_team_planning_events')
            ->where('tenant_id', $tenant->id)->where('team_season_id', $event->team_season_id)
            ->where('source_key', $link->source_key)->where('operation', 'create')->limit(2)->get(['data']);
        if ($creation->count() !== 1) {
            return false;
        }
        $data = json_decode($creation->sole()->data, true);

        return is_array($data) && (int) ($data['event_id'] ?? 0) === (int) $event->id;
    }

    private function placementHash(object $event): string
    {
        return hash('sha256', json_encode([(int) $event->id, (int) $event->tenant_id, (int) $event->team_season_id,
            (string) $event->kind, Time::parse($event->starts_at)->timestamp, Time::parse($event->ends_at)->timestamp,
            (string) ($event->location ?? '')], JSON_THROW_ON_ERROR));
    }

    private function exceptionHash(object $row): string
    {
        $values = [];
        foreach (['tenant_id', 'training_slot_id', 'original_date', 'date', 'starts_at', 'duration_minutes', 'field_id', 'area_id', 'revision'] as $field) {
            $values[$field] = $row->$field === null ? null : (string) $row->$field;
        }
        $values['cancelled'] = (bool) $row->cancelled;

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    private function require(bool $condition, string $key): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['status' => trans('team_training_occurrences.'.$key)]);
        }
    }
}
