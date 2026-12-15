<?php

namespace App\ClubUnio\Resources;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Integrations\Accounting\AccountingAdapterRegistry;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextExpenseTransferService;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use App\ClubUnio\Services\ErpNextInvoiceDeliveryTrial;
use App\ClubUnio\Services\ErpNextInvoiceSmtpSink;
use App\ClubUnio\Services\MessageDeliveryGate;
use App\ClubUnio\Services\InvoiceWorkflowService;
use App\ClubUnio\Services\ModulePermissionService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ErpNextDocumentActions
{
    public static function invoice(callable $invoice): array
    {
        return array_merge(
            self::make($invoice, 'invoice', ErpNextInvoiceTransferService::class, 'send',
                fn (Invoice $record) => $record->active && ! $record->legacy_id && ! $record->bexio_invoice_id
                    && $record->workflowStatus?->code === 'released'),
            self::postingActions($invoice, 'invoice', ErpNextInvoiceTransferService::class, 'send'),
            [self::creditInvoice($invoice), self::deliverInvoice($invoice, false), self::deliverInvoice($invoice, true),
                self::deliverInvoice($invoice, false, smtp: true), self::deliverInvoice($invoice, true, smtp: true)],
        );
    }

    public static function expense(callable $expense): array
    {
        return array_merge(
            self::make($expense, 'expense', ErpNextExpenseTransferService::class, 'approve',
                fn (Expense $record) => ! $record->bexio_bill_id && ErpNextExpenseTransferService::approved($record)),
            self::postingActions($expense, 'expense', ErpNextExpenseTransferService::class, 'approve'),
            [self::attachReceipts($expense), ErpNextExpenseCreditAction::make($expense)],
        );
    }

    private static function attachReceipts(callable $expense): Action
    {
        return Action::make('erpNextExpenseReceipts')->label(trans('erpnext.expense_attachments'))->icon('heroicon-o-paper-clip')
            ->visible(function () use ($expense): bool {
                [$actor, $tenant] = self::context();
                $record = $expense();
                $permissions = app(ModulePermissionService::class);
                $site = app(ErpNextSites::class)->activeSite((int) $tenant->id);
                return $site && ErpNextExpenseTransferService::approved($record) && ! $record->bexio_bill_id
                    && AccountingProvider::current($tenant) === AccountingProvider::ERPNEXT
                    && $permissions->allows($actor, $tenant, 'expenses', 'approve')
                    && $permissions->allows($actor, $tenant, 'expenses', 'download')
                    && ErpNextExpenseTransferService::query($tenant)->where('expense_id', $record->id)
                        ->where('origin', $site->origin)->whereIn('state', ['draft', 'open'])->whereNotNull('remote_id')->exists()
                    && $record->activeLines()->where('tenant_id', $tenant->id)->whereNotNull('storage_reference')->where('storage_reference', '<>', '')->exists();
            })
            ->requiresConfirmation()->modalDescription(trans('erpnext.expense_attachments_confirm'))
            ->action(function () use ($expense): void {
                [$actor, $tenant] = self::context();
                $record = $expense();
                try {
                    $count = app(ErpNextExpenseTransferService::class)->attachReceipts($actor, $tenant, $record->id, $record->revision);
                } catch (HttpExceptionInterface $e) {
                    abort_if($e->getStatusCode() === 403 || $e->getStatusCode() === 404, $e->getStatusCode());
                    Notification::make()->title($e->getMessage())->warning()->send();

                    return;
                }
                Notification::make()->title(trans('erpnext.expense_attachments_done', ['count' => $count]))->success()->send();
            });
    }

    private static function postingActions(callable $document, string $kind, string $service, string $postPermission): array
    {
        $actions = [];
        foreach (['issue' => [$postPermission, 'draft'], 'cancel' => ['cancel', 'open']] as $operation => [$permission, $state]) {
            $actions[] = Action::make('erpNext'.ucfirst($kind).ucfirst($operation))
                ->label(trans('erpnext.'.$kind.'_'.$operation))
                ->visible(function () use ($document, $kind, $service, $permission, $state): bool {
                    [$actor, $tenant] = self::context();
                    $site = app(\App\ClubUnio\Integrations\Accounting\ErpNextSites::class)->activeSite((int) $tenant->id);
                    if (!$site || AccountingProvider::current($tenant) !== AccountingProvider::ERPNEXT
                        || !app(ModulePermissionService::class)->allows($actor, $tenant, $kind.'s', $permission)) {
                        return false;
                    }

                    $row = $service::query($tenant)->where($kind.'_id', $document()->id)
                        ->where('origin', $site->origin)->where('state', $state)->whereNotNull('remote_id')->first();

                    return $row && ($row->credit_requested_on ?? null) === null;
                })
                ->requiresConfirmation()
                ->modalDescription(trans('erpnext.'.$kind.'_'.$operation.'_confirm'))
                ->action(fn () => self::run(fn ($actor, $tenant) => app($service)
                    ->act($actor, $tenant, $document()->id, $document()->revision, $operation)));
        }

        return $actions;
    }

    private static function creditInvoice(callable $invoice): Action
    {
        return Action::make('erpNextInvoiceCredit')->label(trans('erpnext.invoice_credit'))
            ->visible(function () use ($invoice): bool {
                [$actor, $tenant] = self::context();
                $site = app(ErpNextSites::class)->activeSite((int) $tenant->id);
                $record = $invoice();
                if (!$site || AccountingProvider::current($tenant) !== AccountingProvider::ERPNEXT
                    || !$record->active || $record->tax_mode !== 'exempt' || $record->legacy_id || $record->bexio_invoice_id
                    || !app(ModulePermissionService::class)->allows($actor, $tenant, 'invoices', 'cancel')) {
                    return false;
                }

                return ErpNextInvoiceTransferService::query($tenant)->where('invoice_id', $record->id)
                    ->where('origin', $site->origin)->whereIn('state', ['open', 'part_paid', 'paid'])
                    ->whereNotNull('remote_id')->whereNull('credit_remote_id')->exists();
            })
            ->modalDescription(trans('erpnext.invoice_credit_confirm'))
            ->schema([TextInput::make('amount')->label(trans('erpnext.invoice_credit_amount'))->rules(['nullable', 'regex:/^[0-9]{1,9}(?:[.,][0-9]{1,2})?$/'])])
            ->action(fn (array $data) => self::run(fn ($actor, $tenant) => app(ErpNextInvoiceTransferService::class)
                ->credit($actor, $tenant, $invoice()->id, $invoice()->revision,
                    filled($data['amount'] ?? null) ? app(InvoiceWorkflowService::class)->cents(str_replace(',', '.', $data['amount'])) : null)));
    }

    private static function deliverInvoice(callable $invoice, bool $reminder, bool $smtp = false): Action
    {
        $operation = $reminder ? 'reminder' : 'invoice';

        $label = 'erpnext.delivery.'.($smtp ? 'smtp_' : '');

        return Action::make(($smtp ? 'erpNextSmtp' : 'erpNextTrial').ucfirst($operation))->label(trans($label.$operation))
            ->visible(function () use ($invoice, $smtp): bool {
                [$actor, $tenant] = self::context();
                $site = app(ErpNextSites::class)->activeSite((int) $tenant->id);
                $permissions = app(ModulePermissionService::class);
                if (!ErpNextInvoiceDeliveryTrial::enabled() || !$site || AccountingProvider::current($tenant) !== AccountingProvider::ERPNEXT
                    || ($smtp && (!ErpNextInvoiceSmtpSink::configured() || !app(MessageDeliveryGate::class)->allowed()))
                    || !$permissions->allows($actor, $tenant, 'invoices', 'send')
                    || !$permissions->allows($actor, $tenant, 'invoices', 'download')) {
                    return false;
                }

                $row = ErpNextInvoiceTransferService::query($tenant)->where('invoice_id', $invoice()->id)
                    ->where('origin', $site->origin)->whereIn('state', ['open', 'part_paid', 'part_credited'])->first();

                return $row && ErpNextInvoiceDeliveryTrial::canDeliverState($row);
            })
            ->requiresConfirmation()->modalDescription(trans($label.'confirm'))
            ->action(function () use ($invoice, $reminder, $smtp, $label): void {
                [$actor, $tenant] = self::context();
                try {
                    $delivery = app(ErpNextInvoiceDeliveryTrial::class);
                    if ($smtp) {
                        $delivery->deliverSmtp($actor, $tenant, $invoice()->id, $invoice()->revision, $reminder);
                    } else {
                        $delivery->deliver($actor, $tenant, $invoice()->id, $invoice()->revision, $reminder);
                    }
                } catch (HttpExceptionInterface $e) {
                    abort_if(in_array($e->getStatusCode(), [403, 404], true), $e->getStatusCode());
                    Notification::make()->title($e->getMessage())->warning()->send();

                    return;
                }
                Notification::make()->title(trans($label.'confirmed'))->success()->send();
            });
    }

    private static function make(callable $document, string $kind, string $service, string $permission, callable $ready): array
    {
        $row = fn () => $service::query(Filament::getTenant())->where($kind.'_id', $document()->id)->first();
        $enabled = fn () => AccountingProvider::current(Filament::getTenant()) === AccountingProvider::ERPNEXT;
        $route = $kind === 'invoice' ? 'sales-invoice' : 'purchase-invoice';

        return [
            Action::make('exportErpNext')
                ->label(fn () => $row() ? trans('erpnext.retry') : trans('erpnext.send'))
                ->icon('heroicon-o-paper-airplane')
                ->visible(function () use ($document, $kind, $enabled, $permission, $row, $ready) {
                    [$actor, $tenant] = self::context();
                    if (! $enabled() || ! app(ModulePermissionService::class)->allows($actor, $tenant, $kind.'s', $permission)) {
                        return false;
                    }
                    $transfer = $row();

                    return $transfer ? $transfer->state === 'pending' : $ready($document());
                })
                ->requiresConfirmation()
                ->modalDescription($kind === 'invoice' ? trans('erpnext.confirm') : trans('erpnext.expense_confirm'))
                ->action(fn () => self::run(fn ($actor, $tenant) => $kind === 'invoice' && $row() === null
                    ? app(AccountingAdapterRegistry::class)->forTenant($tenant)->transferDraft($actor, $tenant, $document()->id, $document()->revision)
                    : app($service)->transfer($actor, $tenant, $document()->id, $document()->revision))),
            Action::make('erpNextStatus')
                ->label(fn () => self::statusLabel($row()))
                ->color(fn () => ($row()?->status_sync_failed ?? false) ? 'warning' : 'gray')
                ->icon('heroicon-o-arrow-path')
                ->visible(fn () => $enabled() && $row() !== null)
                ->tooltip(fn () => ($row()?->status_sync_failed ?? false) ? trans('erpnext.errors.refresh') : trans('erpnext.refresh'))
                ->action(fn () => self::run(fn ($actor, $tenant) => app($service)->refresh($actor, $tenant, $document()->id))),
            Action::make('openErpNextInvoice')->label(trans('erpnext.open'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->extraAttributes(['rel' => 'noopener'])
                ->visible(fn () => self::url($row(), $route, $kind, $document()->id) !== null)
                ->url(fn () => self::url($row(), $route, $kind, $document()->id), shouldOpenInNewTab: true),
        ];
    }

    private static function url(?object $row, string $route, string $kind, int $id): ?string
    {
        if (! $row?->remote_id || ! preg_match('/^https:\/\/[a-z0-9.-]+$/iD', (string) $row->origin)) {
            return null;
        }
        [$actor, $tenant] = self::context();
        $sites = app(\App\ClubUnio\Integrations\Accounting\ErpNextSites::class);
        if ($site = $sites->activeSite((int) $tenant->id)) {
            return $site->origin === $row->origin && $sites->role($actor, $tenant) !== null
                ? route('clubunio.erpnext-site.open', ['tenant' => $tenant->slug, 'kind' => $kind, 'document' => $id])
                : null;
        }

        return $row->origin.'/desk/'.$route.'/'.rawurlencode($row->remote_id);
    }

    private static function run(callable $operation): void
    {
        try {
            $row = $operation(...self::context());
        } catch (HttpExceptionInterface $e) {
            abort_if($e->getStatusCode() === 403 || $e->getStatusCode() === 404, $e->getStatusCode());
            Notification::make()->title($e->getMessage())->warning()->send();

            return;
        }
        Notification::make()->title(self::stateLabel($row->state))->success()->send();
    }

    private static function stateLabel(?string $state): string
    {
        return $state ? trans('erpnext.states.'.$state) : '';
    }

    private static function statusLabel(?object $row): string
    {
        if ($row?->status_sync_failed ?? false) {
            return trans('erpnext.status_stale', ['state' => self::stateLabel($row->state)]);
        }

        return trans('erpnext.status').': '.self::stateLabel($row?->state);
    }

    /** @return array{Account, Tenant} */
    private static function context(): array
    {
        return [Filament::auth()->user(), Filament::getTenant()];
    }
}
