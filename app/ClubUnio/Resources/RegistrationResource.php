<?php

namespace App\ClubUnio\Resources;

use Filament\Schemas\Components\Utilities\{Get, Set};

use App\ClubUnio\Models\Registration;
use App\ClubUnio\Models\RegistrationStatus;
use App\ClubUnio\Models\TeamSeason;
use App\ClubUnio\Services\MemberService;
use App\ClubUnio\Services\RegistrationAcceptanceService;
use App\ClubUnio\Services\RegistrationDataService;
use App\ClubUnio\Services\RegistrationDocumentService;
use App\ClubUnio\Services\RegistrationMessageService;
use App\ClubUnio\Services\RegistrationReviewService;
use App\ClubUnio\Services\StatusAppearance;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class RegistrationResource extends CatalogResource
{
    protected static ?string $model = Registration::class;

    protected static ?string $modelLabel = 'Mitgliederanmeldung';

    protected static ?string $pluralModelLabel = 'Mitgliederanmeldungen';

    protected static ?string $tenantRelationshipName = 'registrations';

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->with('tenant');
        if (app(\App\ClubUnio\Services\RegistrationProcessService::class)->installed()) $q->with('process');
        return $q;
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Verein';
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-inbox';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('id')->label('Anmeldung-Nr.'), TextEntry::make('status.name')->label('Status')->badge()->color(fn ($state) => StatusAppearance::palette($state)),
            TextEntry::make('first_name')->label('Vorname'), TextEntry::make('last_name')->label('Nachname'),
            TextEntry::make('birth_date')->label('Geburtsdatum')->date('d.m.Y'), TextEntry::make('city')->label('Ort'),
            TextEntry::make('email')->label('E-Mail'), TextEntry::make('submitted_at')->label('Eingereicht')->dateTime('d.m.Y H:i'),
            TextEntry::make('teamSeason.label')->label('Mannschaft / Saison')->placeholder(__('Nicht zugeordnet'))->columnSpanFull(),
            TextEntry::make('technicalLead.display_name')->label('Technischer Leiter')->placeholder(__('Nicht zugeordnet')),
            TextEntry::make('reviewed_at')->label('Zuletzt geprüft')->dateTime('d.m.Y H:i'),
            TextEntry::make('member.display_name')->label('Übernommenes Mitglied')->placeholder(__('Noch nicht übernommen')),
            TextEntry::make('acceptance_summary.returning')->label('Wiedereintritt')->formatStateUsing(fn ($state) => $state ? __('Ja: Mitgliedstatus wiederhergestellt, Austrittsdatum geleert') : __('Nein')),
            TextEntry::make('acceptance_summary.team_player_id')->label('Mannschaftsübernahme')->formatStateUsing(fn ($state) => $state ? __('Spielerzuordnung angelegt oder vorhanden') : __('Keine Mannschaft')),
            TextEntry::make('parent_proposals')->label('Elternzuordnungen zur Prüfung')->state(fn (Registration $record) => count($record->acceptance_summary['parent_link_ids'] ?? [])),
            TextEntry::make('canonical_representatives')->label(trans('representatives.title'))->listWithLineBreaks()
                ->state(fn (Registration $record) => collect(app(RegistrationDataService::class)->values($record)['representatives'] ?? [])
                    ->map(fn ($row) => implode(' · ', array_filter([$row['name'] ?? null, $row['email'] ?? null, $row['mobile'] ?? null])))->all())
                ->visible(fn (Registration $record) => app(\App\ClubUnio\Services\RepresentativeService::class)->enabled($record->tenant ?? \App\ClubUnio\Models\Tenant::findOrFail($record->tenant_id))),
            TextEntry::make('representatives_migration_review')->label(trans('representatives.title'))->state(trans('representatives.migration_review'))
                ->visible(fn (Registration $record) => (app(RegistrationDataService::class)->values($record)['representatives_migration']['state'] ?? null) === 'review'),
            ...array_map(fn ($field, $label) => TextEntry::make('applicant_'.$field)->label($label)
                ->state(fn (Registration $record) => app(RegistrationDataService::class)->formValues($record)[$field] ?? null)->placeholder('–')
                ->visible(fn (Registration $record) => ! (str_starts_with($field, 'mother_') || str_starts_with($field, 'father_')) || ! array_key_exists('representatives', app(RegistrationDataService::class)->values($record))),
                ['street', 'house_number', 'postal_code', 'mobile', 'mother_name', 'mother_email', 'father_name', 'father_email', 'previous_club', 'notes'],
                ['Strasse', 'Hausnummer', 'PLZ', 'Mobile', 'Mutter', 'E-Mail Mutter', 'Vater', 'E-Mail Vater', 'Vorverein', 'Bemerkung']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->headerActions([
            ActionGroup::make([RegistrationProcessActions::configure(), AdmissionContributionActions::policy()])
                ->label(trans('registration_ui.settings'))->icon('heroicon-o-cog-6-tooth')->button()->outlined()->color('gray')
                ->dropdownPlacement('bottom-end')->dropdownTeleport(),
            Action::make('publicForm')->label('Öffentliches Anmeldeformular')->icon('heroicon-o-arrow-top-right-on-square')
                ->link()->color('gray')
                ->url(fn () => route('clubunio.public.registration', Filament::getTenant()->slug))->openUrlInNewTab(),
            Action::make('newRegistration')->label('Anmeldung erfassen')->icon('heroicon-o-plus')->slideOver()->schema([Grid::make(2)->schema(RegistrationFields::applicant())])
                ->action(fn (array $data, $livewire) => FormMutation::run($livewire, fn () => app(RegistrationDataService::class)->save(Filament::auth()->user(), Filament::getTenant(), null, $data))),
        ])->columns([
            TextColumn::make('id')->label('Nr.')->sortable(),
            TextColumn::make('first_name')->label('Vorname')->searchable()->sortable()
                ->action(fn (Registration $record, $livewire) => $livewire->mountTableAction('view', $record->getKey())),
            TextColumn::make('last_name')->label('Nachname')->searchable()->sortable()
                ->action(fn (Registration $record, $livewire) => $livewire->mountTableAction('view', $record->getKey())),
            TextColumn::make('status.name')->label('Status')->badge()->color(fn ($state) => StatusAppearance::palette($state))->sortable(),
            TextColumn::make('process.stage')->label(trans('registration_process.title'))->badge()
                ->visible(fn () => app(\App\ClubUnio\Services\RegistrationProcessService::class)->installed())
                ->formatStateUsing(fn ($state) => app(\App\ClubUnio\Services\RegistrationProcessService::class)->options(Filament::getTenant())['stage'][$state] ?? trans('registration_process.stage.'.$state))
                ->color(fn ($state) => match ($state) { 'accepted' => 'success', 'rejected', 'withdrawn' => 'danger', 'pool' => 'warning', default => 'info' }),
            TextColumn::make('process.license_state')->label(trans('registration_process.license_label'))->badge()->toggleable()
                ->visible(fn () => app(\App\ClubUnio\Services\RegistrationProcessService::class)->installed())
                ->formatStateUsing(fn ($state, Registration $record) => $record->process?->completed_at ? trans('registration_onboarding.completed') : (app(\App\ClubUnio\Services\RegistrationProcessService::class)->options(Filament::getTenant())['license'][$state] ?? trans('registration_process.license.'.$state)))
                ->color(fn ($state) => in_array($state, ['confirmed','not_required'], true) ? 'success' : 'warning'),
            TextColumn::make('teamSeason.label')->label('Mannschaft / Saison')->wrap()->placeholder(__('Nicht zugeordnet')),
            TextColumn::make('technicalLead.display_name')->label('Technischer Leiter')->placeholder(__('Nicht zugeordnet')),
            TextColumn::make('submitted_at')->label('Eingereicht')->dateTime('d.m.Y H:i')->sortable(),
        ])->filters([
            SelectFilter::make('admission_stage')->label(trans('registration_ui.process_filter'))->visible(fn () => app(\App\ClubUnio\Services\RegistrationProcessService::class)->installed())
                ->options(fn () => static::processFilterOptions('stage'))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('process', fn ($p) => $p->where('stage', $value)))),
            SelectFilter::make('admission_license')->label(trans('registration_process.license_label'))->visible(fn () => app(\App\ClubUnio\Services\RegistrationProcessService::class)->installed())
                ->options(fn () => static::processFilterOptions('license'))
                ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereHas('process', fn ($p) => $p->where('license_state', $value)))),
            SelectFilter::make('status_id')->label('Status')->options(fn () => RegistrationStatus::where('tenant_id', Filament::getTenant()->id)->orderBy('sort_order')->localizedPluck('name', 'id')),
            SelectFilter::make('team_season_id')->label('Mannschaft / Saison')->searchable()->options(fn () => TeamSeason::where('tenant_id', Filament::getTenant()->id)->orderBy('label')->pluck('label', 'id')),
        ])->filtersLayout(FiltersLayout::AboveContent)->filtersFormColumns(['default' => 1, 'md' => 2, 'xl' => 4])
            ->recordActions(static::organizeRecordActions([ViewAction::make()
                ->visible(fn (?Registration $record): bool => $record !== null)
                ->slideOver()->tooltip(__('Details')),
            ...RegistrationApplicantActions::make(),
            ...RegistrationProcessActions::make(),
            Action::make('duplicates')->label('Dubletten prüfen')->icon('heroicon-o-user-group')->iconButton()->tooltip(__('Dubletten prüfen'))->slideOver()
                ->modalContent(fn (Registration $record) => view('clubunio.registration-duplicates', ['candidates' => app(RegistrationAcceptanceService::class)->possibleDuplicates(Filament::getTenant(), $record)->with('status')->limit(50)->get()]))
                ->modalSubmitAction(false)->modalCancelActionLabel(__('Schliessen')),
            Action::make('upload')->label('Anhang hinzufügen')->icon('heroicon-o-arrow-up-tray')->iconButton()->tooltip(__('Anhang hinzufügen'))->slideOver()
                ->visible(fn (Registration $record) => $record->active && $record->status?->workflow_key !== 'accepted')
                ->fillForm(fn (Registration $record) => ['revision' => $record->revision])
                ->schema([Hidden::make('revision'), Select::make('kind')->label('Dokument')->options(['portrait' => __('Passfoto'), 'identity' => __('Ausweis')])->required(),
                    FileUpload::make('file')->label('Datei')->storeFiles(false)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])->maxSize(12288)->required()])
                ->action(fn (Registration $record, array $data, $livewire) => FormMutation::run($livewire,
                    fn () => app(RegistrationDocumentService::class)->add(Filament::auth()->user(), Filament::getTenant(), $record->id, (int) $data['revision'], $data['kind'], $data['file']))),
            Action::make('removeDocument')->label('Anhang entfernen')->icon('heroicon-o-trash')->iconButton()->tooltip(__('Anhang entfernen'))->requiresConfirmation()
                ->visible(fn (Registration $record) => $record->active && $record->status?->workflow_key !== 'accepted')
                ->fillForm(fn (Registration $record) => ['revision' => $record->revision])
                ->schema([Hidden::make('revision'), Select::make('document')->label('Anhang')->required()->options(fn (Registration $record) => DB::connection('clubunio')->table('clubora.registration_documents')
                    ->where('tenant_id', Filament::getTenant()->id)->where('registration_id', $record->id)->where('active', true)->get()->mapWithKeys(fn ($d) => [$d->id => ($d->kind === 'portrait' ? 'Passfoto: ' : 'Ausweis: ').($d->original_filename ?: $d->filename)]))])
                ->action(fn (Registration $record, array $data, $livewire) => FormMutation::run($livewire,
                    fn () => app(RegistrationDocumentService::class)->remove(Filament::auth()->user(), Filament::getTenant(), $record->id, (int) $data['document'], (int) $data['revision']))),
            Action::make('testMail')->label('E-Mail testen')->icon('heroicon-o-paper-airplane')->iconButton()->tooltip(__('E-Mail nur an admin@svsissach.ch testen'))->requiresConfirmation()
                ->modalDescription(__('Nur die ausgewählte Nachricht wird an admin@svsissach.ch gesendet. Keine echten Empfänger oder CC. Versandfehler werden nicht automatisch wiederholt.'))
                ->schema([Select::make('event')->label('Nachricht')->required()->options(fn (Registration $record) => DB::connection('clubunio')->table('clubora.registration_events')
                    ->where('tenant_id', Filament::getTenant()->id)->where('registration_id', $record->id)->where('delivery_state', 'ready')->orderByDesc('id')->get()->mapWithKeys(fn ($e) => [$e->id => $e->event_key.' · Revision '.$e->revision]))])
                ->action(function (Registration $record, array $data, $livewire) {
                    FormMutation::run($livewire, function () use ($record, $data) {
                        $result = app(RegistrationMessageService::class)->dispatchOne(Filament::auth()->user(), Filament::getTenant(), $record->id, (int) $data['event']);
                        Notification::make()->title($result['accepted'] ? __('Vom Mailserver angenommen: Testempfänger') : ($result['failed'] ? __('Testversand fehlgeschlagen; Protokoll prüfen') : __('Testversand ist deaktiviert')))->send();
                    });
                }),
            Action::make('messages')->label('Benachrichtigungen')->icon('heroicon-o-envelope')->iconButton()->tooltip(__('Benachrichtigungen'))->slideOver()
                ->modalContent(fn (Registration $record) => view('clubunio.registration-messages', [
                    'events' => DB::connection('clubunio')->table('clubora.registration_events')
                        ->where('tenant_id', Filament::getTenant()->id)->where('registration_id', $record->id)
                        ->orderByDesc('id')->limit(100)->get(['event_key', 'revision', 'delivery_state', 'created_at', 'finished_at', 'error_code']),
                ]))->modalSubmitAction(false)->modalCancelActionLabel(__('Schliessen')),
            Action::make('documents')->label('Dokumente')->icon('heroicon-o-paper-clip')->iconButton()->tooltip(__('Dokumente'))->slideOver()
                ->modalContent(fn (Registration $record) => view('clubunio.registration-documents', [
                    'tenant' => Filament::getTenant(), 'documents' => DB::connection('clubunio')->table('clubora.registration_documents')
                        ->where('tenant_id', Filament::getTenant()->id)->where('registration_id', $record->id)->where('active', true)->get(),
                ]))->modalSubmitAction(false)->modalCancelActionLabel(__('Schliessen')),
            Action::make('applicant')->label(__('Bearbeiten'))->icon('heroicon-o-pencil-square')->button()->outlined()->tooltip(__('Anmeldedaten bearbeiten'))->slideOver()
                ->modalHeading(__('Anmeldedaten bearbeiten'))->modalSubmitActionLabel(__('Speichern'))
                ->visible(fn (Registration $record) => parent::canEdit($record) && $record->active && $record->status?->workflow_key !== 'accepted')
                ->fillForm(fn (Registration $record) => app(RegistrationDataService::class)->formValues($record))
                ->schema([Grid::make(2)->schema(RegistrationFields::applicant())])
                ->action(fn (Registration $record, array $data, $livewire) => FormMutation::run($livewire, fn () => app(RegistrationDataService::class)->save(Filament::auth()->user(), Filament::getTenant(), $record->id, $data))),
            Action::make('review')->label('Prüfung bearbeiten')->icon('heroicon-o-pencil-square')->iconButton()->tooltip(__('Prüfung bearbeiten'))->slideOver()
                ->visible(fn (Registration $record) => $record->active && $record->status?->workflow_key !== 'accepted' && ! app(\App\ClubUnio\Services\RegistrationProcessService::class)->managed($record)
                    && ! app(\App\ClubUnio\Services\RegistrationProcessService::class)->enabled(Filament::getTenant()))
                ->fillForm(fn (Registration $record) => $record->only([...RegistrationReviewService::FIELDS, 'revision', 'member_id']) + [
                    'member_version' => $record->member ? MemberService::version($record->member) : null, 'member_type_id' => $record->member?->type_id,
                ])
                ->schema([
                    Select::make('status_id')->label('Status')->required()->live()->options(fn () => RegistrationStatus::where('tenant_id', Filament::getTenant()->id)
                        ->where('active', true)->whereIn('workflow_key', ['review', 'trial', 'accepted', 'rejected', 'pool'])->orderBy('sort_order')->localizedPluck('name', 'id')),
                    Select::make('team_season_id')->label(trans('registration_process.team'))->searchable()->live()
                        ->options(fn () => app(RegistrationReviewService::class)->assignableTeams(Filament::auth()->user(), Filament::getTenant())->orderBy('label')->pluck('label', 'id'))
                        ->afterStateUpdated(fn (Set $set) => $set('technical_lead_member_id', null)),
                    Select::make('technical_lead_member_id')->label(trans('registration_process.lead'))->searchable()
                        ->options(function (Get $get) {
                            $service = app(RegistrationReviewService::class);
                            $tenant = Filament::getTenant();
                            $team = $get('team_season_id');

                            return ($team ? $service->teamLeaders($tenant, (int) $team) : $service->leaders($tenant))
                                ->orderBy('last_name')->orderBy('first_name')->get()->pluck('display_name', 'id');
                        }),
                    Textarea::make('reason')->label('Prüfvermerk')->required()->minLength(10)->maxLength(500),
                    Hidden::make('revision'),
                    ...RegistrationFields::acceptance(),
                ])
                ->action(fn (Registration $record, array $data, $livewire) => FormMutation::run($livewire,
                    fn () => app(RegistrationReviewService::class)->review(Filament::auth()->user(), Filament::getTenant(), $record->id, $data))),
        ]))
            ->deferFilters(false)->persistFiltersInSession()->persistSearchInSession()->defaultSort('submitted_at', 'desc')->paginated([25, 50, 100]);
    }

    /** Reuse the existing action instances so their authorization and mutations stay intact. */
    private static function organizeRecordActions(array $actions): array
    {
        $primary = null;
        $sections = ['record' => [], 'workflow' => [], 'access' => [], 'communication' => [], 'documents' => [], 'danger' => []];
        foreach ($actions as $action) {
            if ($action instanceof ActionGroup) {
                $normalSteps = [];
                $dangerSteps = [];
                foreach ($action->getActions() as $step) {
                    $danger = in_array($step->getName(), ['admission_reject', 'admission_withdraw'], true);
                    if ($danger) $step->color('danger')->requiresConfirmation();
                    else $step->color('gray');
                    if ($danger) $dangerSteps[] = $step;
                    else $normalSteps[] = $step;
                }
                // Keep the workflow group's own visibility guard on both sections.
                $sections['danger'][] = (clone $action)->actions($dangerSteps)->dropdown(false);
                $sections['workflow'][] = $action->actions($normalSteps)->dropdown(false);
                continue;
            }
            $name = $action->getName();
            if ($name === 'admissionOverview') {
                $primary = $action->label(fn (Registration $record) => trans('registration_ui.'.(
                    $record->accepted_at || $record->status?->workflow_key === 'accepted' || $record->process?->completed_at
                    || in_array($record->process?->stage, ['accepted', 'rejected', 'withdrawn'], true) ? 'view_process' : 'edit_process')))
                    ->color('gray')->size('sm');
                continue;
            }
            $action->view(Action::GROUPED_VIEW);
            $section = match ($name) {
                'applicantAccess', 'approveApplicantAccess', 'linkApplicantAccount' => 'access',
                'testMail', 'messages' => 'communication',
                'documents', 'upload' => 'documents',
                'removeDocument', 'revokeApplicantAccess' => 'danger',
                default => 'record',
            };
            if ($section === 'danger') $action->color('danger')->requiresConfirmation();
            else $action->color('gray');
            $sections[$section][] = $action;
        }
        $groups = [];
        foreach ($sections as $items) {
            if ($items !== []) $groups[] = ActionGroup::make($items)->dropdown(false);
        }
        $menu = ActionGroup::make($groups)->label(trans('registration_ui.more_actions'))->tooltip(trans('registration_ui.more_actions'))
            ->icon('heroicon-o-ellipsis-horizontal')->color('gray')->iconButton()->size('lg')
            ->dropdownPlacement('bottom-end')->dropdownWidth('sm')->dropdownMaxHeight('min(70vh, 32rem)')->dropdownTeleport();
        return $primary ? [$primary, $menu] : [$menu];
    }

    public static function processFilterOptions(string $category): array
    {
        if (! app(\App\ClubUnio\Services\RegistrationProcessService::class)->installed()) return [];
        $column = match ($category) { 'stage' => 'stage', 'license' => 'license_state' };
        $counts = \App\ClubUnio\Models\RegistrationProcess::where('tenant_id', Filament::getTenant()->id)
            ->whereIn('registration_id', static::getEloquentQuery()->select('id'))
            ->selectRaw($column.', count(*) as total')->groupBy($column)->pluck('total', $column);
        $language = app()->getLocale() === 'en' ? 'en' : 'de';
        return DB::connection('clubunio')->table('clubora.registration_process_options')
            ->where('tenant_id', Filament::getTenant()->id)->where('category', $category)->orderBy('sort_order')->get()
            ->filter(fn ($option) => $option->active || ($counts[$option->code] ?? 0) > 0)
            ->mapWithKeys(fn ($option) => [$option->code => ($option->{'name_'.$language} ?: $option->name_de).' ('.($counts[$option->code] ?? 0).')'])->all();
    }

    public static function getPages(): array
    {
        return ['index' => RegistrationResource\Pages\ListRegistrations::route('/')];
    }
}
