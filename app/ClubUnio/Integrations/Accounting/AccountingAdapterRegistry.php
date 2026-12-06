<?php
namespace App\ClubUnio\Integrations\Accounting;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;

final class AccountingAdapterRegistry
{
    public function forTenant(Tenant $tenant): AccountingAdapter
    {
        return match (AccountingProvider::current($tenant)) {
            'bexio' => app(BexioAccountingAdapter::class),
            'erpnext' => app(ErpNextAccountingAdapter::class),
            default => abort(409),
        };
    }
}
