<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AutomaticTeamPlanningService, TeamPlanningService};
use Carbon\CarbonImmutable as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Explicit presentation contract for the existing SVS matchcenter. No provider request. */
final class MobilePlanningFederationData
{
    public function query(Account $actor, Tenant $tenant)
    {
        $p = app(TeamPlanningService::class);
        $teams = $p->teams($actor, $tenant, true)->select(['id', 'team_id', 'season_id', 'label']);
        return DB::connection('clubunio')->query()->fromSub($teams, 'ts')
            ->join('clubora.seasons as season', fn ($j) => $j->on('season.id', '=', 'ts.season_id')->where('season.tenant_id', $tenant->id))
            ->join('clubora.teams as t', fn ($j) => $j->on('t.id', '=', 'ts.team_id')->where('t.tenant_id', $tenant->id)->where('t.active', true))
            ->join('clubora.sfv_schedule as sfv', fn ($j) => $j->where('sfv.tenant_id', $tenant->id)
                ->on(fn ($j) => $j->on('sfv.team_a_id', '=', 't.sfv_team_id')->orOn('sfv.team_b_id', '=', 't.sfv_team_id')))
            // Retain removed matches in the join, so they cannot become eligible new imports.
            ->leftJoinSub($p->table($tenant, 'team_events', true), 'event', fn ($j) => $j->on('event.team_season_id', '=', 'ts.id')->on('event.sfv_match_id', '=', 'sfv.match_id'))
            ->select(['ts.id as team_id', 'ts.label as team_label', 'sfv.id as schedule_id', 'sfv.match_id', 'sfv.revision as sfv_revision',
                'sfv.title', 'sfv.host_name', 'sfv.guest_name', 'sfv.starts_at', 'sfv.location', 'sfv.match_type', 'sfv.state',
                'event.id as event_id', 'event.revision as event_revision', 'event.deleted_at as event_deleted_at',
                'season.starts_on as season_start', 'season.ends_on as season_end']);
    }

    public function index(Request $request, Account $actor, Tenant $tenant): array
    {
        $d = $request->validate(['start' => 'nullable|integer|min:0|max:100000', 'recperpage' => 'nullable|integer|min:1|max:100',
            'TeamSaisonID' => 'nullable|integer|min:1', 'accepted' => 'nullable|boolean', 'includeOlder' => 'nullable|boolean', 'from' => 'nullable|date']);
        $query = $this->query($actor, $tenant);
        if (isset($d['TeamSaisonID'])) { $query->where('ts.id', $d['TeamSaisonID']); }
        if (isset($d['from'])) { $query->where('sfv.starts_at', '>=', Time::parse($d['from'], 'Europe/Zurich')->toIso8601String()); }
        elseif (! ($d['includeOlder'] ?? false)) { $query->where('sfv.starts_at', '>=', now()->toIso8601String()); }
        if (isset($d['accepted'])) {
            if ($d['accepted']) { $query->whereNotNull('event.id')->whereNull('event.deleted_at'); }
            else { $query->where(fn ($q) => $q->whereNull('event.id')->orWhereNotNull('event.deleted_at')); }
        }
        $total = (clone $query)->count();
        $p = app(TeamPlanningService::class);
        $sync = $p->teams($actor, $tenant, true, 'sync')->pluck('id')->all();
        $create = $p->teams($actor, $tenant, true, 'create')->pluck('id')->all();
        $update = $p->teams($actor, $tenant, true, 'update')->pluck('id')->all();
        $automatic = app(AutomaticTeamPlanningService::class)->enabledForTenant($tenant)
            ? DB::connection('clubunio')->table('clubora.automatic_team_planning_settings')->where('tenant_id', $tenant->id)
                ->where('enabled', true)->pluck('team_season_id')->map(fn ($id) => (int) $id)->all() : [];
        $rows = $query->orderByRaw('sfv.starts_at ASC NULLS LAST')->orderBy('sfv.match_id')->orderBy('ts.id')
            ->offset($d['start'] ?? 0)->limit($d['recperpage'] ?? 20)->get()->map(fn ($row) => [
                'matchId' => (int) $row->match_id, 'TeamSaisonID' => (int) $row->team_id, 'TeamSaisonLabel' => $row->team_label,
                'SFVRevision' => (int) $row->sfv_revision, 'EventRevision' => (int) ($row->event_revision ?? 0),
                'teamNameA' => $row->host_name ?? $row->title, 'teamNameB' => $row->guest_name ?? '',
                'matchDate' => $row->starts_at, 'stadiumPlaygroundName' => $row->location ?? '',
                'matchTypeName' => $row->match_type ?? '', 'matchStateName' => $row->state ?? '',
                'Accepted' => $row->event_id !== null && $row->event_deleted_at === null, 'Removed' => $row->event_deleted_at !== null,
                'AutomaticPlanningEnabled' => in_array((int) $row->team_id, $automatic, true),
                'PlanningState' => $this->state($row, in_array((int) $row->team_id, $automatic, true)),
                'CanAccept' => $row->starts_at !== null && $row->event_deleted_at === null
                    && ! in_array($this->state($row, in_array((int) $row->team_id, $automatic, true)), ['pending', 'review', 'removed'], true)
                    && in_array((int) $row->team_id, $sync, true)
                    && in_array((int) $row->team_id, $row->event_id ? $update : $create, true),
            ])->all();
        return ['success' => true, 'Verbandsspiele' => $rows, 'totalRecordCount' => $total];
    }

    /** Stable status codes, never a successful-job claim based on last_scanned_at. */
    private function state(object $row, bool $automatic): string
    {
        if ($row->event_deleted_at !== null) return 'removed';
        if ($row->event_id !== null) return 'accepted';
        if (! $row->starts_at) return 'review';
        $start = Time::parse($row->starts_at)->tz('Europe/Zurich');
        $date = $start->toDateString();
        if ($date < substr((string) $row->season_start, 0, 10) || $date > substr((string) $row->season_end, 0, 10)
            || $start->isPast()
            || ! in_array(mb_strtolower(trim($row->state ?? '')), ['angesetzt', 'neu angesetzt', 'noch nicht ausgetragen'], true)) return 'review';
        return $automatic ? 'pending' : 'manual';
    }
}
