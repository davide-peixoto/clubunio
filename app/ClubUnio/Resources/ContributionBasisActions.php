<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\ContributionPolicy;
use App\ClubUnio\Models\ContributionPrice;
use App\ClubUnio\Models\ContributionPrimaryTeam;
use App\ClubUnio\Models\ContributionTeamRate;
use App\ClubUnio\Models\Season;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Services\ContributionPolicyService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class ContributionBasisActions
{
    public static function make(): array
    {
        return [static::action('policy', ContributionPolicy::class), static::action('teamRate', ContributionTeamRate::class),
            static::action('primaryTeam', ContributionPrimaryTeam::class)];
    }

    private static function action(string $name, string $model): Action
    {
        $policy = $model === ContributionPolicy::class;
        $rate = $model === ContributionTeamRate::class;

        return Action::make($name)->label(trans('contribution_basis.'.$name))->icon($policy ? 'heroicon-o-adjustments-horizontal' : 'heroicon-o-user-group')
            ->visible(fn () => ProfileUi::allows('contributions', 'create') || ProfileUi::allows('contributions', 'update'))
            ->modalSubmitActionLabel(trans('contribution_basis.save'))
            ->schema(function () use ($model, $policy, $rate) {
                $fields = [Hidden::make('revision'), Select::make('season_id')->label(trans('contribution_basis.season'))
                    ->required()->searchable()->live()->options(fn () => Season::where('tenant_id', Filament::getTenant()->id)->where('active', true)->orderByDesc('name')->pluck('name', 'id'))
                    ->afterStateUpdated(function (Get $get, Set $set) use ($model) {
                        $set('team_season_id', null);
                        $set('member_id', null);
                        static::load($model, $get, $set);
                    })];
                if ($policy) {
                    $fields[] = Select::make('basis')->label(trans('contribution_basis.basis'))->required()->default('birth_year')->options([
                        'birth_year' => trans('contribution_basis.birth_year'), 'team' => trans('contribution_basis.team'),
                    ]);
                    $fields[] = Select::make('multiple_teams')->label(trans('contribution_basis.multiple_teams'))->placeholder(trans('contribution_basis.stop'))
                        ->options(['primary_team' => trans('contribution_basis.primary_team'), 'highest_contribution' => trans('contribution_basis.highest_contribution')]);
                } else {
                    if (! $rate) {
                        $fields[] = MemberResource::memberSelect('member_id')->label(trans('contribution_basis.member'))->required()->live()
                            ->afterStateUpdated(function (Get $get, Set $set) use ($model) {
                                static::load($model, $get, $set);
                            });
                    }
                    $fields[] = Select::make('team_season_id')->label(trans('contribution_basis.team'))->required()->searchable()->live()
                        ->options(function (Get $get) use ($rate) {
                            $query = TeamSeason::where('tenant_id', Filament::getTenant()->id)->where('active', true)->where('season_id', $get('season_id'));
                            if (! $rate) {
                                $query->whereHas('teamPlayers', fn ($q) => $q->where('tenant_id', Filament::getTenant()->id)->where('active', true)->where('member_id', $get('member_id')));
                            }

                            return $query->with('team')->orderBy('label')->get()->mapWithKeys(fn ($t) => [$t->id => $t->team?->name.' / '.$t->label])->all();
                        })->afterStateUpdated(function (Get $get, Set $set) use ($model, $rate) {
                            if ($rate) {
                                static::load($model, $get, $set);
                            }
                        });
                    if ($rate) {
                        $fields[] = Select::make('price_id')->label(trans('contribution_basis.price'))->required()->searchable()->options(fn () => ContributionPrice::where('tenant_id', Filament::getTenant()->id)->where('active', true)->orderBy('name')->get()
                            ->mapWithKeys(fn ($p) => [$p->id => $p->name.' / CHF '.number_format((float) $p->amount, 2, '.', "'")])->all());
                    }
                }
                $fields[] = Toggle::make('active')->label(trans('contribution_basis.active'))->default(true)->required();

                return $fields;
            })->action(function (array $data, $livewire) use ($model) {
                $identity = ['season_id' => $data['season_id']];
                if ($model !== ContributionPolicy::class) {
                    $key = $model === ContributionTeamRate::class ? 'team_season_id' : 'member_id';
                    $identity[$key] = $data[$key];
                }
                $record = $model::where('tenant_id', Filament::getTenant()->id)->where($identity)->first();
                FormMutation::run($livewire, fn () => app(ContributionPolicyService::class)->save(Filament::auth()->user(), Filament::getTenant(), $model, $record?->id, $data));
                $livewire->calculation = [];
                $livewire->batch = [];
                $livewire->batchResults = [];
            });
    }

    private static function load(string $model, Get $get, Set $set): void
    {
        $query = $model::where('tenant_id', Filament::getTenant()->id)->where('season_id', $get('season_id'));
        if ($model !== ContributionPolicy::class) {
            $key = $model === ContributionTeamRate::class ? 'team_season_id' : 'member_id';
            $query->where($key, $get($key));
        }
        $record = $query->first();
        $set('revision', $record?->revision);
        $set('active', $record ? (bool) $record->active : true);
        if ($model === ContributionPolicy::class) {
            $set('basis', $record?->basis ?? 'birth_year');
            $set('multiple_teams', $record?->multiple_teams);
        } elseif ($model === ContributionTeamRate::class) {
            $set('price_id', $record?->price_id);
        } else {
            $set('team_season_id', $record?->team_season_id);
        }
    }
}
