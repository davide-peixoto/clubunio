<?php

namespace App\ClubUnio\Resources\TeamSeasonResource\Pages;

use App\ClubUnio\Resources\TeamSeasonResource;
use App\ClubUnio\Resources\DossierViewRecord;

class ViewTeamSeason extends DossierViewRecord
{
    protected static string $resource = TeamSeasonResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->label;
    }
}
