<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\TeamMaterial;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Services\TeamMaterialAccess;
use App\ClubUnio\Services\TeamMaterialLookups;
use App\ClubUnio\Services\TeamMaterialService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class TeamMaterialResource extends Resource
{
    protected static ?string $model = TeamMaterial::class;

    protected static bool $isScopedToTenant = false;

    protected static bool $isDiscovered = false;

    public static function shouldRegisterNavigation(): bool
    {
        $tenant = Filament::getTenant();
        return ! ($tenant && app(\App\ClubUnio\Services\MaterialInventoryAccess::class)->enabled($tenant))
            && parent::shouldRegisterNavigation();
    }

    public static function getModelLabel(): string
    {
        return trans('team_material.title');
    }

    public static function getPluralModelLabel(): string
    {
        return trans('team_material.title');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-archive-box';
    }

    public static function canViewAny(): bool
    {
        $tenant = Filament::getTenant();
        $actor = Filament::auth()->user();
        if (! $tenant || ! $actor || ! config('clubunio-team-material.enabled')) {
            return false;
        }
        // Navigation needs one accessible team, not labels and permissions for every team.
        foreach (TeamSeason::where('tenant_id', $tenant->id)->pluck('id') as $id) {
            if (app(TeamMaterialAccess::class)->allows($actor, $tenant, $id)) {
                return true;
            }
        }

        return false;
    }

    public static function teams(string $operation = 'view', ?array $restrict = null): array
    {
        $tenant = Filament::getTenant();
        $actor = Filament::auth()->user();
        if (! $tenant || ! $actor || ! config('clubunio-team-material.enabled')) {
            return [];
        }

        return app(TeamMaterialAccess::class)->teams($actor, $tenant, $operation)
            ->when($restrict !== null, fn ($q) => $q->whereIn('id', $restrict))->pluck('label', 'id')->all();
    }

    public static function getEloquentQuery(): Builder
    {
        return TeamMaterial::where('tenant_id', Filament::getTenant()?->id ?? -1)->whereIn('team_season_id', array_keys(static::teams()));
    }

    public static function fields(): array
    {
        $fields = [Hidden::make('revision')->default(0)];
        foreach (['category', 'condition'] as $kind) {
            $fields[] = Select::make($kind.'_id')->label(trans('team_material.'.$kind))->required()
                ->options(fn () => app(TeamMaterialLookups::class)->options(Filament::getTenant(), $kind));
        }
        foreach (['article' => 200, 'size' => 50, 'number' => 50] as $name => $max) {
            $fields[] = TextInput::make($name)->label(trans('team_material.'.$name))->maxLength($max)->required($name === 'article');
        }

        return [...$fields, TextInput::make('quantity')->label(trans('team_material.quantity'))->integer()->minValue(1)->maxValue(10000)->required()->default(1),
            Select::make('responsible_member_id')->label(trans('team_material.responsible_member_id'))->searchable()
                ->options(fn ($get) => $get('team_season_id') ? app(TeamMaterialAccess::class)->members(Filament::getTenant(), (int) $get('team_season_id'))->get()->pluck('display_name', 'id')->all() : []),
            Textarea::make('note')->label(trans('team_material.note'))->maxLength(3000)];
    }

    private static function allowed($record, string $operation): bool
    {
        return app(TeamMaterialAccess::class)->allows(Filament::auth()->user(), Filament::getTenant(), $record->team_season_id, $operation);
    }

    public static function table(Table $table): Table
    {
        return static::scopedTable($table);
    }

    public static function scopedTable(Table $table, ?array $teams = null): Table
    {
        $recordActions = [Action::make('update')->label(trans('team_material.update'))->icon('heroicon-o-pencil-square')->iconButton()->tooltip(trans('team_material.update'))
            ->visible(fn ($record) => static::allowed($record, 'update'))->fillForm(fn ($record) => $record->toArray())
            ->schema([Hidden::make('team_season_id'), ...static::fields()])->modalSubmitActionLabel(trans('team_material.save'))
            ->action(fn ($record, array $data) => app(TeamMaterialService::class)->save(Filament::auth()->user(), Filament::getTenant(), $record->team_season_id, $record->id, $data))];
        foreach (['issue' => 'arrow-up-tray', 'return' => 'arrow-down-tray', 'loss' => 'exclamation-triangle', 'damage' => 'wrench', 'replacement' => 'arrow-path'] as $operation => $icon) {
            $recordActions[] = Action::make($operation)->label(trans('team_material.'.$operation))->icon('heroicon-o-'.$icon)->iconButton()->tooltip(trans('team_material.'.$operation))
                ->visible(fn ($record) => static::allowed($record, $operation))->modalSubmitActionLabel(trans('team_material.save'))
                ->fillForm(fn ($record) => ['revision' => $record->revision, 'command_key' => (string) Str::uuid(), 'quantity' => 1, 'date' => now('Europe/Zurich')->toDateString()])
                ->schema(function ($record) use ($operation) {
                    $fields = [Hidden::make('revision'), Hidden::make('command_key'),
                        TextInput::make('quantity')->label(trans('team_material.quantity'))->integer()->minValue(1)->maxValue(10000)->required(),
                        Textarea::make('reason')->label(trans('team_material.reason'))->minLength(3)->maxLength(1000)->required()];
                    if ($operation === 'issue') {
                        $fields[] = Select::make('member_id')->label(trans('team_material.member_id'))->searchable()->required()
                            ->options(fn () => app(TeamMaterialAccess::class)->members(Filament::getTenant(), $record->team_season_id)->get()->pluck('display_name', 'id')->all());
                    }
                    if (in_array($operation, ['return', 'loss', 'damage'])) {
                        $fields[] = Select::make('handover_id')->label(trans('team_material.handover_id'))->required($operation === 'return')
                            ->options(fn () => app(TeamMaterialService::class)->balances($record)['handovers']->where('outstanding', '>', 0)
                                ->mapWithKeys(fn ($h) => [$h['id'] => '#'.$h['receipt_id'].' / '.trans('team_material.outstanding').': '.$h['outstanding']])->all());
                    }
                    if (in_array($operation, ['issue', 'return'])) {
                        $fields[] = DatePicker::make('date')->label(trans('team_material.date'))->required()->maxDate(now());
                    }
                    if ($operation === 'return') {
                        $fields[] = TextInput::make('condition')->label(trans('team_material.condition'))->maxLength(500)->required();
                    }

                    return $fields;
                })
                ->action(fn ($record, array $data) => app(TeamMaterialService::class)->act(Filament::auth()->user(), Filament::getTenant(), $record->team_season_id, $record->id, $operation, $data));
        }
        $recordActions[] = Action::make('history')->label(trans('team_material.history'))->icon('heroicon-o-clock')->iconButton()->tooltip(trans('team_material.history'))
            ->modalSubmitAction(false)->modalContent(function ($record) {
                app(TeamMaterialAccess::class)->authorize(Filament::auth()->user(), Filament::getTenant(), $record->team_season_id);

                return view('clubunio.team-material.history', ['material' => app(TeamMaterialService::class)->present($record)]);
            });

        return $table->columns([
            TextColumn::make('teamSeason.label')->label(trans('team_material.team_season_id'))->wrap(),
            TextColumn::make('category')->label(trans('team_material.category'))->formatStateUsing(fn ($record) => app(TeamMaterialLookups::class)->label($record->categoryLookup))->searchable()->sortable(),
            TextColumn::make('article')->label(trans('team_material.article'))->searchable()->wrap(),
            TextColumn::make('quantity')->label(trans('team_material.quantity')),
            TextColumn::make('available')->label(trans('team_material.available'))->state(fn ($record) => app(TeamMaterialService::class)->balances($record)['available']),
            TextColumn::make('size')->label(trans('team_material.size')), TextColumn::make('number')->label(trans('team_material.number')),
            TextColumn::make('condition')->label(trans('team_material.condition'))->formatStateUsing(fn ($record) => app(TeamMaterialLookups::class)->label($record->conditionLookup))->wrap(),
            TextColumn::make('responsible.display_name')->label(trans('team_material.responsible_member_id'))->wrap(),
            TextColumn::make('note')->label(trans('team_material.note'))->wrap()->limit(80),
        ])->filters([SelectFilter::make('team_season_id')->label(trans('team_material.team_season_id'))->options(fn () => static::teams('view', $teams))])
            ->headerActions([
                Action::make('catalogs')->label(trans('team_material.catalogs'))->icon('heroicon-o-adjustments-horizontal')->modalSubmitAction(false)->formWrapper(false)
                    ->visible(fn () => app(TeamMaterialLookups::class)->allows(Filament::auth()->user(), Filament::getTenant()))
                    ->modalContent(fn () => view('clubunio.team-material.lookups-modal')),
                Action::make('create')->label(trans('team_material.create'))->icon('heroicon-o-plus')->visible(fn () => static::teams('create', $teams) !== [])
                    ->modalSubmitActionLabel(trans('team_material.save'))->schema([
                        Select::make('team_season_id')->label(trans('team_material.team_season_id'))->options(fn () => static::teams('create', $teams))->required()->live(), ...static::fields()])
                    ->action(fn (array $data) => app(TeamMaterialService::class)->save(Filament::auth()->user(), Filament::getTenant(), (int) $data['team_season_id'], null, $data)),
                Action::make('carryover')->label(trans('team_material.carryover'))->icon('heroicon-o-arrow-right-circle')
                    ->visible(fn () => static::teams('carryover', $teams) !== [])->modalSubmitAction(false)
                    ->modalContent(fn () => view('clubunio.team-material.carryover-modal', ['teams' => $teams])),
            ])->recordActions($recordActions)->defaultSort('category')->paginated([25, 50])->deferFilters(false)
            ->emptyStateHeading(trans('team_material.empty_heading'))
            ->emptyStateDescription(trans('team_material.empty_description'));
    }

    public static function getPages(): array
    {
        return ['index' => TeamMaterialResource\Pages\ListTeamMaterials::route('/')];
    }
}
