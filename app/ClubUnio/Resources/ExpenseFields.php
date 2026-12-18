<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\ExpenseRound;
use App\ClubUnio\Models\ExpenseStatus;
use App\ClubUnio\Models\ExpenseType;
use App\ClubUnio\Models\GameType;
use App\ClubUnio\Models\MemberBankAccount;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Services\ExpenseService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class ExpenseFields
{
    public static function filters(\Closure $base, ?\Closure $options = null): array
    {
        $options ??= fn () => app(\App\ClubUnio\Services\ExpenseFilters::class)->options($base(), (int) Filament::getTenant()->id);
        $filters = [];
        foreach (['member_id' => ['member', 'members'], 'team_season_id' => ['team_season', 'team_seasons'], 'team_id' => ['team', 'teams']] as $field => [$label, $key]) {
            $filters[] = \Filament\Tables\Filters\SelectFilter::make($field)->label(trans('expense_filters.'.$label))->searchable()
                ->options(fn () => array_column($options()[$key], 'label', 'id'))
                ->query(fn ($query, array $data) => app(\App\ClubUnio\Services\ExpenseFilters::class)->apply($query, (int) Filament::getTenant()->id, [$field => $data['value'] ?? null]));
        }

        return $filters;
    }

    public static function filterTable(\Filament\Tables\Table $table, \Closure $base): \Filament\Tables\Table
    {
        $loaded = null;
        $options = function () use ($base, &$loaded) {
            return $loaded ??= app(\App\ClubUnio\Services\ExpenseFilters::class)->options($base(), (int) Filament::getTenant()->id);
        };
        // Keep existing active/season/status filters and their SavedViews names.
        foreach (['season' => 'seasons', 'status_id' => 'statuses'] as $name => $key) {
            $table->getFilter($name)?->options(fn () => array_column($options()[$key], 'label', 'id'));
        }

        return $table->pushFilters(static::filters($base, $options));
    }

    public static function header(): array
    {
        return [Hidden::make('revision'),
            MemberResource::memberSelect('member_id')->required()->live()->afterStateUpdated(fn (Set $set) => $set('bank_account_id', null)),
            Select::make('team_season_id')->label('Mannschaft / Saison')->required()->searchable()->options(fn () => TeamSeason::where('tenant_id', Filament::getTenant()->id)->where('active', true)->orderBy('label')->pluck('label', 'id')),
            Select::make('round_id')->label('Runde')->required()->options(fn () => ExpenseRound::where('tenant_id', Filament::getTenant()->id)->where('active', true)->localizedPluck('name', 'id')),
            Select::make('bank_account_id')->label('Bankkonto')->required()->searchable()->options(fn (Get $get) => static::bankOptions($get('member_id'))),
            Textarea::make('notes')->label('Bemerkungen')->maxLength(4000),
        ];
    }

    public static function bankOptions($member): array
    {
        if (blank($member)) {
            return [];
        }

        return MemberBankAccount::where('tenant_id', Filament::getTenant()->id)->where('active', true)->where('member_id', $member)
            ->select(['id', 'bank_id', 'iban_encrypted'])->with('bank:id,name')->get()
            ->mapWithKeys(fn ($b) => [$b->id => ($b->bank?->name ?? '').' '.$b->masked_iban])->all();
    }

    public static function transition(): Action
    {
        return Action::make('transition')->label('Status ändern')->icon('heroicon-o-check-circle')->slideOver()
            ->visible(fn (Expense $record) => count(app(ExpenseService::class)->targets(Filament::auth()->user(), Filament::getTenant(), $record)) > 0)
            ->fillForm(fn (Expense $record) => ['revision' => $record->revision])
            ->schema([Hidden::make('revision'), Select::make('status_id')->live()->label('Neuer Status')->required()->options(fn (Expense $record) => ExpenseStatus::where('tenant_id', Filament::getTenant()->id)->where('active', true)
                ->whereIn('code', app(ExpenseService::class)->targets(Filament::auth()->user(), Filament::getTenant(), $record))->localizedPluck('name', 'id')),
                Textarea::make('reason')->label('Prüfvermerk')->required()->minLength(10)->maxLength(500)
                    ->visible(fn (Get $get) => ctype_digit((string) $get('status_id')) && ExpenseStatus::where('tenant_id', Filament::getTenant()->id)
                        ->whereKey($get('status_id'))->where('active', true)->where('code', 'R')->exists())])
            ->action(fn (Expense $record, array $data, $livewire) => FormMutation::run($livewire, fn () => app(ExpenseService::class)->transition(Filament::auth()->user(), Filament::getTenant(), $record->id, $data)));
    }

    public static function line(Expense $expense): array
    {
        $matchCategory = fn (Get $get) => $get('expense_type_id') ? app(\App\ClubUnio\Services\ExpenseMatchIntegrity::class)->category(Filament::getTenant(), (int) $get('expense_type_id')) : null;
        $matchOptions = fn (string $search = '') => array_column(app(\App\ClubUnio\Services\ExpenseMatchIntegrity::class)->games(Filament::auth()->user(), Filament::getTenant(), (int) $expense->id, $search)['matches'], 'label', 'sfv_match_id');
        return [Hidden::make('revision'), Hidden::make('expense_revision'),
            Select::make('expense_type_id')->label('Spesentyp')->required()->live()->options(fn () => ExpenseType::where('tenant_id', Filament::getTenant()->id)->where('active', true)->localizedPluck('name', 'id'))
                ->afterStateUpdated(function ($state, Set $set) use ($expense) {
                    if ($state) {
                        $suggestion = app(ExpenseService::class)->suggestion(Filament::getTenant(), $expense, (int) $state);
                        if ($suggestion !== null) {
                            $set('amount', $suggestion);
                        }
                    }
                }),
            Select::make('game_type_id')->label('Spieltyp')->options(fn () => GameType::where('tenant_id', Filament::getTenant()->id)->where('active', true)->localizedPluck('name', 'id')),
            Select::make('sfv_match_id')->label(trans('expense_match.match'))->searchable()->visible($matchCategory)
                ->getSearchResultsUsing(fn (string $search) => $matchOptions($search))->options(fn () => $matchOptions())
                ->getOptionLabelUsing(fn ($value) => $matchOptions((string) $value)[$value] ?? '#'.$value)
                ->helperText(trans('expense_match.match_help'))->live()
                ->afterStateUpdated(function ($state, Set $set) { if ($state) { foreach (['match_exception_kind', 'match_exception_label', 'match_exception_reason'] as $field) $set($field, null); } }),
            Select::make('match_exception_kind')->label(trans('expense_match.exception'))->visible($matchCategory)->live()
                ->options(['tournament' => trans('expense_match.tournament'), 'other' => trans('expense_match.other')])
                ->afterStateUpdated(fn ($state, Set $set) => $state ? $set('sfv_match_id', null) : null),
            TextInput::make('match_exception_label')->label(trans('expense_match.exception_label'))->maxLength(255)
                ->visible(fn (Get $get) => (bool) $get('match_exception_kind'))->required(fn (Get $get) => (bool) $get('match_exception_kind')),
            Textarea::make('match_exception_reason')->label(trans('expense_match.exception_reason'))->minLength(10)->maxLength(1000)
                ->visible(fn (Get $get) => (bool) $get('match_exception_kind'))->required(fn (Get $get) => (bool) $get('match_exception_kind')),
            TextInput::make('opponent')->label('Gegner')->maxLength(255),
            TextInput::make('amount')->label('Betrag')->prefix('CHF')->numeric()->required()->minValue(0.0001)->maxValue(999999999),
            Textarea::make('notes')->label('Bemerkungen')->maxLength(4000), Toggle::make('active')->label('Aktiv')->default(true),
        ];
    }
}
