<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Mobile\MobileSeasonScope;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class TeamMaterialAccess
{
    public const FUNCTIONS = ['view', 'create', 'update', 'issue', 'return', 'loss', 'damage', 'replacement', 'carryover', 'catalogs'];

    private function enabled(Tenant $tenant): bool
    {
        return (config('clubunio-team-material.enabled')
            && in_array((int) $tenant->id, config('clubunio-team-material.tenant_ids', []), true))
            || app(MaterialInventoryAccess::class)->enabled($tenant);
    }

    /** Bulk list scope; mutations still call the fresh per-record authorization. */
    public function teams(Account $actor, Tenant $tenant, string $operation = 'view'): Builder
    {
        $query = TeamSeason::where('tenant_id', $tenant->id);
        $empty = fn () => $query->whereRaw('1=0');
        if (! $this->enabled($tenant)
            || ! in_array($operation, self::FUNCTIONS, true)
            || (request()->attributes->has('clubunio_impersonation') && $operation !== 'view')) {
            return $empty();
        }
        $actor = $actor->fresh();
        if (! $actor?->active || $actor->api_only) {
            return $empty();
        }
        $access = app(MemberAccessService::class);
        $membership = $access->membership($actor, $tenant);
        if (! $membership) {
            return $empty();
        }
        if (in_array($membership->role, ['admin', 'office', 'profile'], true)
            && app(ModulePermissionService::class)->allows($actor, $tenant, 'team_material', $operation)) {
            return $query;
        }
        if ($operation === 'catalogs' || ! in_array($membership->role, ['trainer', 'technical_lead'], true)) {
            return $empty();
        }
        if (! request()->isMethod('GET')) {
            foreach (array_keys(request()->attributes->all()) as $key) {
                if (str_starts_with($key, 'mobile.current_season.'.$tenant->id.'.')) {
                    request()->attributes->remove($key);
                }
            }
        }
        $current = app(MobileSeasonScope::class)->current($tenant);
        if (! $current) {
            return $empty();
        }

        return $query->where('active', true)->where('season_id', $current->id)
            ->whereIn('id', $access->responsibleTeams($actor, $tenant))
            ->whereIn('team_id', DB::connection('clubunio')->table('clubora.teams')->where('tenant_id', $tenant->id)->where('active', true)->select('id'))
            ->whereIn('season_id', DB::connection('clubunio')->table('clubora.seasons')->where('tenant_id', $tenant->id)->where('active', true)->select('id'));
    }

    public function allows(Account $actor, Tenant $tenant, int $team, string $operation = 'view'): bool
    {
        if (! $this->enabled($tenant)) {
            return false;
        }
        $actor = $actor->fresh();
        if (! $actor?->active || $actor->api_only || ! in_array($operation, self::FUNCTIONS, true)
            || (request()->attributes->has('clubunio_impersonation') && $operation !== 'view')) {
            return false;
        }
        $assignment = TeamSeason::where('tenant_id', $tenant->id)->whereKey($team)->first();
        if (! $assignment) {
            return false;
        }
        $access = app(MemberAccessService::class);
        $membership = $access->membership($actor, $tenant);
        if (! $membership) {
            return false;
        }
        if (in_array($membership->role, ['admin', 'office', 'profile'], true)
            && app(ModulePermissionService::class)->allows($actor, $tenant, 'team_material', $operation)) {
            return true;
        }
        if ($operation === 'catalogs' || ! in_array($membership->role, ['trainer', 'technical_lead'], true) || ! $assignment->active) {
            return false;
        }
        // Always apply the current season here, including TL and non-portal entry points.
        if (! request()->isMethod('GET')) {
            foreach (array_keys(request()->attributes->all()) as $key) {
                if (str_starts_with($key, 'mobile.current_season.'.$tenant->id.'.')) {
                    request()->attributes->remove($key);
                }
            }
        }
        $current = app(MobileSeasonScope::class)->current($tenant);

        return in_array($team, array_map('intval', $access->responsibleTeams($actor, $tenant)), true)
            && $current && (int) $current->id === (int) $assignment->season_id
            && DB::connection('clubunio')->table('clubora.teams')->where('tenant_id', $tenant->id)->where('id', $assignment->team_id)->where('active', true)->exists()
            && DB::connection('clubunio')->table('clubora.seasons')->where('tenant_id', $tenant->id)->where('id', $assignment->season_id)->where('active', true)->exists();
    }

    public function authorize(Account $actor, Tenant $tenant, int $team, string $operation = 'view'): TeamSeason
    {
        abort_unless($this->allows($actor, $tenant, $team, $operation), 403);

        return TeamSeason::where('tenant_id', $tenant->id)->findOrFail($team);
    }

    public function members(Tenant $tenant, int $team)
    {
        return app(MemberAccessService::class)->activeMembers($tenant)
            ->where(function ($q) use ($tenant, $team) {
                foreach (['team_staff', 'team_players'] as $table) {
                    $q->orWhereIn('clubora.members.id', DB::connection('clubunio')->table('clubora.'.$table)
                        ->where('tenant_id', $tenant->id)->where('team_season_id', $team)->where('active', true)->select('member_id'));
                }
            });
    }
}
