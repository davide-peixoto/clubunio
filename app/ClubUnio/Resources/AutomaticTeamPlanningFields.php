<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Services\AutomaticTeamPlanningService;
use Filament\Facades\Filament;
use Filament\Forms\Components\{Checkbox, Hidden};
use Illuminate\Support\Str;

final class AutomaticTeamPlanningFields
{
    public static function schema(): array
    {
        return [Checkbox::make('automatic_planning_enabled')->label(trans('automatic_planning.enabled'))
            ->helperText(trans('automatic_planning.delegation'))->default(false)
            ->disabled(fn () => ! app(AutomaticTeamPlanningService::class)->enabledForTenant(Filament::getTenant())),
            Hidden::make('automatic_planning_revision')->default(0),
            Hidden::make('automatic_planning_command_key')->default(fn () => (string) Str::uuid())];
    }

    public static function fill(TeamSeason $record): array
    {
        return app(AutomaticTeamPlanningService::class)->state(Filament::auth()->user(), Filament::getTenant(), (int) $record->id)
            + ['automatic_planning_command_key' => (string) Str::uuid()];
    }

    /** Call inside the assignment transaction, after its ordinary version/references checks. */
    public static function save(TeamSeason $record, array $data): array
    {
        return app(AutomaticTeamPlanningService::class)->configure(Filament::auth()->user(), Filament::getTenant(), (int) $record->id,
            ['enabled' => $data['automatic_planning_enabled'] ?? null, 'revision' => $data['automatic_planning_revision'] ?? null,
                'command_key' => $data['automatic_planning_command_key'] ?? null]);
    }
}
