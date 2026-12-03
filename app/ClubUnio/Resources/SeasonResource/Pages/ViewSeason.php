<?php

namespace App\ClubUnio\Resources\SeasonResource\Pages;

use App\ClubUnio\Resources\SeasonResource;
use App\ClubUnio\Resources\DossierViewRecord;

class ViewSeason extends DossierViewRecord
{
    protected static string $resource = SeasonResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }
}
