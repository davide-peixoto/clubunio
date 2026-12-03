<?php
namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\{Registration, Season};
use App\ClubUnio\Services\{AdmissionContributionService, ModulePermissionService, RegistrationProcessService};
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\{DatePicker, Hidden, Select, Textarea, TextInput};
use Filament\Schemas\Components\Utilities\{Get, Set};
use Illuminate\Support\Facades\DB;

class AdmissionContributionActions
{
    public static function policy(): Action
    {
        return Action::make('admissionContributionPolicy')->label(trans('admission_contributions.policy'))->icon('heroicon-o-adjustments-horizontal')
            ->extraModalWindowAttributes(['class' => 'cu-admission-modal'])
            ->visible(fn () => app(RegistrationProcessService::class)->installed() && ProfileUi::allows('contributions', 'update'))
            ->schema([Select::make('season_id')->label(trans('contribution_basis.season'))->required()->live()->options(fn () => Season::where('tenant_id', Filament::getTenant()->id)->where('active', true)->orderByDesc('name')->pluck('name', 'id'))
                ->afterStateUpdated(function ($state, Set $set) { $p = DB::connection('clubunio')->table('clubora.admission_contribution_policies')->where('tenant_id', Filament::getTenant()->id)->where('season_id', $state)->first();
                    foreach (['revision' => $p->revision ?? 0, 'reduced_from' => $p->reduced_from ?? null, 'reduced_percent' => $p->reduced_percent ?? 50, 'family_mode' => $p->family_mode ?? 'strongest'] as $k => $v) $set($k, $v); }),
                Hidden::make('revision')->default(0), DatePicker::make('reduced_from')->label(trans('admission_contributions.reduced_from')),
                TextInput::make('reduced_percent')->label(trans('admission_contributions.reduced_percent'))->integer()->minValue(0)->maxValue(100)->required()->default(50),
                Select::make('family_mode')->label(trans('admission_contributions.family_mode'))->options(['strongest' => trans('admission_contributions.strongest'), 'combine' => trans('admission_contributions.combine')])->default('strongest')->required()])
            ->action(fn (array $data, $livewire) => RegistrationProcessActions::run($livewire, fn () => app(AdmissionContributionService::class)->policy(Filament::auth()->user(), Filament::getTenant(), $data)));
    }

    public static function approve(): Action
    {
        return Action::make('admissionContribution')->label(trans('admission_contributions.approve'))->icon('heroicon-o-currency-dollar')->slideOver()
            ->extraModalWindowAttributes(['class' => 'cu-admission-modal'])
            ->visible(fn (Registration $record) => app(RegistrationProcessService::class)->managed($record) && $record->process?->stage === 'accepted'
                && app(ModulePermissionService::class)->allows(Filament::auth()->user(), Filament::getTenant(), 'contributions', 'approve'))
            ->fillForm(function (Registration $record) { $p = $record->process; $c = app(AdmissionContributionService::class)->context(Filament::getTenant(), $p->member_id, $p->season_id);
                return ['revision' => $c['terms']['revision'] ?? 0, 'process_revision' => $p->revision, 'mode' => $c['terms']['mode'] ?? 'standard',
                    'percentage' => $c['terms']['percentage'] ?? 100, 'fixed_amount' => isset($c['terms']['fixed_cents']) ? app(\App\ClubUnio\Services\InvoiceWorkflowService::class)->decimal($c['terms']['fixed_cents']) : null, 'partner_name' => $c['terms']['partner_name'] ?? null]; })
            ->schema([Hidden::make('revision'), Hidden::make('process_revision'), Select::make('mode')->label(trans('admission_contributions.mode_label'))->options(trans('admission_contributions.mode'))->required()->live(),
                TextInput::make('percentage')->label(trans('admission_contributions.percentage'))->integer()->minValue(0)->maxValue(100)->required(fn (Get $get) => $get('mode') === 'percentage')->visible(fn (Get $get) => $get('mode') === 'percentage'),
                TextInput::make('fixed_amount')->label(trans('admission_contributions.fixed_amount'))->numeric()->minValue(0)->maxValue(999999999.99)->required(fn (Get $get) => $get('mode') === 'fixed')->visible(fn (Get $get) => $get('mode') === 'fixed'),
                TextInput::make('partner_name')->label(trans('admission_contributions.partner'))->maxLength(255)->required(fn (Get $get) => $get('mode') === 'cooperation')->visible(fn (Get $get) => $get('mode') === 'cooperation'),
                Textarea::make('reason')->label(trans('registration_process.reason'))->required()->minLength(10)->maxLength(2000)])
            ->action(fn (Registration $record, array $data, $livewire) => RegistrationProcessActions::run($livewire, fn () => app(AdmissionContributionService::class)->approve(Filament::auth()->user(), Filament::getTenant(), $record->id, $data)));
    }
}
