<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\ClubEvent;
use App\ClubUnio\Models\Season;
use App\ClubUnio\Models\Team;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Filament\Actions\EditAction;
use App\ClubUnio\Services\DossierMaintenanceService;

class ClubEventResource extends DossierCatalogResource
{
    protected static ?string $model = ClubEvent::class;

    protected static ?string $modelLabel = 'Veranstaltung';

    protected static ?string $pluralModelLabel = 'Veranstaltungen';

    protected static ?string $tenantRelationshipName = 'clubEvents';

    public static function getNavigationGroup(): ?string
    {
        return 'Verein';
    }

    public static function form(Schema $schema): Schema
    {
        $options = fn ($model, $field) => fn ($record) => $model::where('tenant_id', Filament::getTenant()->id)->where(fn ($q) => $q->where('active', true)->orWhere('id', $record?->$field ?? -1))->orderBy('name')->localizedPluck('name', 'id');

        return $schema->components([Hidden::make('revision')->default(0), TextInput::make('name')->label('Veranstaltung')->required()->maxLength(255), TextInput::make('location')->label('Ort')->required()->maxLength(255),
            Select::make('season_id')->label('Saison')->required()->options($options(Season::class, 'season_id')), Select::make('team_id')->label('Mannschaft')->searchable()->options($options(Team::class, 'team_id')), Toggle::make('active')->label('Aktiv')->default(true)->required()]);
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([TextColumn::make('name')->label('Veranstaltung')->searchable()->url(fn ($record) => static::getUrl('view', ['record' => $record])), TextColumn::make('location')->label('Ort')->searchable(), TextColumn::make('season.name')->label('Saison')->sortable(), TextColumn::make('team.name')->label('Mannschaft')])
            ->recordActions([EditAction::make()->iconButton()->tooltip(trans('event_eligibility.edit_event'))
                ->using(fn ($record, array $data, $livewire) => FormMutation::run($livewire, fn () => app(DossierMaintenanceService::class)->save(Filament::auth()->user(), Filament::getTenant(), ClubEvent::class, null, $record->id, $data))),
                EventEligibilityActions::make()])
            ->filters([SelectFilter::make('season_id')->label('Saison')->options(fn () => Season::where('tenant_id', Filament::getTenant()->id)->orderByDesc('name')->localizedPluck('name', 'id')), TernaryFilter::make('active')->label('Aktiv')]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([TextEntry::make('name')->label('Veranstaltung'), TextEntry::make('location')->label('Ort'), TextEntry::make('season.name')->label('Saison'), TextEntry::make('team.name')->label('Mannschaft'),
            TextEntry::make('starts_at')->label(trans('event_eligibility.fields.starts_at'))->dateTime('d.m.Y H:i', fn ($record) => app(\App\ClubUnio\Services\EventEligibility::class)->timezone($record))
                ->visible(fn ($record) => app(\App\ClubUnio\Services\EventEligibility::class)->enabledFor((int) $record->tenant_id)),
            TextEntry::make('minimum_age')->label(trans('event_eligibility.fields.minimum_age'))->placeholder(trans('event_eligibility.no_age_limit'))
                ->visible(fn ($record) => app(\App\ClubUnio\Services\EventEligibility::class)->enabledFor((int) $record->tenant_id)),
            TextEntry::make('eligibility_hint')->label(trans('event_eligibility.title'))->state(fn ($record) => app(\App\ClubUnio\Services\EventEligibility::class)->hint($record) ?: trans('event_eligibility.all'))
                ->visible(fn ($record) => app(\App\ClubUnio\Services\EventEligibility::class)->enabledFor((int) $record->tenant_id))]);
    }

    public static function getPages(): array
    {
        return ['index' => ClubEventResource\Pages\ManageEvents::route('/'), 'view' => ClubEventResource\Pages\ViewEvent::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [Relations\EventAttendeesRelationManager::class, Relations\EventCheckinsRelationManager::class];
    }
}
