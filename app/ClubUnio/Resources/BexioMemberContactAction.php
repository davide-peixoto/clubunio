<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioContactSyncService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;

class BexioMemberContactAction
{
    public static function make(): Action
    {
        return Action::make('bexioMemberContact')->label(fn () => trans('bexio_contacts.queue'))->icon('heroicon-o-arrow-path')
            ->visible(fn (Member $record) => BexioConnectionService::canManage(Filament::auth()->user(), Filament::getTenant())
                && $record->archived_at === null && (int) $record->tenant_id === (int) Filament::getTenant()?->id
                && ProfileUi::allows('members', 'view'))
            ->requiresConfirmation()->modalDescription(fn () => trans('bexio_contacts.queue_description'))
            ->action(function (Member $record, $livewire) {
                FormMutation::run($livewire, fn () => app(BexioContactSyncService::class)->request(Filament::auth()->user(), Filament::getTenant(), $record->id));
                Notification::make()->title(trans('bexio_contacts.queued'))->success()->send();
            });
    }
}
