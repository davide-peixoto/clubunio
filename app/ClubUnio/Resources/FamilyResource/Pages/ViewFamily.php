<?php

namespace App\ClubUnio\Resources\FamilyResource\Pages;

use App\ClubUnio\Resources\FamilyResource;
use App\ClubUnio\Resources\DossierViewRecord;

class ViewFamily extends DossierViewRecord
{
    protected static string $resource = FamilyResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }
}
