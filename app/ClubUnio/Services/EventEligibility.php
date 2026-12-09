<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{ClubEvent, Member, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EventEligibility
{
    public function enabledFor(int $tenant): bool
    {
        return config('clubunio-event-eligibility.enabled', false) === true
            && in_array($tenant, config('clubunio-event-eligibility.tenant_ids', []), true);
    }

    public function targets(ClubEvent $event)
    {
        return DB::connection('clubunio')->table('clubora.event_eligibility_targets')
            ->where('tenant_id', $event->tenant_id)->where('event_id', $event->id);
    }

    public function restricted(ClubEvent $event): bool
    {
        // team_id is organizational context, not a newly imposed registration rule.
        return $event->eligibility_configured && $event->eligibility_audience === 'teams';
    }

    public function timezone(ClubEvent $event): string
    {
        return app(ClubhouseHours::class)->timezone(Tenant::findOrFail($event->tenant_id));
    }

    public function eventDay(ClubEvent $event): ?CarbonImmutable
    {
        return $event->starts_at?->setTimezone($this->timezone($event))->startOfDay();
    }

    /** Only stable reason codes leave this service, never a birth date or calculated age. */
    public function reason(ClubEvent $event, Member $member): ?string
    {
        if ((int) $event->tenant_id !== (int) $member->tenant_id) return 'unavailable';
        if (! $this->enabledFor((int) $event->tenant_id)) return null;
        if (! $event->eligibility_configured) return null;
        if (! $event->active || $member->getRawOriginal('archived_at') !== null) return 'unavailable';
        $status = $member->status;
        if (! $status || (int) $status->tenant_id !== (int) $event->tenant_id || ! $status->active || $status->ends_membership) return 'unavailable';

        $day = $this->eventDay($event);
        if ($day && $day->lt(CarbonImmutable::now($day->timezone)->startOfDay())) return 'past';
        $exit = $member->getRawOriginal('exit_date');
        $today = CarbonImmutable::now($day?->timezone ?? 'Europe/Zurich')->toDateString();
        if ($exit && ($exit <= $today || ($day && $exit <= $day->toDateString()))) return 'unavailable';

        if ($event->minimum_age !== null) {
            if (! $day) return 'date_required';
            $raw = $member->getRawOriginal('birth_date');
            // Do not use Carbon's permissive date parser (e.g. February 30).
            if (! is_string($raw) || ! preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $raw, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) return 'birth_date_required';
            $birth = CarbonImmutable::createFromFormat('!Y-m-d', $raw, $day->timezone);
            if (! $birth || $birth->gt(CarbonImmutable::now($day->timezone)->startOfDay())) return 'birth_date_required';
            // No overflow: a leap-day birthday falls on February 28 in a non-leap year.
            if ($birth->addYearsNoOverflow((int) $event->minimum_age)->gt($day)) return 'minimum_age';
        }

        if ($this->restricted($event)) {
            $date = $day?->toDateString() ?? $today;
            $teams = $this->validTeamSeasons($event, $date);
            if ($event->eligibility_audience === 'teams') {
                $teams->whereIn('ts.id', $this->targets($event)->select('team_season_id'));
            }
            $ids = $teams->pluck('ts.id');
            foreach (['team_players', 'team_staff'] as $table) {
                if (DB::connection('clubunio')->table('clubora.'.$table)
                    ->where('tenant_id', $event->tenant_id)->where('member_id', $member->id)
                    ->where('active', true)->whereIn('team_season_id', $ids)->exists()) return null;
            }
            return 'audience';
        }

        return null;
    }

    public function validTeamSeasons(ClubEvent $event, string $date)
    {
        return DB::connection('clubunio')->table('clubora.team_seasons as ts')
            ->join('clubora.teams as t', fn ($j) => $j->on('t.id', '=', 'ts.team_id')->on('t.tenant_id', '=', 'ts.tenant_id'))
            ->join('clubora.seasons as s', fn ($j) => $j->on('s.id', '=', 'ts.season_id')->on('s.tenant_id', '=', 'ts.tenant_id'))
            ->where('ts.tenant_id', $event->tenant_id)->where('ts.season_id', $event->season_id)
            ->where('ts.active', true)->where('t.active', true)->where('s.active', true)
            ->where(fn ($q) => $q->whereNull('s.starts_on')->orWhere('s.starts_on', '<=', $date))
            ->where(fn ($q) => $q->whereNull('s.ends_on')->orWhere('s.ends_on', '>=', $date));
    }

    public function assertEligible(ClubEvent $event, Member $member): void
    {
        if ($reason = $this->reason($event, $member)) {
            throw ValidationException::withMessages(['eligibility' => trans('event_eligibility.'.$reason)]);
        }
    }

    /** Called inside the guest model's transaction, including generic API/dossier writes. */
    public function assertRegistration(int $tenant, int $event, int $member): void
    {
        if (! $this->enabledFor($tenant)) return;
        Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
        $event = ClubEvent::withoutGlobalScopes()->where('tenant_id', $tenant)->lockForUpdate()->findOrFail($event);
        $member = Member::withoutGlobalScopes()->where('tenant_id', $tenant)->lockForUpdate()->findOrFail($member);
        $this->assertEligible($event, $member);
    }

    public function hint(ClubEvent $event): string
    {
        if (! $this->enabledFor((int) $event->tenant_id) || ! $event->eligibility_configured) return '';
        $parts = [];
        if ($event->minimum_age !== null) $parts[] = trans('event_eligibility.age_hint', ['age' => $event->minimum_age]);
        if ($this->restricted($event)) $parts[] = trans('event_eligibility.team_hint');
        return implode(' ', $parts);
    }
}
