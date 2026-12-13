<?php

namespace App\ClubUnio\Resources\InvoiceResource\Pages;

use App\ClubUnio\Models\InvoiceCategory;
use App\ClubUnio\Resources\BexioRecordActions;
use App\ClubUnio\Resources\Concerns\HasModuleOverview;
use App\ClubUnio\Resources\ErpNextDocumentActions;
use App\ClubUnio\Resources\FinancialAdjustmentActions;
use App\ClubUnio\Resources\FormMutation;
use App\ClubUnio\Resources\InvoiceResource;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioInvoiceImportWorkService;
use App\ClubUnio\Integrations\Accounting\AccountingAdapterRegistry;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use App\ClubUnio\Services\InvoiceWorkflowService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use App\ClubUnio\Resources\DossierViewRecord;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ViewInvoice extends DossierViewRecord
{
    use HasModuleOverview;

    protected static string $resource = InvoiceResource::class;

    private bool $importSourceResolved = false;

    private ?bool $resolvedProviderOwned = null;

    private ?object $resolvedImportSource = null;

    protected function importSource(): ?object
    {
        if (! $this->getRecord()->active) return null;
        if (! $this->importSourceResolved) {
            $this->importSourceResolved = true;
            try {
                $this->resolvedImportSource = app(BexioInvoiceImportWorkService::class)->source(
                    Filament::auth()->user(), Filament::getTenant(), $this->getRecord()->id,
                );
            } catch (HttpExceptionInterface $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                    throw $exception;
                }
            }
        }

        return $this->resolvedImportSource;
    }

    protected function locallyEditable(): bool
    {
        if ($this->resolvedProviderOwned === null) {
            try {
                $this->resolvedProviderOwned = app(BexioInvoiceImportWorkService::class)->providerOwned(
                    Filament::auth()->user(), Filament::getTenant(), $this->getRecord()->id,
                );
            } catch (HttpExceptionInterface $exception) {
                if (! in_array($exception->getStatusCode(), [403, 404], true)) {
                    throw $exception;
                }
                $this->resolvedProviderOwned = true;
            }
        }

        return ! $this->resolvedProviderOwned;
    }

    protected function getHeaderActions(): array
    {
        $actor = fn () => Filament::auth()->user();
        $tenant = fn () => Filament::getTenant();
        $editable = fn () => app(InvoiceWorkflowService::class)->editable($actor(), $tenant(), $this->getRecord());
        $mutate = function (string $operation, array $data) use ($actor, $tenant) {
            FormMutation::run($this, fn () => app(InvoiceWorkflowService::class)
                ->change($actor(), $tenant(), $this->getRecord()->id, (int) $data['revision'], $operation, $data));
            $this->redirect(InvoiceResource::getUrl('view', ['record' => $this->getRecord()->id]));
        };
        $revision = fn () => TextInput::make('revision')->label('Version')->readOnly()->required();

        $actions = [
            Action::make('document')->label(trans('bexio_invoice_import.source'))
                ->icon('heroicon-o-document-text')->slideOver()->modalWidth('5xl')
                ->visible(fn () => (bool) ($this->importSource()?->provider_owned ?? false))
                ->modalSubmitAction(false)->modalCancelActionLabel(trans('bexio_invoice_import.close'))
                ->modalContent(function () use ($actor, $tenant) {
                    // Reauthorize on opening; cached visibility is never an access grant.
                    $source = app(BexioInvoiceImportWorkService::class)->source($actor(), $tenant(), $this->getRecord()->id);
                    abort_unless($source?->provider_owned, 404);

                    return view('clubunio.invoices.import-source', ['source' => $source]);
                }),
            ...ErpNextDocumentActions::invoice(fn () => $this->getRecord()),
            BexioRecordActions::status('invoice'),
            BexioRecordActions::invoice('issue'),
            BexioRecordActions::invoice('cancel'),
            Action::make('sendBexio')->label('An Bexio übertragen')->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $this->getRecord()->active && ! $this->getRecord()->legacy_id && ! $this->getRecord()->bexio_invoice_id
                    && $this->getRecord()->workflowStatus?->code === 'released'
                    && BexioConnectionService::canManage($actor(), $tenant())
                    && AccountingProvider::current($tenant()) === AccountingProvider::BEXIO
                    && ! ErpNextInvoiceTransferService::query($tenant())->where('invoice_id', $this->getRecord()->id)->exists())
                ->modalHeading(__('An Bexio übertragen'))->modalSubmitActionLabel(__('An Bexio übertragen'))
                ->modalDescription(__('Ziel: SVS Api Test. Rechnungstexte und Beträge werden übertragen. Anlage als Entwurf, ohne E-Mail oder Zahlung.'))
                ->fillForm(fn () => ['revision' => $this->getRecord()->revision])
                ->schema([$revision(), Checkbox::make('sandbox_confirmed')->label('Übertragung an die verbundene Bexio-Organisation bestätigen')->required()->accepted()])
                ->action(function (array $data) use ($actor, $tenant) {
                    try {
                        $row = FormMutation::run($this, fn () => app(AccountingAdapterRegistry::class)->forTenant($tenant())->transferDraft($actor(), $tenant(), $this->getRecord()->id, (int) $data['revision']));
                    } catch (ValidationException $e) {
                        Notification::make()->title(__('Rechnungsdaten prüfen'))->body(collect($e->errors())->flatten()->first())->warning()->send();

                        return;
                    } catch (HttpException $e) {
                        Notification::make()->title(__('Übertragung nicht ausgeführt'))->body($e->getStatusCode() === 409 ? __('Rechnung neu laden und Auftrag unter Synchronisation prüfen.') : __('Berechtigung oder Zuordnung prüfen.'))->warning()->send();

                        return;
                    } catch (\RuntimeException $e) {
                        Notification::make()->title(__('Bexio nicht verfügbar'))->body(__('Auftrag unter Synchronisation prüfen. Keine unbestätigte Übertragung erneut anlegen.'))->warning()->send();

                        return;
                    }
                    Notification::make()->title($row->state === 'accepted' ? __('In Bexio angelegt') : __('Übertragung nicht bestätigt'))
                        ->body($row->state === 'accepted' ? __('Bexio-ID: :id', ['id' => $row->remote_id]) : __('Den bestehenden Auftrag unter Synchronisation abgleichen. Keine erneute Anlage.'))
                        ->status($row->state === 'accepted' ? 'success' : 'warning')->send();
                    $this->redirect(InvoiceResource::getUrl('view', ['record' => $this->getRecord()->id]));
                }),
            FinancialAdjustmentActions::credit(fn () => $this->getRecord()->id)
                ->visible(fn () => ! $this->getRecord()->legacy_id && $this->getRecord()->active && in_array($this->getRecord()->workflowStatus?->code, ['released', 'cancelled'], true)),
            FinancialAdjustmentActions::refund(fn () => $this->getRecord()->id)
                ->visible(fn () => (bool) $this->getRecord()->bexio_invoice_id && ! $this->getRecord()->legacy_id && BexioConnectionService::canManage($actor(), $tenant())),
            Action::make('archive')->label('Archivieren')->icon('heroicon-o-archive-box')
                ->visible(fn () => $this->getRecord()->active && ! $this->getRecord()->legacy_id && ! $this->getRecord()->bexio_invoice_id && $this->getRecord()->workflowStatus?->code === 'cancelled')
                ->fillForm(fn () => ['revision' => $this->getRecord()->revision])
                ->schema([$revision(), Textarea::make('reason')->label('Begründung')->required()->minLength(3)->maxLength(1000)])
                ->action(fn (array $data) => $mutate('archive', $data)),
            Action::make('restore')->label('Aus Archiv wiederherstellen')->icon('heroicon-o-arrow-uturn-left')
                ->visible(fn () => ! $this->getRecord()->active && ! $this->getRecord()->legacy_id && ! $this->getRecord()->bexio_invoice_id && $this->getRecord()->workflowStatus?->code === 'cancelled')
                ->fillForm(fn () => ['revision' => $this->getRecord()->revision])
                ->schema([$revision(), Textarea::make('reason')->label('Begründung')->required()->minLength(3)->maxLength(1000)])
                ->action(fn (array $data) => $mutate('restore', $data)),
            Action::make('pdf')->label('PDF-Vorschau')->icon('heroicon-o-document')->slideOver()->modalWidth('5xl')
                ->visible(fn () => $this->getRecord()->active && (bool) ($this->getRecord()->bexio_invoice_id || $this->getRecord()->workflow_status_id))
                ->modalSubmitAction(false)->modalCancelActionLabel(__('Schliessen'))->modalContent(fn () => view('clubunio.invoices.preview', [
                    'url' => route('clubunio.invoices.pdf', ['tenant' => $tenant()->slug, 'invoice' => $this->getRecord()->id,
                        'source' => app(\App\ClubUnio\Services\InvoicePdfService::class)->preferredSource($tenant(), $this->getRecord())])])),
            Action::make('editHeader')->label('Bearbeiten')->icon('heroicon-o-pencil-square')->visible($editable)
                ->fillForm(fn () => $this->getRecord()->only(['revision', 'notes', 'tax_mode', 'invoice_category_id']))
                ->schema([$revision(), Select::make('invoice_category_id')->label('Kategorie')
                    ->options(fn () => InvoiceCategory::where('tenant_id', $tenant()->id)->where('active', true)->localizedPluck('name', 'id')),
                    Select::make('tax_mode')->label('Steuerbehandlung')->required()->options(['exempt' => __('Steuerbefreit'), 'inclusive' => __('Endpreise inklusive Steuer')]),
                    Textarea::make('notes')->label('Bemerkungen')->maxLength(4000)])
                ->action(fn (array $data) => $mutate('header', $data)),
            Action::make('release')->label('Intern freigeben')->icon('heroicon-o-check')->visible($editable)
                ->modalDescription(__('Interne Freigabe ohne Bexio-Übertragung oder Versand. Danach sind Positionen gesperrt.'))
                ->fillForm(fn () => ['revision' => $this->getRecord()->revision])->schema([$revision()])
                ->action(fn (array $data) => $mutate('release', $data)),
            Action::make('cancel')->label('Stornieren')->color('danger')->icon('heroicon-o-x-mark')
                ->visible(fn () => $editable() || ($this->getRecord()->active && ! $this->getRecord()->legacy_id && ! $this->getRecord()->bexio_invoice_id
                    && $this->getRecord()->workflowStatus?->code === 'released'
                    && ! ErpNextInvoiceTransferService::query($tenant())->where('invoice_id', $this->getRecord()->id)->exists()))
                ->fillForm(fn () => ['revision' => $this->getRecord()->revision])
                ->schema([$revision(), Textarea::make('reason')->label('Begründung')->required()->minLength(3)->maxLength(1000)])
                ->action(fn (array $data) => $mutate('cancel', $data)),
        ];

        foreach ($actions as $action) {
            if (in_array($action->getName(), ['exportErpNext', 'sendBexio', 'bexio_issue', 'bexio_cancel',
                'createCredit', 'createRefund', 'archive', 'restore', 'editHeader', 'release', 'cancel'], true)) {
                // Keep existing visibility/permissions and additionally block provider-owned mutations.
                $action->hidden(fn () => ! $this->locallyEditable());
            }
        }

        return $actions;
    }

    public function getTitle(): string
    {
        return __('Rechnung #:id', ['id' => $this->getRecord()->legacy_id ?? $this->getRecord()->id]);
    }
}
