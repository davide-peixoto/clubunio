<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, ClubEvent, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

final class EventEligibilitySettings
{
    public function snapshot(ClubEvent $event): array
    {
        $rules = app(EventEligibility::class);
        return ['revision' => (int) $event->revision, 'starts_at' => $event->starts_at?->toIso8601String(),
            'minimum_age' => $event->minimum_age, 'eligibility_audience' => $rules->restricted($event) ? 'teams' : 'all',
            'team_season_ids' => $rules->targets($event)->orderBy('team_season_id')->pluck('team_season_id')->map(fn ($id) => (int) $id)->all()];
    }

    public function save(Account $actor, Tenant $tenant, int $id, array $input): ClubEvent
    {
        abort_unless(app(EventEligibility::class)->enabledFor((int) $tenant->id), 503);
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            app(ModulePermissionService::class)->authorize($actor->fresh(), $tenant, 'events', 'update');
            $event = ClubEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
            $data = Validator::make($input, ['revision' => 'required|integer|min:0',
                'starts_at' => 'present|nullable|date', 'minimum_age' => 'present|nullable|integer|min:0|max:120',
                'eligibility_audience' => 'required|in:all,teams', 'team_season_ids' => 'present|array|max:100',
                'team_season_ids.*' => 'required|integer|min:1|distinct'], [], trans('event_eligibility.fields'))->validate();
            if (array_diff(array_keys($input), array_keys($data))) {
                throw ValidationException::withMessages(['eligibility' => trans('event_eligibility.invalid_settings')]);
            }
            abort_unless((int) $event->revision === (int) $data['revision'], 409, trans('event_eligibility.revision_conflict'));
            $rules = app(EventEligibility::class);
            $before = $this->snapshot($event) + ['configured' => (bool) $event->eligibility_configured];
            $event->starts_at = $data['starts_at'] ? CarbonImmutable::parse($data['starts_at'], $rules->timezone($event))->utc() : null;
            if ($data['minimum_age'] !== null && ! $event->starts_at) {
                throw ValidationException::withMessages(['starts_at' => trans('event_eligibility.date_required')]);
            }
            $ids = array_map('intval', $data['team_season_ids']);
            if ($data['eligibility_audience'] === 'all') {
                if ($ids) throw ValidationException::withMessages(['team_season_ids' => trans('event_eligibility.invalid_settings')]);
            } else {
                $date = $rules->eventDay($event)?->toDateString() ?? now($rules->timezone($event))->toDateString();
                if (! $ids || $rules->validTeamSeasons($event, $date)->whereIn('ts.id', $ids)->count() !== count($ids)) {
                    throw ValidationException::withMessages(['team_season_ids' => trans('event_eligibility.invalid_targets')]);
                }
            }
            $event->forceFill(['minimum_age' => $data['minimum_age'], 'eligibility_audience' => $data['eligibility_audience'],
                'eligibility_configured' => true, 'revision' => $event->revision + 1])->save();
            $rules->targets($event)->delete();
            foreach ($ids as $target) $rules->targets($event)->insert(['tenant_id' => $tenant->id, 'event_id' => $id, 'team_season_id' => $target]);
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'event_eligibility', 'object_id' => $id, 'before_value' => json_encode($before, JSON_THROW_ON_ERROR),
                'after_value' => json_encode($this->snapshot($event) + ['configured' => true], JSON_THROW_ON_ERROR)]);
            return $event;
        });
    }
}
