<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\ClubFunction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ClubFunctionResource extends DossierCatalogResource
{
    protected static ?string $model = ClubFunction::class;

    protected static ?string $modelLabel = 'Vereinsfunktion';

    protected static ?string $pluralModelLabel = 'Vereinsfunktionen';

    protected static ?string $tenantRelationshipName = 'clubFunctions';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('revision')->default(0),
            TextInput::make('name')->label(__('Bezeichnung'))->required()->maxLength(160),
            Toggle::make('is_board')->label(__('Vorstand'))->required()->default(false),
            Toggle::make('active')->label(__('Aktiv'))->required()->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name')->label(__('Bezeichnung'))->searchable()->sortable(),
            IconColumn::make('is_board')->label(__('Vorstand'))->boolean()->sortable(),
            IconColumn::make('active')->label(__('Aktiv'))->boolean(),
        ])->filters([
            TernaryFilter::make('is_board')->label(__('Vorstand')),
            TernaryFilter::make('active')->label(__('Aktiv')),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ClubFunctionResource\Pages\ManageFunctions::route('/')];
    }
}
