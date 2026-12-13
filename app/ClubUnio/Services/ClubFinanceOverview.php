<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ClubFinanceOverview
{
    public function forClub(Account $actor, Tenant $tenant): array
    {
        $permissions = app(ModulePermissionService::class);
        $permissions->authorize($actor, $tenant, 'invoices', 'view');
        $balances = app(AccountingBalances::class);
        $today = now('Europe/Zurich')->toDateString();
        $result = ['open' => 0, 'overdue' => 0, 'unknown' => 0, 'undated' => 0, 'last_known' => null, 'observed' => 0];
        $table = DB::connection('clubunio')->table('clubora.invoices');
        $table->where('tenant_id', $tenant->id)->where('active', true)
            ->where(function ($query) use ($tenant) {
                $query->whereNotNull('bexio_invoice_id')->orWhereIn('id',
                    ErpNextInvoiceTransferService::query($tenant)->whereNotNull('remote_id')->select('invoice_id'));
            })
            ->select('id')->chunkById(250, function (Collection $rows) use ($tenant, $balances, $today, &$result): void {
                $observations = $balances->invoiceBalances($tenant, $rows->pluck('id')->all());
                foreach ($rows as $row) {
                    $balance = $observations[$row->id] ?? null;
                    if (in_array($balance['status'] ?? null, ['draft', 'cancelled'], true)) {
                        continue;
                    }
                    $remaining = $balance['remaining_cents'] ?? null;
                    if ($remaining === null || ($balance['observed_at'] ?? null) === null || ($balance['sync_failed'] ?? false)
                        || ($balance['currency'] ?? null) !== 'CHF') {
                        $result['unknown']++;

                        continue;
                    }
                    $result['observed']++;
                    $result['open'] += max(0, $remaining);
                    $due = $balance['due_on'] ?? null;
                    if ($remaining > 0) {
                        if ($due === null) {
                            $result['undated']++;
                        } elseif ($due < $today) {
                            $result['overdue'] += $remaining;
                        }
                    }
                    $observed = (string) $balance['observed_at'];
                    if ($result['last_known'] === null || $observed < $result['last_known']) {
                        $result['last_known'] = $observed;
                    }
                }
            });

        return $result;
    }
}
