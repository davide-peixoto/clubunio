<?php
namespace App\ClubUnio\Integrations\Accounting;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;

final class AccountingAdapterRegistry
{
    public function forTenant(Tenant $tenant): AccountingAdapter
    {
        $provider = AccountingProvider::current($tenant);
        if (app(AccountingFrameworkGate::class)->enabled()) {
            app(AccountingConnections::class)->assertBound($tenant, $provider);
        }

        return match ($provider) {
            'bexio' => app(BexioAccountingAdapter::class),
            'erpnext' => app(ErpNextAccountingAdapter::class),
            default => abort(409),
        };
    }
}
