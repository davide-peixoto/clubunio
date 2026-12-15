<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingBalances;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\InvoicePdfService;
use Illuminate\Support\Collection;

final class MobileErpNextInvoices
{
    /** @param Collection<int, Invoice> $invoices The already authorized page of invoices. */
    public function forInvoices(Tenant $tenant, Collection $invoices): Collection
    {
        $pdf = app(InvoicePdfService::class);
        $transfers = $pdf->erpNextTransfers($tenant, $invoices);
        $balances = app(AccountingBalances::class)->invoiceBalances($tenant, $transfers->keys()->all());

        return $transfers->map(function (object $row, int $id) use ($pdf, $balances): array {
            $balance = $balances[$id] ?? null;
            $confirmed = ($balance['provider'] ?? null) === AccountingProvider::ERPNEXT
                && ($balance['currency'] ?? null) === 'CHF' && ($balance['remote_id'] ?? null) === $row->remote_id
                && ($balance['observed_at'] ?? null) !== null && ! ($balance['sync_failed'] ?? true);

            return [
                'document_nr' => $row->remote_id,
                'has_pdf' => $pdf->hasErpNextPdf($row),
                'remaining_cents' => $confirmed ? $balance['remaining_cents'] : null,
                'due_on' => $confirmed ? $balance['due_on'] : null,
            ];
        });
    }
}
