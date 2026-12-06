<?php
namespace App\ClubUnio\Integrations\Accounting;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AccountingProvider, BexioInvoiceTransferService};

// Reuses existing claims, permissions and transfer guards. No second write path.
final class BexioAccountingAdapter implements AccountingAdapter
{
    public function __construct(private BexioInvoiceTransferService $transfers) {}
    public function provider(): string { return 'bexio'; }
    public function transferDraft(Account $actor, Tenant $tenant, int $invoiceId, int $revision): object
    {
        AccountingProvider::require($tenant, $this->provider());
        return $this->transfers->transfer($actor, $tenant, $invoiceId, $revision);
    }
}
