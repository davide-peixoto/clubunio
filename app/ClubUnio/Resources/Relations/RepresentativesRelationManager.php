<?php

namespace App\ClubUnio\Resources\Relations;

use App\ClubUnio\Models\{Member, MemberRepresentative};
use App\ClubUnio\Resources\{FormMutation, RepresentativeFields};
use App\ClubUnio\Services\RepresentativeService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\{Hidden, TextInput, Toggle};
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\{IconColumn, TextColumn};
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class RepresentativesRelationManager extends RelationManager
{
    protected static string $relationship = 'representatives';

    public static function getTitle(Model $ownerRecord, string $pageClass): string { return trans('representatives.title'); }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $tenant = Filament::getTenant();
        return $tenant && app(RepresentativeService::class)->enabled($tenant) && $ownerRecord instanceof Member
            && (int) $ownerRecord->tenant_id === (int) $tenant->id
            && ! Filament::auth()->user()?->api_only
            && (Filament::auth()->user()?->fresh()?->hasUnrestrictedBackofficeAccess($tenant) ?? false);
    }

    private function authorizeMember(): void
    {
        abort_unless(static::canViewForRecord($this->getOwnerRecord(), $this->pageClass ?? ''), 403);
        app(RepresentativeService::class)->authorize(Filament::auth()->user(), Filament::getTenant(), $this->getOwnerRecord());
    }

    public function mount(): void { $this->authorizeMember(); parent::mount(); }
    public function hydrate(): void { $this->authorizeMember(); }
    public function isReadOnly(): bool { return false; }

    public function table(Table $table): Table
    {
        $this->authorizeMember();
        $tenant = Filament::getTenant();
        $save = fn (?int $id, array $data) => app(RepresentativeService::class)->save(Filament::auth()->user(), $tenant, $this->getOwnerRecord(), $id, $data);
        return $table->modifyQueryUsing(fn ($query) => $query->where('tenant_id', $tenant->id)->with(['contact', 'relationType']))
            ->columns([TextColumn::make('contact.name')->label(trans('representatives.name'))->wrap(),
                TextColumn::make('contact.contact_name')->label(trans('representatives.contact_name'))->wrap(),
                TextColumn::make('relationType.label')->label(trans('representatives.relation_type_id')),
                IconColumn::make('is_legal')->label(trans('representatives.is_legal'))->boolean(),
                TextColumn::make('state')->label(trans('representatives.state'))->badge()->formatStateUsing(fn ($state) => trans('representatives.'.$state)),
                TextColumn::make('valid_until')->label(trans('representatives.valid_until'))->date('d.m.Y')])
            ->headerActions([Action::make('addRepresentative')->label(trans('representatives.add'))->icon('heroicon-o-plus')->slideOver()
                ->schema(RepresentativeFields::office($tenant))
                ->action(fn (array $data, $livewire) => FormMutation::run($livewire, fn () => $save(null, $data))),
                Action::make('addRelation')->label(trans('representatives.add_relation'))->icon('heroicon-o-adjustments-horizontal')->slideOver()
                    ->schema([Hidden::make('revision')->default(0), TextInput::make('code')->label(trans('representatives.code'))->required()->maxLength(64),
                        TextInput::make('name_de')->label(trans('representatives.name_de'))->required()->maxLength(255),
                        TextInput::make('name_en')->label(trans('representatives.name_en'))->required()->maxLength(255),
                        Toggle::make('active')->label(trans('representatives.active'))->default(true)])
                    ->action(fn (array $data, $livewire) => FormMutation::run($livewire, fn () => app(RepresentativeService::class)->saveRelation(Filament::auth()->user(), $tenant, null, $data)))])
            ->recordActions([Action::make('editRepresentative')->label(trans('representatives.edit'))->icon('heroicon-o-pencil-square')->iconButton()
                ->tooltip(trans('representatives.edit'))->slideOver()->schema(RepresentativeFields::office($tenant))
                ->fillForm(function (MemberRepresentative $record) use ($tenant) {
                    $this->authorizeMember();
                    $row = $this->getRelationship()->where('tenant_id', $tenant->id)->with('contact')->findOrFail($record->id);
                    $contact = $row->contact->only(['kind','name','contact_name','email','login_email','mobile']);
                    return $row->only(['revision','relation_type_id','is_legal','login_enabled','valid_from','valid_until','state',
                        ...array_map(fn ($right) => 'right_'.$right, RepresentativeService::RIGHTS)]) + $contact;
                })->action(fn (MemberRepresentative $record, array $data, $livewire) => FormMutation::run($livewire, fn () => $save($record->id, $data)))])
            ->defaultSort('id')->paginated([10,25,50])->emptyStateHeading(trans('representatives.empty'))->emptyStateDescription(null);
    }
}
