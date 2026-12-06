<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Services\TeamOrderSettings;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\{Hidden, Repeater, TextInput, Toggle};
use Filament\Schemas\Components\Utilities\Get;

final class TeamOrderAction
{
    public static function make(): Action
    {
        return Action::make('configureTeamOrder')->label(__('Team order in the app'))->icon('heroicon-o-bars-arrow-down')
            ->visible(fn () => Filament::getTenant() && app(TeamOrderSettings::class)->canManage(Filament::auth()->user(), Filament::getTenant()))
            ->modalDescription(__('Drag teams into the desired order. Your own teams are still shown first.'))
            ->schema([
                Hidden::make('version')->required(),
                Toggle::make('automatic')->label(__('Use automatic team order'))->live(),
                Repeater::make('teams')->label(__('Teams'))->schema([
                    Hidden::make('id')->required(),
                    TextInput::make('name')->label(__('Mannschaft'))->disabled()->dehydrated(false),
                ])->itemLabel(fn (array $state) => $state['name'] ?? '')
                    ->addable(false)->deletable(false)->reorderable()->reorderableWithButtons()
                    ->visible(fn (Get $get) => !$get('automatic')),
            ])->fillForm(function () {
                $settings = app(TeamOrderSettings::class); $tenant = Filament::getTenant();
                abort_unless($tenant && $settings->canManage(Filament::auth()->user(), $tenant), 403);
                return $settings->snapshot($tenant);
            })
            ->action(function (array $data, $livewire) {
                FormMutation::run($livewire, fn () => app(TeamOrderSettings::class)->save(
                    Filament::auth()->user(), Filament::getTenant(), ['version' => $data['version'],
                        'automatic' => $data['automatic'], 'ids' => $data['automatic'] ? [] : array_column($data['teams'] ?? [], 'id')]));
            });
    }
}
