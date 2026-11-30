<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Api\ApiContext;
use App\ClubUnio\Api\ApiTokenService;
use App\ClubUnio\Models\Competition;
use App\ClubUnio\Models\FieldAvailability;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\TrainingSlot;
use App\ClubUnio\Services\WebsiteTeamData;
use App\ClubUnio\Services\WebsiteOrganisationData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class WebsiteApiController
{
    public function index(Request $request, string $feed)
    {
        /** @var ApiContext $context */
        $context = $request->attributes->get('clubunio.api.context');
        [$module, $function] = ApiTokenService::WEBSITE['website:'.$feed.':read'];
        $context->authorize('website:'.$feed.':read', $module, $function);
        abort_if(array_diff(array_keys($request->query()), ['page', 'per_page', 'season_id', 'team_id', 'from', 'to']), 422);
        $input = Validator::make($request->query(), ['page' => 'sometimes|integer|min:1|max:10000',
            'per_page' => 'sometimes|integer|min:1|max:100', 'season_id' => 'sometimes|integer|min:1',
            'team_id' => 'sometimes|integer|min:1',
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => ['sometimes', 'date_format:Y-m-d', ...($request->has('from') ? ['after_or_equal:from'] : [])]])->validate();
        $tenant = $context->tenant->id;
        $projection = app(WebsiteTeamData::class);
        $season = in_array($feed, ['teams', 'training-times'], true) ? $projection->season($context->tenant) : null;
        if (isset($input['season_id']) && in_array($feed, ['teams', 'training-times'], true)) {
            abort_unless($season && (int) $input['season_id'] === (int) $season->id, 422);
        }
        if ($feed === 'teams') {
            $query = TeamSeason::where('tenant_id', $tenant)->where('active', true)
                ->whereHas('team', fn ($q) => $q->where('tenant_id', $tenant)->where('active', true))
                ->whereHas('season', fn ($q) => $q->where('tenant_id', $tenant)->where('active', true))
                ->with(['team', 'season']);
            $query->where('season_id', $season?->id ?? 0);
            if (isset($input['team_id'])) $query->where('team_id', $input['team_id']);
            $map = fn ($row) => $projection->team($row, $context->tenant, isset($input['team_id']));
        } elseif ($feed === 'fixtures') {
            $query = Competition::where('tenant_id', $tenant)->where('active', true)->where('show_on_signage', true)
                ->whereBetween('plays_on', [$input['from'] ?? now('Europe/Zurich')->toDateString(), $input['to'] ?? now('Europe/Zurich')->addMonths(3)->toDateString()])
                ->orderBy('plays_on')->orderBy('starts_at')
                ->with(['field', 'hostRoom', 'guestRoom']);
            $map = fn ($row) => ['id' => $row->id, 'date' => $row->plays_on?->format('Y-m-d'), 'time' => $row->starts_at,
                'host' => $row->host_name, 'guest' => $row->guest_name, 'host_club_number' => $row->host_club_number,
                'guest_club_number' => $row->guest_club_number, 'field' => $row->field?->name,
                'host_room' => $row->hostRoom?->name, 'guest_room' => $row->guestRoom?->name];
        } elseif ($feed === 'training-times') {
            $query = TrainingSlot::where('tenant_id', $tenant)->where('active', true)->where('website_visible', true)
                ->whereHas('teamSeason', fn ($q) => $q->where('tenant_id', $tenant)->where('active', true)
                    ->whereHas('team', fn ($q) => $q->where('tenant_id', $tenant)->where('active', true))
                    ->whereHas('season', fn ($q) => $q->where('tenant_id', $tenant)->where('active', true)))
                ->with(['teamSeason.team', 'weekday', 'period', 'field', 'room']);
            $query->whereHas('teamSeason', fn ($q) => $q->where('season_id', $season?->id ?? 0)
                ->when(isset($input['team_id']), fn ($q) => $q->where('team_id', $input['team_id'])));
            $projection->scopeTraining($query, $context->tenant);
            $map = fn ($row) => ['id' => $row->id, 'team_season_id' => $row->team_season_id, 'team' => $row->teamSeason?->team?->name,
                'weekday' => $row->weekday?->name, 'period' => $row->period?->name, 'starts_at' => $row->starts_at, 'ends_at' => $row->ends_at,
                'field' => $row->field?->name, 'hall' => $row->hall, 'room' => $row->room?->name];
        } elseif ($feed === 'organisation') {
            abort_if(array_diff(array_keys($request->query()), ['page', 'per_page']), 422);
            $organisation = app(WebsiteOrganisationData::class);
            $query = $organisation->query($context->tenant);
            $map = fn ($row) => $organisation->row($row);
        } else {
            $query = FieldAvailability::where('tenant_id', $tenant)->where('active', true)
                ->whereHas('field', fn ($q) => $q->where('tenant_id', $tenant)->where('active', true))
                ->with(['field', 'status']);
            $map = fn ($row) => ['id' => $row->id, 'field' => $row->field?->name, 'status' => $row->status?->name,
                'blocks_training' => ! $row->status?->active || $row->status->blocks_training];
        }
        $page = $query->orderBy('id')->paginate($input['per_page'] ?? 30);

        return response()->json(['data' => $page->getCollection()->map($map)->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }
}
