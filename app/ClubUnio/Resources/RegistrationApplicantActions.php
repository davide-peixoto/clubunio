<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\{Account, Registration};
use App\ClubUnio\Services\{ModulePermissionService, RegistrationApplicantService};
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\DB;

final class RegistrationApplicantActions
{
    public static function make(): array
    {
        $service = fn () => app(RegistrationApplicantService::class);
        $allowed = fn () => $service()->enabled(Filament::getTenant())
            && app(ModulePermissionService::class)->allows(Filament::auth()->user(), Filament::getTenant(), 'registrations', 'accept');
        $options = fn (Registration $record) => $service()->table()->where('tenant_id', Filament::getTenant()->id)
            ->where('registration_id', $record->id)->where('state', 'review')->pluck('id')->mapWithKeys(fn ($id) => [$id => trans('registration_onboarding.invitation').' #'.$id])->all();
        return [
            Action::make('applicantAccess')->label(trans('registration_onboarding.access'))->icon('heroicon-o-device-phone-mobile')
                ->visible($allowed)->slideOver()->modalSubmitAction(false)->modalCancelActionLabel(__('Schliessen'))
                ->modalContent(fn (Registration $record) => view('clubunio.registration-applicant-invitations', ['invitations' => $service()->table()
                    ->where('tenant_id', Filament::getTenant()->id)->where('registration_id', $record->id)->orderBy('id')->get()])),
            Action::make('approveApplicantAccess')->label(trans('registration_onboarding.approve'))->icon('heroicon-o-check-badge')
                ->visible(fn (Registration $record) => $allowed() && $options($record) !== [])->slideOver()
                ->modalDescription(trans('registration_onboarding.review_hint'))
                ->schema([Select::make('invitation')->label(trans('registration_onboarding.invitation'))->options($options)->required()])
                ->action(fn (Registration $record, array $data, $livewire) => FormMutation::run($livewire,
                    fn () => $service()->approve(Filament::auth()->user(), Filament::getTenant(), $record->id, (int) $data['invitation']))),
            Action::make('linkApplicantAccount')->label(trans('registration_onboarding.link_existing'))->icon('heroicon-o-link')->visible($allowed)->slideOver()
                ->modalDescription(trans('registration_onboarding.review_hint'))
                ->schema([
                    Select::make('invitation')->label(trans('registration_onboarding.invitation'))->required()->options(fn (Registration $record) => $service()->table()
                        ->where('tenant_id', Filament::getTenant()->id)->where('registration_id', $record->id)->whereIn('state', ['review', 'attention'])->pluck('id')->mapWithKeys(fn ($id) => [$id => '#'.$id])->all()),
                    Select::make('account')->label(trans('registration_onboarding.account'))->required()->searchable()->options(fn () => Account::where('active', true)->where('api_only', false)
                        ->where(fn ($query) => $query->whereIn('id', DB::connection('clubunio')->table('clubora.tenant_accounts')->where('tenant_id', Filament::getTenant()->id)->select('account_id'))
                            ->orWhereIn('id', $service()->table()->where('tenant_id', Filament::getTenant()->id)->where('state', 'claimed')->whereNotNull('account_id')->select('account_id')))
                        ->orderBy('display_name')->get()->mapWithKeys(fn ($a) => [$a->id => $a->display_name.' · '.$a->username])->all()),
                ])
                ->action(fn (Registration $record, array $data, $livewire) => FormMutation::run($livewire,
                    fn () => $service()->linkExisting(Filament::auth()->user(), Filament::getTenant(), $record->id, (int) $data['invitation'], (int) $data['account']))),
            Action::make('revokeApplicantAccess')->label(trans('registration_onboarding.revoke'))->icon('heroicon-o-no-symbol')->visible($allowed)->slideOver()
                ->schema([Select::make('invitation')->label(trans('registration_onboarding.invitation'))->required()->options(fn (Registration $record) => $service()->table()
                    ->where('tenant_id', Filament::getTenant()->id)->where('registration_id', $record->id)->where('state', '!=', 'revoked')
                    ->pluck('id')->mapWithKeys(fn ($id) => [$id => '#'.$id])->all())])
                ->action(fn (Registration $record, array $data, $livewire) => FormMutation::run($livewire,
                    fn () => $service()->revoke(Filament::auth()->user(), Filament::getTenant(), $record->id, (int) $data['invitation']))),
        ];
    }
}
