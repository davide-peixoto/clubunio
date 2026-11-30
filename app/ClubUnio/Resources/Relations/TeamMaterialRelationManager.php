<?php

namespace App\ClubUnio\Resources\Relations;

use App\ClubUnio\Models\Season;
use App\ClubUnio\Models\Team;
use App\ClubUnio\Models\TeamMaterial;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Resources\TeamMaterialResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

class TeamMaterialRelationManager extends RelationManager
{
    protected static string $relationship = 'teamMaterials';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return trans('team_material.title');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function getRelationship(): Relation|Builder
    {
        $owner = $this->getOwnerRecord();

        return ($owner instanceof TeamSeason ? $owner->hasMany(TeamMaterial::class, 'team_season_id')
            : $owner->hasManyThrough(TeamMaterial::class, TeamSeason::class, $owner instanceof Team ? 'team_id' : 'season_id', 'team_season_id'))
            ->where('clubora.team_materials.tenant_id', $owner->tenant_id);
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return in_array($ownerRecord::class, [TeamSeason::class, Team::class, Season::class], true) && static::teamIds($ownerRecord) !== [];
    }

    private static function teamIds(Model $owner): array
    {
        $ids = $owner instanceof TeamSeason ? [$owner->id] : TeamSeason::where('tenant_id', $owner->tenant_id)
            ->where($owner instanceof Team ? 'team_id' : 'season_id', $owner->id)->pluck('id')->all();

        return array_keys(TeamMaterialResource::teams('view', $ids));
    }

    public function table(Table $table): Table
    {
        $ids = static::teamIds($this->getOwnerRecord());

        return TeamMaterialResource::scopedTable($table, $ids)->modifyQueryUsing(fn ($q) => $q->whereIn('clubora.team_materials.team_season_id', $ids));
    }
}
