<?php

namespace App\ClubUnio\Resources\TeamResource\Pages;

use App\ClubUnio\Resources\TeamResource;
use App\ClubUnio\Resources\DossierViewRecord;

class ViewTeam extends DossierViewRecord
{
    protected static string $resource = TeamResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }
}
