<?php
namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\{Registration, RegistrationStatus};
use App\ClubUnio\Services\{BackofficeReadContext, ModulePermissionService, RegistrationDataService, RegistrationProcessService, RegistrationReviewService};
use Carbon\CarbonImmutable;
use Filament\Actions\{Action, ActionGroup};
use Filament\Facades\Filament;
use Filament\Forms\Components\{DatePicker, DateTimePicker, Hidden, Select, Textarea, TextInput, Toggle};
use Filament\Schemas\Components\Utilities\{Get, Set};
use Illuminate\Support\Facades\DB;

class RegistrationProcessActions
{
    public static function run(object $livewire, \Closure $callback): mixed
    {
        try {
            $result = FormMutation::run($livewire, $callback);
            if (method_exists($livewire, 'refreshAdmissionState')) $livewire->refreshAdmissionState();
            return $result;
        }
        catch (\Illuminate\Validation\ValidationException $e) {
            \Filament\Notifications\Notification::make()->danger()->title(trans('registration_process.failed'))
                ->body(collect($e->errors())->flatten()->first())->send();
            throw $e;
        }
    }
    private static function service(): RegistrationProcessService { return app(RegistrationProcessService::class); }
    private static function facts(Registration $r): array
    {
        // Projection only: discard the permission snapshot before any action can run.
        return app(BackofficeReadContext::class)->duringRender(
            fn () => self::service()->view(Filament::auth()->user(), Filament::getTenant(), $r->id)
        );
    }

    public static function configure(): Action
    {
        return Action::make('admissionPolicy')->label(trans('registration_process.configure'))->icon('heroicon-o-adjustments-horizontal')
            ->extraModalWindowAttributes(['class' => 'cu-admission-modal'])
            ->visible(fn () => self::service()->installed() && app(ModulePermissionService::class)->allows(Filament::auth()->user(), Filament::getTenant(), 'registrations', 'configure'))
            ->modalDescription(trans('registration_process.enable_hint'))
            ->fillForm(function () { $p = DB::connection('clubunio')->table('clubora.registration_process_policies')->where('tenant_id', Filament::getTenant()->id)->first();
                return ['revision' => $p->revision ?? 0, 'enabled' => (bool) ($p->enabled ?? false), 'license_required' => (bool) ($p->license_required ?? true)]; })
            ->schema([Hidden::make('revision'), Toggle::make('enabled')->label(trans('registration_process.enabled'))->required(),
                Toggle::make('license_required')->label(trans('registration_process.license_required'))->required()])
            ->action(fn (array $data, $livewire) => self::run($livewire, fn () => self::service()->configure(Filament::auth()->user(), Filament::getTenant(), $data)));
    }

    public static function make(): array
    {
        $actions = [];
        foreach (['start', 'assign', 'waitlist', 'trial', 'feedback', 'recommend', 'repeat_trial', 'consent', 'entry', 'accept', 'reject', 'withdraw', 'reopen', 'license'] as $key) {
            $actions[] = Action::make('admission_'.$key)->label(trans('registration_process.actions.'.$key))->slideOver()->icon(match ($key) {
                'trial' => 'heroicon-o-calendar-days', 'feedback' => 'heroicon-o-chat-bubble-left-right', 'accept' => 'heroicon-o-user-plus',
                'license' => 'heroicon-o-identification', 'waitlist' => 'heroicon-o-clock', 'reject', 'withdraw' => 'heroicon-o-x-mark', default => 'heroicon-o-check-circle',
            })->extraModalWindowAttributes(['class' => 'cu-admission-modal'])->visible(fn (Registration $record) => self::visible($record, $key))
                ->fillForm(fn (Registration $record) => self::fill($record, $key))
                ->schema(fn (Registration $record) => self::schema($record, $key))
                ->action(function (Registration $record, array $data, $livewire) use ($key) {
                    self::run($livewire, function () use ($record, $data, $key) {
                        $actor = Filament::auth()->user(); $tenant = Filament::getTenant(); unset($data['status_id']);
                        if ($key === 'feedback') self::service()->feedback($actor, $tenant, $record->id, $data);
                        elseif ($key === 'trial') {
                            foreach (['starts_at', 'ends_at'] as $field) $data[$field] = CarbonImmutable::parse($data[$field], 'UTC')->toIso8601String();
                            self::service()->saveTrial($actor, $tenant, $record->id, $data);
                        }
                        else self::service()->transition($actor, $tenant, $record->id, $data + ['action' => $key]);
                    });
                });
        }
        $actions[] = AdmissionContributionActions::approve()->extraModalWindowAttributes(['class' => 'cu-admission-modal']);
        return [Action::make('admissionOverview')->label(trans('registration_process.title'))->icon('heroicon-o-queue-list')->button()->outlined()
            ->extraModalWindowAttributes(['class' => 'cu-admission-modal'])
            ->visible(fn (Registration $record) => self::service()->installed() && (self::service()->enabled(Filament::getTenant()) || self::service()->managed($record)))
            ->slideOver()->modalWidth('5xl')->modalSubmitAction(false)->modalCancelActionLabel(__('Schliessen'))
            ->modalContent(fn (Registration $record) => view('clubunio.registration-process', ['facts' => self::facts($record)])),
            ActionGroup::make($actions)->label(trans('registration_process.title'))->icon('heroicon-o-arrows-right-left')->tooltip(trans('registration_process.title'))
                ->visible(fn (Registration $record) => self::service()->installed() && (self::service()->enabled(Filament::getTenant()) || self::service()->managed($record)))];
    }

