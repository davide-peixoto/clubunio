<?php

namespace App\ClubUnio\Resources\ClubEventResource\Pages;

use App\ClubUnio\Resources\ClubEventResource;
use App\ClubUnio\Resources\EventCheckinActions;
use App\ClubUnio\Resources\DossierViewRecord;

class ViewEvent extends DossierViewRecord
{
    protected static string $resource = ClubEventResource::class;

    protected function getHeaderActions(): array
    {
        return [\App\ClubUnio\Resources\EventEligibilityActions::make(fn () => $this->getRecord()),
            ...EventCheckinActions::make(fn () => $this->getRecord())];
    }
}
