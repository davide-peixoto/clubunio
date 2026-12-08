<?php

namespace App\ClubUnio\Models;

class LegacyTrainingPlan extends CatalogModel
{
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $casts = ['input_json' => 'array', 'plan_json' => 'array', 'imported_at' => 'datetime'];

    private bool $adoptionLoaded = false;
    private ?object $adoptedPlan = null;

    /** The existing native foreign key is the durable adoption receipt; historical rows remain immutable. */
    public function adoptedPlan(): ?object
    {
        if (! $this->adoptionLoaded) {
            $plans = \Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.training_plans')->where('legacy_source_id', $this->id)->get();
            abort_unless($plans->count() <= 1, 409);
            $this->adoptedPlan = $plans->first();
            abort_unless(! $this->adoptedPlan || ((int) $this->adoptedPlan->tenant_id === (int) $this->tenant_id
                && $this->getRawOriginal('state') !== 'excluded'
                && (! $this->getRawOriginal('plan_id') || (int) $this->getRawOriginal('plan_id') === (int) $this->adoptedPlan->id)), 409);
            $this->adoptionLoaded = true;
        }
        return $this->adoptedPlan;
    }

    public function getStateAttribute($value) { return $this->adoptedPlan() ? 'imported' : $value; }
    public function getPlanIdAttribute($value) { return $this->adoptedPlan()?->id ?? $value; }
    public function getOwnerIdAttribute($value) { return $this->adoptedPlan()?->owner_id ?? $value; }
    public function getTeamSeasonIdAttribute($value) { return $this->adoptedPlan()?->team_season_id ?? $value; }

    public function owner()
    {
        return $this->belongsTo(Account::class);
    }

    public function teamSeason()
    {
        return $this->belongsTo(TeamSeason::class);
    }
}
