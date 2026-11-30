<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\ClubEvent;
use App\ClubUnio\Services\{EventEligibility, EventEligibilitySettings, ModulePermissionService};
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\{DateTimePicker, Hidden, Select, TextInput};

final class EventEligibilityActions
{
    public static function make(?\Closure $resolveRecord = null): Action
    {
        return Action::make('eventEligibility')->label(trans('event_eligibility.title'))->icon('heroicon-o-user-group')
            ->visible(fn () => app(EventEligibility::class)->enabledFor((int) Filament::getTenant()->id)
                && app(ModulePermissionService::class)->allowsModel(Filament::auth()->user(), Filament::getTenant(), ClubEvent::class, 'update'))
            ->schema([
                Hidden::make('revision'),
                DateTimePicker::make('starts_at')->label(trans('event_eligibility.fields.starts_at'))->seconds(false)
                    ->format('Y-m-d\TH:i:sP')
                    ->timezone(fn () => app(\App\ClubUnio\Services\ClubhouseHours::class)->timezone(Filament::getTenant())),
                TextInput::make('minimum_age')->label(trans('event_eligibility.fields.minimum_age'))->numeric()->integer()->minValue(0)->maxValue(120),
                Select::make('eligibility_audience')->label(trans('event_eligibility.fields.eligibility_audience'))->required()->live()
                    ->options(['all' => trans('event_eligibility.all'), 'teams' => trans('event_eligibility.teams')])
                    ->afterStateUpdated(fn ($state, $set) => $state === 'all' ? $set('team_season_ids', []) : null),
                Select::make('team_season_ids')->label(trans('event_eligibility.fields.team_season_ids'))->multiple()->searchable()
                    ->options(function ($record) use ($resolveRecord) {
                        $event = $resolveRecord ? $resolveRecord() : $record;
                        $rules = app(EventEligibility::class);
                        return $rules->validTeamSeasons($event, $rules->eventDay($event)?->toDateString() ?? now($rules->timezone($event))->toDateString())
                            ->orderBy('ts.label')->pluck('ts.label', 'ts.id');
                    }),
            ])->fillForm(function ($record) use ($resolveRecord) {
                return app(EventEligibilitySettings::class)->snapshot($resolveRecord ? $resolveRecord()->fresh() : $record->fresh());
            })->action(function (array $data, $record, $livewire) use ($resolveRecord) {
                $event = $resolveRecord ? $resolveRecord() : $record;
                return FormMutation::run($livewire, fn () => app(EventEligibilitySettings::class)->save(
                    Filament::auth()->user(), Filament::getTenant(), (int) $event->id, $data));
            });
    }
}
