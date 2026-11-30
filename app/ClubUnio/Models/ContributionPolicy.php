<?php

namespace App\ClubUnio\Models;

class ContributionPolicy extends CatalogModel
{
    public function season()
    {
        return $this->belongsTo(Season::class);
    }
}
