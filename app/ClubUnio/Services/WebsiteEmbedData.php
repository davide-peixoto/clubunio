<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\ClubEvent;
use App\ClubUnio\Models\Competition;
use App\ClubUnio\Models\ClubFunction;
use App\ClubUnio\Models\FieldAvailability;
use App\ClubUnio\Models\TeamPlayer;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\TeamStaff;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Models\TrainingSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class WebsiteEmbedData
{
    public const FEEDS = [
        'fixtures', 'training-times', 'teams', 'facility-status', 'membership', 'agenda', 'sponsors',
        'team-detail', 'trainers', 'board', 'officials', 'results', 'match-centre',
    ];

    public function __construct(
        private readonly WebsiteTeamData $teams,
        private readonly WebsiteOrganisationData $organisation,
        private readonly MemberAccessService $members,
        private readonly SocialStudioData $social,
    ) {}

    public function sections(Tenant $tenant, string $feed, ?int $teamId, array $publication): array
    {
        if ($feed === 'team-detail') {
            $teams = $this->publishedTeams($tenant, $teamId)->with(['team', 'season'])->limit(2)->get();
            abort_unless($teams->count() === 1, 404);
            $team = $teams->first();

            return [
                'summary' => collect([['title' => $team->team->name, 'detail' => $team->season->name,
                    'photo' => $publication['team_photo']]]),
                'trainers' => $this->teamPeople($tenant, $teamId, $publication['staff_assignment_ids'], true),
                'squad' => $this->teamPeople($tenant, $teamId, $publication['player_assignment_ids'], false),
                'training-times' => $this->training($tenant, $teamId),
                'fixtures' => $this->fixtures($tenant, $publication['fixture_ids']),
                'results' => $this->results($tenant, $publication['result_ids']),
                'sponsors' => collect($publication['sponsors']),
            ];
        }

        if ($feed === 'match-centre') {
            return [
                'fixtures' => $this->fixtures($tenant, $publication['fixture_ids']),
                'results' => $this->results($tenant, $publication['result_ids']),
            ];
        }

        $rows = match ($feed) {
            'fixtures' => $this->fixtures($tenant),
            'training-times' => $this->training($tenant, $teamId),
            'teams' => $this->teamList($tenant, $teamId, $publication['team_links']),
            'facility-status' => $this->facilities($tenant),
            'membership' => collect(),
            'agenda' => $this->agenda($tenant, $publication['event_ids']),
            'sponsors' => collect($publication['sponsors']),
            'trainers' => $this->teamPeople($tenant, $teamId, $publication['staff_assignment_ids'], true),
            'board', 'officials' => $this->organisationPeople($tenant, $publication['function_assignment_ids'], $feed === 'board'),
            'results' => $this->results($tenant, $publication['result_ids']),
        };

        return ['summary' => $rows];
    }

    private function fixtures(Tenant $tenant, ?array $fixtureIds = null): Collection
    {
        if ($fixtureIds === []) {
            return collect();
        }

        $today = now('Europe/Zurich')->startOfDay();

        return Competition::where('tenant_id', $tenant->id)->where('active', true)->where('show_on_signage', true)
            ->when($fixtureIds !== null, fn ($query) => $query->whereIn('id', $fixtureIds))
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

    private function results(Tenant $tenant, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $matches = Competition::where('tenant_id', $tenant->id)->where('active', true)->where('show_on_signage', true)
            ->whereNotNull('plays_on')->where('plays_on', '<=', now('Europe/Zurich')->toDateString())
            ->whereIn('id', $ids)->orderByDesc('plays_on')->orderByDesc('id')->get(['id', 'plays_on']);
        return $matches->groupBy(fn ($match) => $match->plays_on->toDateString())
            ->flatMap(function (Collection $matches, string $date) use ($tenant): Collection {
                // Use Social Studio's fixture snapshot check so a score disappears if its fixture was changed.
                $current = collect($this->social->fixtures($tenant, $date, $matches->pluck('id')->all()))->keyBy('id');

                return $matches->map(fn ($match) => $current->get($match->id))
                    ->filter(fn ($match) => ($match['score'] ?? null) !== null)
                    ->map(fn ($match) => [
                        'title' => $match['home'].' – '.$match['away'],
                        'date' => $match['date'],
                        'detail' => implode(':', $match['score']),
                    ]);
            })->values();
    }

    private function teamList(Tenant $tenant, ?int $teamId, array $links): Collection
    {
        return $this->publishedTeams($tenant, $teamId)->with(['team', 'season'])->orderBy('id')->limit(50)->get()
            ->map(fn ($row) => [
                'title' => $row->team->name,
                'detail' => $row->season->name,
                'link' => $links[$row->team_id] ?? null,
            ]);
    }

    private function teamPeople(Tenant $tenant, ?int $teamId, array $ids, bool $staff): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $query = ($staff ? TeamStaff::query() : TeamPlayer::query())
            ->where('tenant_id', $tenant->id)->where('active', true)->whereIn('id', $ids)
            ->whereIn('team_season_id', $this->publishedTeams($tenant, $teamId)->select('id'))
            ->whereIn('member_id', $this->members->activeMembers($tenant)->select('id'))
            ->with(['member' => fn ($query) => $query->withoutGlobalScopes()->where('tenant_id', $tenant->id)
                ->select('id', 'first_name', 'last_name'), 'teamSeason.team']);
        if ($staff) {
            $staffFunction = fn ($query) => $query->where('tenant_id', $tenant->id)->where('active', true);
            $query->whereHas('staffFunction', $staffFunction)->with(['staffFunction' => $staffFunction]);
        }

        return $query->orderBy('team_season_id')->orderBy('id')->get()
            ->filter(fn ($row) => $row->member !== null && $row->teamSeason?->team !== null
                && (! $staff || $row->staffFunction !== null))
            ->map(function ($row) use ($staff, $teamId): array {
                $last = trim($row->member->last_name ?? '');
                if (! $staff && $last !== '') {
                    $last = mb_substr($last, 0, 1).'.';
                }

                return [
                    'title' => trim($row->member->first_name.' '.$last),
                    'detail' => $staff ? $row->staffFunction->name : null,
                    'group' => $teamId === null ? $row->teamSeason->team->name : null,
                ];
            })->where('title', '!=', '')->values();
    }

    private function organisationPeople(Tenant $tenant, array $ids, bool $board): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return $this->organisation->query($tenant)->whereIn('id', $ids)
            ->whereIn('club_function_id', ClubFunction::where('tenant_id', $tenant->id)
                ->where('is_board', $board)->select('id'))
            ->orderBy('id')->get()->filter(fn ($row) => $row->member !== null && $row->clubFunction !== null)
            ->map(function ($row): array {
                $person = $this->organisation->row($row);

                return ['title' => $person['name'], 'detail' => $person['role']];
            })->where('title', '!=', '')->values();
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
