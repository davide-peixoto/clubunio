<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Services\{AccountingProvider, ErpNextRepresentativeAddress, MemberBillingRecipientService, RepresentativeService};
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\{Hidden, TextInput};
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

final class ErpNextRepresentativeAddressAction
{
    public static function make(): Action
    {
        $fields = ['street' => 120, 'house_number' => 20, 'postal_code' => 4, 'city' => 120];

        return Action::make('erpnextRepresentativeAddress')->label(trans('erpnext.recipient_address.title'))
            ->icon('heroicon-o-map-pin')
            ->visible(function (Member $record): bool {
                $tenant = Filament::getTenant();
                if (! $tenant || $record->billing_recipient_mode !== 'representative'
                    || ! app(ErpNextSites::class)->activeSite((int) $tenant->id)
                    || AccountingProvider::current($tenant) !== AccountingProvider::ERPNEXT
                    || ! ProfileUi::allows('members', 'update')
                    || ! Filament::auth()->user()->hasUnrestrictedBackofficeAccess($tenant)
                    || ! app(MemberBillingRecipientService::class)->enabled($tenant)) {
                    return false;
                }
                try {
                    app(MemberBillingRecipientService::class)->identity($record);
                } catch (ValidationException) {
                    return false;
                }

                return true;
            })
            ->modalDescription(trans('erpnext.recipient_address.help'))
            ->fillForm(function (Member $record) use ($fields): array {
                app(RepresentativeService::class)->authorize(Filament::auth()->user(), Filament::getTenant(), $record);
                $identity = app(MemberBillingRecipientService::class)->identity($record);
                $addresses = app(ErpNextRepresentativeAddress::class);
                $address = $addresses->read($record, $identity);

                return array_intersect_key((array) $address, $fields) + ['version' => $addresses->formVersion($record, $identity, $address)];
            })
            ->schema([Hidden::make('version')->required(), ...array_map(
                fn (string $name, int $length) => TextInput::make($name)->maxLength($length)
                    ->required($name !== 'house_number')->label(trans('erpnext.recipient_address.'.$name)),
                array_keys($fields), array_values($fields)
            )])
            ->action(function (Member $record, array $data, $livewire): void {
                FormMutation::run($livewire, fn () => app(ErpNextRepresentativeAddress::class)
                    ->save(Filament::auth()->user(), Filament::getTenant(), $record->id, $data));
                Notification::make()->title(trans('erpnext.recipient_address.saved'))->success()->send();
            });
    }
}
