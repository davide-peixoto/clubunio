<?php

namespace App\ClubUnio\Models;

class ContributionPrimaryTeam extends CatalogModel
{
    public function teamSeason()
    {
        return $this->belongsTo(TeamSeason::class);
    }
}
