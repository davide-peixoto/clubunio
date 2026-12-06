<?php
namespace App\ClubUnio\Integrations\Accounting;
use App\ClubUnio\Models\{Account, Tenant};
interface AccountingAdapter
{
    public function provider(): string;
    public function transferDraft(Account $actor, Tenant $tenant, int $invoiceId, int $revision): object;
}
