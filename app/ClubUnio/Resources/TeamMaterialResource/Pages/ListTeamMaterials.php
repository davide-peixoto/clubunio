<?php

namespace App\ClubUnio\Resources\TeamMaterialResource\Pages;

use App\ClubUnio\Resources\TeamMaterialResource;
use Filament\Resources\Pages\ListRecords;

class ListTeamMaterials extends ListRecords
{
    protected static string $resource = TeamMaterialResource::class;

    public function mount(): void
    {
        $tenant = \Filament\Facades\Filament::getTenant();
        $access = app(\App\ClubUnio\Services\MaterialInventoryAccess::class);
        if ($tenant && $access->enabled($tenant)) {
            $actor = \Filament\Facades\Filament::auth()->user();
            abort_unless($actor && $access->canEnter($actor, $tenant), 403);
            $this->redirect(\App\ClubUnio\Pages\MaterialInventory::getUrl());
            return;
        }
        parent::mount();
    }
}
