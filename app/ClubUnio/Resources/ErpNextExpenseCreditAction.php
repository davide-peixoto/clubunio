<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextExpenseTransferService;
use App\ClubUnio\Services\ModulePermissionService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ErpNextExpenseCreditAction
{
    public static function make(callable $expense): Action
    {
        return Action::make('erpNextExpenseCredit')->label(trans('erpnext.expense_credit'))
            ->visible(function () use ($expense): bool {
                $actor = Filament::auth()->user();
                $tenant = Filament::getTenant();
                if (! $actor || ! $tenant || AccountingProvider::current($tenant) !== AccountingProvider::ERPNEXT
                    || ! app(ModulePermissionService::class)->allows($actor, $tenant, 'expenses', 'cancel')) {
                    return false;
                }
                $site = app(ErpNextSites::class)->activeSite((int) $tenant->id);
                $record = $expense();

                return $site && ErpNextExpenseTransferService::approved($record) && ! $record->bexio_bill_id
                    && ErpNextExpenseTransferService::query($tenant)->where('expense_id', $record->id)
                        ->where('origin', $site->origin)->where('source_revision', $record->revision)
                        ->where('state', 'open')->whereNotNull('remote_id')->exists();
            })
            ->requiresConfirmation()->modalDescription(trans('erpnext.expense_credit_confirm'))
            ->action(function () use ($expense): void {
                $record = $expense();
                try {
                    app(ErpNextExpenseTransferService::class)->credit(Filament::auth()->user(), Filament::getTenant(),
                        $record->id, $record->revision);
                } catch (HttpExceptionInterface $e) {
                    abort_if(in_array($e->getStatusCode(), [403, 404], true), $e->getStatusCode());
                    Notification::make()->title($e->getMessage())->warning()->send();

                    return;
                }
                Notification::make()->title(trans('erpnext.expense_credit_done'))->success()->send();
            });
    }
}
