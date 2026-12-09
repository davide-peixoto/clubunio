<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Services\SfvMemberService;
use Filament\Actions\Action;
use Filament\Facades\Filament;

class SfvMemberAction
{
    public static function make(): Action
    {
        return Action::make('sfvMember')->label(fn () => trans('association.action'))->icon('heroicon-o-identification')
            ->visible(fn (Member $record) => filled($record->sfv_person_id) && app(SfvMemberService::class)->allowed(Filament::auth()->user(), Filament::getTenant()))
            ->modalSubmitAction(false)->modalCancelActionLabel(trans('workspace.close'))
            ->modalContent(fn (Member $record) => view('clubunio.members.sfv', [
                'details' => app(SfvMemberService::class)->read(Filament::auth()->user(), Filament::getTenant(), $record->id),
                'memberId' => $record->id,
            ]));
    }
}
