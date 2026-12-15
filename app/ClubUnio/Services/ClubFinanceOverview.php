<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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

        $ledgerEnabled = AccountingProvider::current($tenant) === AccountingProvider::ERPNEXT;

        return $result + ['ledger_enabled' => $ledgerEnabled, 'ledger' => $ledgerEnabled ? $this->ledger($tenant, $today) : null];
    }

    private function ledger(Tenant $tenant, string $today): ?array
    {
        try {
            $config = app(ErpNextConfiguration::class)->verifiedConnection($tenant);
            $values = app(ErpNextClient::class)->financeDashboard($config);
        } catch (HttpExceptionInterface) {
            return null;
        }

        if (($values['site_uuid'] ?? null) !== $config['site_id']
            || ($values['company'] ?? null) !== $config['company']
            || ($values['currency'] ?? null) !== 'CHF' || ($values['as_of'] ?? null) !== $today
            || ! array_key_exists('cash_cents', $values)
            || ! array_key_exists('result_cents', $values)
            || ! array_key_exists('budget', $values)
            || ($values['cash_cents'] !== null && ! is_int($values['cash_cents']))
            || ($values['result_cents'] !== null && ! is_int($values['result_cents']))) {
            return null;
        }

        $budget = $values['budget'];
        if (is_array($budget) && is_int($budget['amount_cents'] ?? null) && $budget['amount_cents'] > 0
            && is_int($budget['booked_cents'] ?? null)) {
            return $values;
        }

        return array_replace($values, ['budget' => null]);
    }
}
