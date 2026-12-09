<?php

namespace App\ClubUnio\Models;

class TeamMaterial extends CatalogModel
{
    protected $casts = ['revision' => 'integer', 'quantity' => 'integer'];

    public function teamSeason()
    {
        return $this->belongsTo(TeamSeason::class);
    }

    public function responsible()
    {
        return $this->belongsTo(Member::class, 'responsible_member_id');
    }

    public function categoryLookup()
    {
        return $this->belongsTo(TeamMaterialCategory::class, 'category_id');
    }

    public function conditionLookup()
    {
        return $this->belongsTo(TeamMaterialCondition::class, 'condition_id');
    }
}
