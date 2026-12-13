<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\ClubEvent;
use App\ClubUnio\Models\Competition;
use App\ClubUnio\Models\FieldAvailability;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Models\TrainingSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class WebsiteEmbedData
{
    public const FEEDS = ['fixtures', 'training-times', 'teams', 'facility-status', 'membership', 'agenda', 'sponsors'];

    public function __construct(private readonly WebsiteTeamData $teams) {}

    public function rows(Tenant $tenant, string $feed, ?int $teamId, array $eventIds, array $sponsors): Collection
    {
        return match ($feed) {
            'fixtures' => $this->fixtures($tenant),
            'training-times' => $this->training($tenant, $teamId),
            'teams' => $this->teamList($tenant, $teamId),
            'facility-status' => $this->facilities($tenant),
            'membership' => collect(),
            'agenda' => $this->agenda($tenant, $eventIds),
            'sponsors' => collect($sponsors),
        };
    }

    private function fixtures(Tenant $tenant): Collection
    {
        $today = now('Europe/Zurich')->startOfDay();

        return Competition::where('tenant_id', $tenant->id)->where('active', true)->where('show_on_signage', true)
            ->whereBetween('plays_on', [$today->toDateString(), $today->copy()->addMonths(3)->toDateString()])
            ->with(['field' => fn ($query) => $query->where('tenant_id', $tenant->id)])
            ->orderBy('plays_on')->orderBy('starts_at')->orderBy('id')->limit(50)->get()
            ->map(fn ($row) => [
                'title' => $row->host_name.' – '.$row->guest_name,
                'date' => $row->plays_on?->format('Y-m-d'),
                'time' => $this->time($row->starts_at),
                'detail' => $row->field?->name,
            ]);
    }

    private function publishedTeams(Tenant $tenant, ?int $teamId): Builder
    {
        $season = $this->teams->season($tenant);

        return TeamSeason::where('tenant_id', $tenant->id)->where('season_id', $season?->id ?? 0)
            ->where('active', true)->whereHas('team', fn ($query) => $query->where('tenant_id', $tenant->id)->where('active', true))
            ->when($teamId !== null, fn ($query) => $query->where('team_id', $teamId));
    }

    private function teamList(Tenant $tenant, ?int $teamId): Collection
    {
        return $this->publishedTeams($tenant, $teamId)->with(['team', 'season'])->orderBy('id')->limit(50)->get()
            ->map(fn ($row) => ['title' => $row->team->name, 'detail' => $row->season->name]);
    }

    private function training(Tenant $tenant, ?int $teamId): Collection
    {
        $query = TrainingSlot::where('tenant_id', $tenant->id)->where('active', true)->where('website_visible', true)
            ->whereIn('team_season_id', $this->publishedTeams($tenant, $teamId)->select('id'))
            ->with(['teamSeason.team', 'weekday' => fn ($query) => $query->where('tenant_id', $tenant->id),
                'field' => fn ($query) => $query->where('tenant_id', $tenant->id)]);
        $this->teams->scopeTraining($query, $tenant);

        return $query->orderBy('weekday_id')->orderBy('starts_at')->orderBy('id')->limit(50)->get()
            ->map(fn ($row) => [
                'title' => $row->teamSeason->team->name,
                'detail' => $row->field?->name,
                'weekday' => $row->weekday?->name,
                'time' => $this->time($row->starts_at),
                'end_time' => $this->time($row->ends_at),
            ]);
    }

    private function facilities(Tenant $tenant): Collection
    {
        return FieldAvailability::where('tenant_id', $tenant->id)->where('active', true)
            ->whereHas('field', fn ($query) => $query->where('tenant_id', $tenant->id)->where('active', true))
            ->with(['field', 'status' => fn ($query) => $query->where('tenant_id', $tenant->id)])
            ->orderBy('id')->limit(50)->get()
            ->map(fn ($row) => ['title' => $row->field->name, 'detail' => $row->status?->active ? $row->status->name : null]);
    }

    private function agenda(Tenant $tenant, array $eventIds): Collection
    {
        if ($eventIds === []) {
            return collect();
        }

        return ClubEvent::where('tenant_id', $tenant->id)->where('active', true)->whereIn('id', $eventIds)
            ->where('starts_at', '>=', now('Europe/Zurich')->startOfDay()->utc())
            ->orderBy('starts_at')->orderBy('id')->get(['id', 'name', 'starts_at'])
            ->map(fn ($row) => [
                'title' => $row->name,
                'date' => $row->starts_at?->setTimezone('Europe/Zurich')->format('Y-m-d'),
                'time' => $row->starts_at?->setTimezone('Europe/Zurich')->format('H:i'),
            ]);
    }

    private function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D', $value)
            ? substr($value, 0, 5) : null;
    }
}
