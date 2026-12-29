<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\BillingRecipient;
use App\ClubUnio\Models\Country;
use App\ClubUnio\Models\Gender;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\MemberStatus;
use App\ClubUnio\Models\MemberType;
use App\ClubUnio\Services\MemberAhvAccess;
use App\ClubUnio\Services\MemberIdentifiers;
use App\ClubUnio\Services\MemberService;
use App\ClubUnio\Services\{MemberBillingRecipientService, RepresentativeService};
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MemberResource extends Resource
{
    use LocalizedLabels;

    protected static ?string $model = Member::class;

    protected static ?string $modelLabel = 'Mitglied';

    protected static ?string $pluralModelLabel = 'Mitglieder';

    protected static ?string $tenantRelationshipName = 'members';

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-user-group';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Verein';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('tenant')->where('tenant_id', Filament::getTenant()?->id ?? -1)->whereNull('archived_at');
    }

    public static function canCreate(): bool
    {
        $tenant = Filament::getTenant();

        return ProfileUi::model(static::getModel(), 'create');
    }

    public static function canEdit(Model $record): bool
    {
        return ProfileUi::model($record, 'update') && ! $record->archived_at && (int) $record->tenant_id === (int) Filament::getTenant()->id;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    private static function identifierFields(?Member $record): array
    {
        if (! $record) return [];
        $editable = app(MemberIdentifiers::class)->editable(Filament::auth()->user(), Filament::getTenant(), $record);
        if (! $editable) return [];

        $fields = [
            Hidden::make('_identifiers_version')->afterStateHydrated(
                fn (Hidden $component) => $component->state(MemberIdentifiers::version($record, $editable))
            ),
        ];
        foreach (['sfv_person_id' => 'person_id', 'js_number' => 'js_number'] as $field => $key) {
            if (! in_array($field, $editable, true)) continue;
            $fields[] = TextInput::make($field)->label(trans('association.'.$key))->inputMode('numeric')->maxLength(30)
                ->afterStateHydrated(fn (TextInput $component) => $component->state($record->$field));
        }
        if (in_array('ahv', $editable, true)) {
            try {
                $number = MemberAhvAccess::number($record->ahv_encrypted);
                $hint = null;
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                $number = null;
                $hint = trans('association.unreadable');
            }
            $fields[] = TextInput::make('ahv')->label(trans('association.ahv'))->autocomplete('off')
                ->placeholder(trans('association.ahv_format'))->helperText($hint)
                ->afterStateHydrated(fn (TextInput $component) => $component->state($number));
        }

        return $fields;
    }

    public static function form(Schema $schema): Schema
    {
        $lookup = fn (string $field, string $label, string $model) => Select::make($field)->label($label)->searchable()
            ->options(fn (?Member $record) => static::lookupOptions($model, $record?->$field));

        $canonical = app(RepresentativeService::class)->enabled(Filament::getTenant());
        $familyFields = [];
        foreach (['mother_name' => 'Name Mutter', 'father_name' => 'Name Vater', 'mother_email' => 'E-Mail Mutter',
            'father_email' => 'E-Mail Vater', 'mother_mobile' => 'Mobile Mutter', 'father_mobile' => 'Mobile Vater'] as $field => $label) {
            $input = TextInput::make($field)->label(__($label))->maxLength(str_ends_with($field, '_mobile') ? 50 : 255);
            if (str_ends_with($field, '_email')) $input->email();
            if (str_ends_with($field, '_mobile')) $input->tel();
            $familyFields[] = $input->visible(! $canonical)->dehydrated(! $canonical);
        }
        $familyFields[] = $lookup('billing_recipient_id', 'Rechnung an', BillingRecipient::class)
            ->required(fn (?Member $record) => ! $canonical && $record === null)->visible(! $canonical)->dehydrated(! $canonical);
        if ($canonical) {
            $familyFields[] = RepresentativeFields::intake(Filament::getTenant())->visible(fn (?Member $record) => $record === null);
            $familyFields[] = Select::make('billing_recipient_key')->label(trans('billing_recipients.label'))->default('self')->required()->searchable()->live()
                ->helperText(trans('billing_recipients.help'))
                ->options(function (Get $get, ?Member $record) {
                    $billing = app(MemberBillingRecipientService::class);
                    if (! $record) return $billing->intakeOptions(Filament::getTenant(), $get('representatives') ?? [], $get('birth_date'), $get('company'));
                    // Eligibility follows the draft; persisted identity and approved relations remain authoritative.
                    // Never mutate the record used by the optimistic version check while rendering options.
                    $draft = clone $record;
                    $birthDate = $get('birth_date');
                    $date = is_string($birthDate) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate) : false;
                    $draft->forceFill(['birth_date' => $date && $date->format('Y-m-d') === $birthDate ? $birthDate : null,
                        'company' => $get('company')]);
                    return $billing->options($draft);
                })
                ->afterStateHydrated(function (Select $component, ?Member $record) {
                    $component->state($record ? app(MemberBillingRecipientService::class)->selection($record) : ($component->getState() ?: 'self'));
                });
        }

        return $schema->components([
            Hidden::make('_version'),
            Tabs::make('Mitglied')->columnSpanFull()->tabs([
                Tab::make('Person')->columns(2)->schema([
                    TextInput::make('company')->label('Firma')->maxLength(255)->live(onBlur: true)->columnSpanFull(),
                    TextInput::make('first_name')->label('Vorname')->maxLength(255)->required(fn (Get $get) => blank($get('company'))),
                    TextInput::make('last_name')->label('Nachname')->maxLength(255)->required(fn (Get $get) => blank($get('company'))),
                    DatePicker::make('birth_date')->label('Geburtsdatum')->maxDate(now())->live(),
                    $lookup('gender_id', 'Geschlecht', Gender::class),
                    $lookup('nationality_id', 'Nationalität', Country::class),
                    TextInput::make('pass_number')->label('Passnummer')->maxLength(30),
                    ...static::identifierFields($schema->getRecord()),
                ]),
                Tab::make('Kontakt')->columns(2)->schema([
                    TextInput::make('street')->label('Strasse')->maxLength(255),
                    TextInput::make('house_number')->label('Hausnummer')->maxLength(20),
                    TextInput::make('postal_code')->label('PLZ')->maxLength(20),
                    TextInput::make('city')->label('Ort')->maxLength(255), $lookup('country_id', 'Land', Country::class),
                    TextInput::make('email')->label('E-Mail')->email()->maxLength(254),
                    TextInput::make('mobile')->label('Mobile')->tel()->maxLength(50),
                    TextInput::make('phone_private')->label('Telefon privat')->tel()->maxLength(50),
                    TextInput::make('phone_business')->label('Telefon Geschäft')->tel()->maxLength(50),
                    TextInput::make('website')->label('Webseite')->url()->maxLength(255),
                ]),
                Tab::make($canonical ? trans('billing_recipients.title') : __('Eltern & Rechnung'))->columns(2)->schema($familyFields),
                Tab::make('Mitgliedschaft')->columns(2)->schema([
                    $lookup('status_id', 'Status', MemberStatus::class)->required(fn (?Member $record) => $record === null),
                    $lookup('type_id', 'Mitgliederart', MemberType::class)->required(fn (?Member $record) => $record === null),
                    DatePicker::make('exit_date')->label('Austrittsdatum'),
                    Toggle::make('honorary')->label('Ehrenmitglied')->default(false),
                    Toggle::make('free_membership')->label('Freimitglied')->default(false),
                    Toggle::make('supporter')->label('Supporter')->default(false),
                    Toggle::make('sponsor')->label('Sponsor')->default(false),
                    Toggle::make('spots')->label('Spots')->default(false),
                ]),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $entries = [];
        foreach (['member_number' => 'Mitglied-Nr.', 'company' => 'Firma', 'first_name' => 'Vorname', 'last_name' => 'Nachname',
            'status.name' => 'Status', 'type.name' => 'Mitgliederart', 'gender.name' => 'Geschlecht', 'nationality.name' => 'Nationalität',
            'street' => 'Strasse', 'house_number' => 'Hausnummer', 'postal_code' => 'PLZ', 'city' => 'Ort', 'country.name' => 'Land',
            'email' => 'E-Mail', 'mobile' => 'Mobile', 'phone_private' => 'Telefon privat', 'phone_business' => 'Telefon Geschäft',
            'website' => 'Webseite', 'pass_number' => 'Passnummer', 'mother_name' => 'Mutter', 'mother_email' => 'E-Mail Mutter',
            'mother_mobile' => 'Mobile Mutter', 'father_name' => 'Vater', 'father_email' => 'E-Mail Vater', 'father_mobile' => 'Mobile Vater',
            'billingRecipient.name' => 'Rechnung an'] as $field => $label) {
            $entries[] = TextEntry::make($field)->label($label)->placeholder('–');
        }
        foreach (['birth_date' => 'Geburtsdatum', 'exit_date' => 'Austrittsdatum'] as $field => $label) {
            $entries[] = TextEntry::make($field)->label($label)->date('d.m.Y');
        }
        foreach (['honorary' => 'Ehrenmitglied', 'free_membership' => 'Freimitglied', 'supporter' => 'Supporter', 'sponsor' => 'Sponsor', 'spots' => 'Spots'] as $field => $label) {
            $entries[] = IconEntry::make($field)->label($label)->boolean();
        }

        $canonical = app(RepresentativeService::class)->enabled(Filament::getTenant());
        if ($canonical) $entries[] = TextEntry::make('billing_recipient_key')->label(trans('billing_recipients.label'))
            ->state(fn (Member $record) => app(MemberBillingRecipientService::class)->options($record)[app(MemberBillingRecipientService::class)->selection($record) ?? '']
                ?? trans('billing_recipients.migration_review'));

        foreach (['sfv_person_id' => 'person_id', 'js_number' => 'js_number'] as $field => $key) {
            $entries[] = TextEntry::make($field)->label(trans('association.'.$key))->placeholder('–')
                ->visible(fn () => app(\App\ClubUnio\Services\SfvMemberService::class)->allowed(Filament::auth()->user(), Filament::getTenant()));
        }
        $entries[] = TextEntry::make('association_ahv_status')->label(trans('association.ahv'))
            ->state(fn (Member $record) => app(MemberAhvAccess::class)->values(Filament::auth()->user(), Filament::getTenant(), [$record->id])[$record->id] ?? null)
            ->placeholder(trans('association.missing'))->copyable()
            ->visible(fn (Member $record) => in_array($record->id, app(MemberAhvAccess::class)->readableIds(Filament::auth()->user(), Filament::getTenant(), [$record->id])));
        $byField = collect($entries)->keyBy(fn ($entry) => $entry->getName());
        $groups = [
            'Person' => ['member_number', 'company', 'first_name', 'last_name', 'birth_date', 'gender.name', 'nationality.name', 'pass_number', 'sfv_person_id', 'js_number', 'association_ahv_status'],
            'Kontakt' => ['street', 'house_number', 'postal_code', 'city', 'country.name', 'email', 'mobile', 'phone_private', 'phone_business', 'website'],
            'Eltern & Rechnung' => ['mother_name', 'mother_email', 'mother_mobile', 'father_name', 'father_email', 'father_mobile', 'billingRecipient.name'],
            'Mitgliedschaft' => ['status.name', 'type.name', 'exit_date', 'honorary', 'free_membership', 'supporter', 'sponsor', 'spots'],
        ];
        if ($canonical) {
            unset($groups['Eltern & Rechnung']);
            $groups[trans('billing_recipients.title')] = ['billing_recipient_key'];
        }
        $tabs = [];
        foreach ($groups as $label => $fields) {
            $tabs[] = Tab::make($label)->columns(['default' => 1, 'md' => 2])
                ->schema(array_map(fn ($field) => $byField[$field], $fields));
        }

        return $schema->components([Tabs::make('Mitgliederdaten')->columnSpanFull()->tabs($tabs)]);
    }

    public static function lookupOptions(string $model, ?int $current): array
    {
        return $model::where('tenant_id', Filament::getTenant()?->id ?? -1)
            ->where(fn ($q) => $q->where('active', true)->orWhere('id', $current ?? -1))
            ->orderBy('sort_order')->orderBy('name')->localizedPluck('name', 'id')->all();
    }

    public static function memberSelect(string $field): Select
    {
        return Select::make($field)->label('Mitglied')->searchable()
            ->getSearchResultsUsing(fn (string $search) => Member::where('tenant_id', Filament::getTenant()?->id ?? -1)->whereNull('archived_at')
                ->select(['id', 'member_number', 'legacy_id', 'company', 'first_name', 'last_name'])
                ->where(fn ($q) => $q->where('first_name', 'ilike', '%'.$search.'%')->orWhere('last_name', 'ilike', '%'.$search.'%')->orWhere('company', 'ilike', '%'.$search.'%'))
                ->orderBy('last_name')->limit(50)->get()->pluck('display_name', 'id'))
            ->getOptionLabelUsing(fn ($value) => Member::where('tenant_id', Filament::getTenant()?->id ?? -1)
                ->select(['id', 'member_number', 'legacy_id', 'company', 'first_name', 'last_name'])->find($value)?->display_name);
    }

    public static function editAction(): EditAction
    {
        return EditAction::make()->slideOver()
            ->mutateRecordDataUsing(fn (array $data, Member $record) => array_merge($data, ['_version' => MemberService::version($record)]))
            ->using(fn (Member $record, array $data, $livewire) => FormMutation::run($livewire,
                fn () => app(MemberService::class)->updateDossier(Filament::auth()->user(), Filament::getTenant(), $record->id, $data)));
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('member_number')->label('Mitglied-Nr.')->sortable()->searchable(),
            TextColumn::make('first_name')->label('Vorname')->searchable()->sortable(),
            TextColumn::make('last_name')->label('Nachname')->searchable()->sortable(),
            TextColumn::make('company')->label('Firma')->searchable()->toggleable(),
            TextColumn::make('email')->label('E-Mail')->searchable()->wrap(),
            TextColumn::make('city')->label('Ort')->searchable(),
            TextColumn::make('mobile')->label('Mobile')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status.name')->label('Status')->badge()->sortable(),
            TextColumn::make('type.name')->label('Mitgliederart')->sortable(),
            TextColumn::make('exit_date')->label('Austritt')->date('d.m.Y')->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('status_id')->label('Status')->options(fn () => MemberStatus::where('tenant_id', Filament::getTenant()->id)->orderBy('sort_order')->localizedPluck('name', 'id')),
            SelectFilter::make('type_id')->label('Mitgliederart')->options(fn () => MemberType::where('tenant_id', Filament::getTenant()->id)->orderBy('sort_order')->localizedPluck('name', 'id')),
            SelectFilter::make('country_id')->label('Land')->searchable()->options(fn () => Country::where('tenant_id', Filament::getTenant()->id)->orderBy('name')->localizedPluck('name', 'id')),
        ])->headerActions([
            CreateAction::make()->label('Mitglied erfassen')->slideOver()
                ->using(fn (array $data, $livewire) => FormMutation::run($livewire, fn () => app(MemberService::class)->create(Filament::auth()->user(), Filament::getTenant(), $data))),
        ])->recordActions([
            ViewAction::make()->iconButton()->tooltip(__('Mitgliederdossier'))->url(fn (Member $record) => static::getUrl('view', ['record' => $record])),
            static::editAction()->iconButton()->tooltip(__('Mitglied bearbeiten')),
        ])->deferFilters(false)->persistFiltersInSession()->defaultSort('last_name')->paginated([25, 50, 100])->persistSearchInSession();
    }

    public static function getPages(): array
    {
        return ['index' => MemberResource\Pages\ListMembers::route('/'), 'view' => MemberResource\Pages\ViewMember::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [Relations\InvoicesRelationManager::class, Relations\CustomerCreditsRelationManager::class, Relations\ExpensesRelationManager::class,
            Relations\DocumentsRelationManager::class, Relations\TeamPlayersRelationManager::class,
            Relations\TeamStaffRelationManager::class, Relations\TechnicalLeadsRelationManager::class,
            Relations\FamiliesRelationManager::class, Relations\BankAccountsRelationManager::class,
            Relations\RegistrationsRelationManager::class, Relations\FunctionsRelationManager::class,
            Relations\NotesRelationManager::class, Relations\KeysRelationManager::class,
            Relations\SponsorshipsRelationManager::class, Relations\EventGuestsRelationManager::class,
            Relations\MaterialReceiptsRelationManager::class, Relations\LegacyMaterialReceiptsRelationManager::class,
            Relations\PersonalAccessRelationManager::class, Relations\RepresentativesRelationManager::class];
    }
}