    private static function visible(Registration $r, string $key): bool
    {
        if (! self::service()->installed() || ! self::service()->allows(Filament::auth()->user(), Filament::getTenant(), $r, $key)) return false;
        $p = $r->process;
        if (! $p) return $key === 'start' && self::service()->enabled(Filament::getTenant()) && ! $r->accepted_at && $r->status?->workflow_key !== 'accepted';
        if ($key === 'start') return false;
        if ($p->stage === 'accepted') return $key === 'license';
        if (in_array($p->stage, ['rejected', 'withdrawn'], true)) return $key === 'reopen';
        return match ($key) { 'license' => false, 'accept' => $p->stage === 'recommended', 'recommend', 'trial' => in_array($p->stage, ['trial', 'sport_review'], true),
            'feedback' => $p->stage === 'trial', 'reopen' => $p->stage === 'pool', default => true };
    }

    private static function fill(Registration $r, string $key): array
    {
        $f = self::facts($r); $p = $f['process'];
        $data = ['revision' => $p['revision'] ?? 0, 'registration_revision' => $f['registration_revision']];
        if ($key === 'assign') $data += $r->only(['team_season_id', 'technical_lead_member_id']);
        if ($key === 'entry') $data += ['agreed_entry_on' => $p['agreed_entry_on'] ?? null];
        if ($key === 'consent') $data += ['applicant_consent' => $p['applicant_consent'] === 'declined' ? 'declined' : 'confirmed', 'consent_source' => $p['consent_source'], 'consent_representative_key' => $p['consent_representative_key']];
        if ($key === 'license') $data += ['license_state' => $p['license_state'], 'license_reference' => $p['license_reference'], 'license_note' => $p['license_note']];
        if ($key === 'trial') $data += ['state' => 'scheduled', 'trial_revision' => null, 'trial_id' => null];
        if ($key === 'accept') $data += ['status_id' => RegistrationStatus::where('tenant_id', $r->tenant_id)->where('workflow_key', 'accepted')->value('id'), 'member_id' => $r->member_id,
            'member_version' => $r->member ? \App\ClubUnio\Services\MemberService::version($r->member) : null, 'member_type_id' => $r->member?->type_id];
        return $data;
    }

