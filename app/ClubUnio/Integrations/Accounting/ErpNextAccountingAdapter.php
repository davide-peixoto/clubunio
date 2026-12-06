<?php
namespace App\ClubUnio\Integrations\Accounting;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AccountingProvider, ErpNextInvoiceTransferService};

// Reuses existing claims, permissions and transfer guards. No second write path.
final class ErpNextAccountingAdapter implements AccountingAdapter
{
    public function __construct(private ErpNextInvoiceTransferService $transfers) {}
    public function provider(): string { return 'erpnext'; }
    public function transferDraft(Account $actor, Tenant $tenant, int $invoiceId, int $revision): object
    {
        AccountingProvider::require($tenant, $this->provider());
        return $this->transfers->transfer($actor, $tenant, $invoiceId, $revision);
    }
}
