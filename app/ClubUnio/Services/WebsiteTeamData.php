<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Season, Setting, TeamSeason, Tenant, TrainingOption};
use Illuminate\Support\Facades\Crypt;

/** Read-only, explicitly allowlisted website projection. No member contact data. */
final class WebsiteTeamData
{
    public function season(Tenant $tenant): ?Season
    {
        $settings = Setting::where('tenant_id', $tenant->id)->where('area', 'general')->where('key', 'SaisonID')->limit(2)->get();
        if ($settings->count() !== 1) return null;
        try { $value = trim(Crypt::decryptString($settings->sole()->encrypted_value)); }
        catch (\Illuminate\Contracts\Encryption\DecryptException) { return null; }
        if (!preg_match('/^[1-9][0-9]{0,17}$/D', $value)) return null;
        // Imported settings refer to legacy IDs; do not match an unrelated native ID.
        $rows = Season::where('tenant_id', $tenant->id)
            ->where(fn ($q) => $q->where('legacy_id', $value)->orWhere(fn ($q) => $q->whereNull('legacy_id')->where('id', $value)))
            ->limit(2)->get();
        $legacy = $rows->where('legacy_id', $value);
        $season = $legacy->count() === 1 ? $legacy->first() : ($legacy->isEmpty() && $rows->count() === 1 ? $rows->first() : null);
        return $season?->active ? $season : null;
    }

    public function team(TeamSeason $row, Tenant $tenant, bool $details): array
    {
        abort_unless((int) $row->tenant_id === (int) $tenant->id && $row->active
            && (int) $row->team?->tenant_id === (int) $tenant->id && $row->team?->active
            && (int) $row->season?->tenant_id === (int) $tenant->id && $row->season?->active, 404);
        $data = ['id' => $row->id, 'team_id' => $row->team_id, 'season_id' => $row->season_id,
            'name' => $row->team->name, 'label' => $row->label, 'season' => $row->season->name,
            'legacy_team_id' => $row->team->legacy_id, 'legacy_season_id' => $row->season->legacy_id,
            'description' => $row->team->description, 'sfv_team_id' => $row->team->sfv_team_id];
        if (!$details) return $data;
        $active = app(MemberAccessService::class)->activeMembers($tenant)->select('id');
        foreach (['players' => 'teamPlayers', 'staff' => 'teamStaff'] as $kind => $relation) {
            $query = $row->$relation()->where('tenant_id', $tenant->id)->where('active', true)
                ->whereIn('member_id', clone $active)
                ->with(['member' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenant->id)->select('id', 'first_name', 'last_name')]);
            if ($kind === 'staff') $query->with(['staffFunction' => fn ($q) => $q->where('tenant_id', $tenant->id)->where('active', true)]);
            $data[$kind] = $query->orderBy('id')->get()->filter(fn ($r) => $r->member !== null)->map(function ($r) use ($kind) {
                $last = trim($r->member->last_name ?? '');
                return ['id' => $r->id, 'name' => trim($r->member->first_name.' '.($kind === 'staff' ? $last : ($last === '' ? '' : mb_substr($last, 0, 1).'.'))),
                    ...($kind === 'staff' ? ['role' => $r->staffFunction?->name ?? ''] : [])];
            })->values()->all();
        }
        return $data;
    }

    public function scopeTraining($query, Tenant $tenant): void
    {
        $period = app(ActiveTrainingPlan::class)->period($tenant);
        if (!$period) { $query->whereRaw('1=0'); return; }
        $query->where('period_id', $period->id);
        if (FacilityPlanningMode::neutral($tenant)) {
            $query->whereIn('field_id', TrainingOption::where('tenant_id', $tenant->id)->where('category', 'field')->where('active', true)->select('id'));
        } else {
            $variant = app(SignageService::class)->trainingVariant($tenant);
            $query->where(fn ($q) => $q->where($variant, true)->orWhere(fn ($q) => $q
                ->where('all_fields', false)->where('without_main', false)->where('synthetic_only', false)));
        }
    }
}