    private static function schema(Registration $r, string $key): array
    {
        $fields = [Hidden::make('revision'), Hidden::make('registration_revision')];
        $facts = in_array($key, ['consent', 'license', 'trial', 'feedback'], true) ? self::facts($r) : [];
        $options = $facts['options'] ?? [];
        if ($key === 'assign') $fields = [...$fields,
            Select::make('team_season_id')->label(trans('registration_process.team'))->required()->searchable()->live()
                ->options(fn () => app(RegistrationReviewService::class)->assignableTeams(Filament::auth()->user(), Filament::getTenant())->orderBy('label')->pluck('label', 'id'))
                ->afterStateUpdated(fn (Set $set) => $set('technical_lead_member_id', null)),
            Select::make('technical_lead_member_id')->label(trans('registration_process.lead'))->required()->searchable()
                ->disabled(fn (Get $get) => ! $get('team_season_id'))
                ->options(fn (Get $get) => $get('team_season_id') ? app(RegistrationReviewService::class)
                    ->teamLeaders(Filament::getTenant(), (int) $get('team_season_id'))->orderBy('last_name')->orderBy('first_name')->get()->pluck('display_name', 'id') : [])];
        if ($key === 'waitlist') $fields[] = DatePicker::make('follow_up_on')->label(trans('registration_process.follow_up'));
        if ($key === 'entry') $fields[] = DatePicker::make('agreed_entry_on')->label(trans('registration_process.entry_on'))->required();
        if ($key === 'consent') $fields = [...$fields,
            Select::make('applicant_consent')->label(trans('registration_process.consent_label'))->options(array_intersect_key($options['consent'] ?? [], array_flip(['confirmed', 'declined'])))->required(),
            Select::make('consent_source')->label(trans('registration_process.consent_source'))->helperText(trans('registration_process.consent_offline_help'))
                ->options(['applicant' => trans('registration_process.applicant'), 'representative' => trans('representatives.title')])->live()->required(),
            Select::make('consent_representative_key')->label(trans('representatives.title'))->options($facts['consent_representatives'])
                ->visible(fn (Get $get) => $get('consent_source') === 'representative')->required(fn (Get $get) => $get('consent_source') === 'representative')];
        if ($key === 'license') $fields = [...$fields, Select::make('license_state')->label(trans('registration_process.license_label'))->options($options['license'] ?? [])->required(),
            TextInput::make('license_reference')->label(trans('registration_process.license_reference'))->maxLength(255), Textarea::make('license_note')->label(trans('registration_process.license_note'))->maxLength(2000)];
        if (in_array($key, ['trial', 'feedback'], true)) {
            $trials = collect($facts['trials'])->where('team_season_id', $r->team_season_id);
            if ($key === 'feedback') $trials = $trials->where('state', 'attended');
            $fields[] = Select::make('trial_id')->label(trans('registration_process.trial_title'))->options($trials->mapWithKeys(fn ($t) => [$t['id'] => CarbonImmutable::parse($t['starts_at'])->tz('Europe/Zurich')->format('d.m.Y H:i')]))
                ->required($key === 'feedback')->live()->afterStateUpdated(function ($state, Set $set) use ($trials, $key) {
                    $trial = $trials->firstWhere('id', (int) $state); $set('trial_revision', $trial['revision'] ?? null);
                    if ($key === 'feedback') {
                        $own = collect($trial['feedback'] ?? [])->firstWhere('account_id', Filament::auth()->id());
                        $set('feedback_revision', $own['revision'] ?? 0); $set('outcome', $own['outcome'] ?? null); $set('note', $own['note'] ?? null);
                    } else foreach (['starts_at', 'ends_at', 'state', 'notes', 'team_event_id'] as $field) $set($field, $trial[$field] ?? ($field === 'state' ? 'scheduled' : null));
                });
            $fields[] = Hidden::make('trial_revision');
            if ($key === 'trial') $fields = [...$fields, DateTimePicker::make('starts_at')->label(trans('registration_process.starts_at'))->timezone('Europe/Zurich')->required(),
                DateTimePicker::make('ends_at')->label(trans('registration_process.ends_at'))->timezone('Europe/Zurich')->required()->after('starts_at'),
                Select::make('state')->label(trans('registration_process.trial_state'))->options($options['trial'] ?? [])->required(), Hidden::make('team_event_id'),
                Textarea::make('notes')->label(trans('registration_process.notes'))->maxLength(2000)];
            else $fields = [...$fields, Hidden::make('feedback_revision')->default(0), Select::make('outcome')->label(trans('registration_process.outcome'))->options($options['feedback'] ?? [])->required(),
                Textarea::make('note')->label(trans('registration_process.feedback_note'))->required()->minLength(10)->maxLength(2000)];
        }
        if ($key === 'accept') $fields = [...$fields, Hidden::make('status_id'), ...RegistrationFields::acceptance()];
        if ($key !== 'feedback') $fields[] = Textarea::make('reason')
            ->label(trans($key === 'consent' ? 'registration_process.consent_evidence' : 'registration_process.reason'))->required()->minLength(10)->maxLength(1000);
        return $fields;
    }
}
