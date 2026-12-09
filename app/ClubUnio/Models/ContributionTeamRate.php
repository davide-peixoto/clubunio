<?php

namespace App\ClubUnio\Models;

class ContributionTeamRate extends CatalogModel
{
    public function teamSeason()
    {
        return $this->belongsTo(TeamSeason::class);
    }

    public function price()
    {
        return $this->belongsTo(ContributionPrice::class);
    }
}
