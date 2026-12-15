<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Tenant;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Facades\DB;

/**
 * Read model for financial values confirmed by the provider. Callers authorize
 * their module and document visibility before passing document IDs.
 */
final class AccountingBalances
{
    public static function enabled(): bool
    {
        return (bool) config('clubunio-accounting-balances.enabled')
            && (app()->environment('local', 'testing')
                || rtrim((string) config('app.url'), '/') === 'https://dev.clubunio.ch');
    }

    public function verifiedErpObservation(array $remote, string $status, int $total): array
    {
        if (! self::enabled()) {
            return [];
        }

        $outstanding = in_array($status, ['draft', 'cancelled'], true)
            ? 0
            : $this->exactCents($remote['outstanding_amount'] ?? null);
        $date = $remote['due_date'] ?? null;

        return [
            'balance_observed_at' => now(),
            'balance_state' => $status,
            'balance_due_on' => self::validDate($date) ? $date : null,
            // An unexplained ERP balance is not safe to use in a total.
            'balance_remaining_cents' => $outstanding !== null && $outstanding >= 0 && $outstanding <= $total ? $outstanding : null,
        ];
    }

    public function forInvoice(Tenant $tenant, int $invoiceId): ?array
    {
        return $this->invoiceBalances($tenant, [$invoiceId])[$invoiceId] ?? null;
    }

    public function forExpense(Tenant $tenant, int $expenseId): ?array
    {
        return $this->balances($tenant, 'expense', [$expenseId])[$expenseId] ?? null;
    }

    /** @return array<int, array<string, mixed>> keyed by ClubUnio invoice ID */
    public function invoiceBalances(Tenant $tenant, array $invoiceIds): array
    {
        return $this->balances($tenant, 'invoice', $invoiceIds);
    }

    private function balances(Tenant $tenant, string $kind, array $ids): array
    {
        if (! self::enabled() || $ids === []) {
            return [];
        }

        $db = DB::connection('clubunio');
        $legacyId = $kind === 'invoice' ? 'bexio_invoice_id' : 'bexio_bill_id';
        $table = $kind === 'invoice' ? 'invoices' : 'expenses';
        $documents = $db->table("clubora.$table")
            ->where('tenant_id', $tenant->id)->where('active', true)
            ->whereIn('id', $ids)
            ->get(['id', $legacyId])->keyBy('id');
        if ($documents->isEmpty()) {
            return [];
        }
        $bexio = $db->table('clubora.bexio_balances')
            ->where('tenant_id', $tenant->id)->where('object_type', $kind)
            ->whereIn('object_id', $documents->keys())->get()->keyBy('object_id');

        $transferQuery = $kind === 'invoice'
            ? ErpNextInvoiceTransferService::query($tenant)
            : ErpNextExpenseTransferService::query($tenant);
        $erp = $transferQuery
            ->whereNotNull('remote_id')
            ->whereIn($kind.'_id', $documents->keys())
            ->get()->keyBy($kind.'_id');

        $balances = [];
        foreach ($documents as $id => $document) {
            $bexioId = (string) ($document->$legacyId ?? '');
            $bexioRow = $bexio->get($id);
            $erpRow = $erp->get($id);
            if ($bexioId !== '') {
                $balances[$id] = $bexioRow && strcasecmp((string) $bexioRow->remote_id, $bexioId) === 0
                    ? $this->bexioBalance($kind, $bexioRow)
                    : $this->unconfirmedBalance(AccountingProvider::BEXIO, $bexioId);
            } elseif ($erpRow) {
                // A verified ERP document stays bound to its historical transfer.
                $balances[$id] = $this->erpBalance($erpRow);
            }
        }

        return $balances;
    }

    private function bexioBalance(string $kind, object $row): array
    {
        $status = $kind === 'invoice' ? match ((string) $row->remote_status) {
            '7' => 'draft',
            '8', '31' => 'open',
            '9' => 'paid',
            '16' => 'part_paid',
            '19' => 'cancelled',
            default => null,
        } : match ((string) $row->remote_status) {
            'DRAFT' => 'draft',
            'BOOKED' => (int) $row->paid_cents > 0 ? 'part_paid' : 'open',
            'PAID' => 'paid',
            'CANCELLED' => 'cancelled',
            default => null,
        };

        return [
            'provider' => AccountingProvider::BEXIO,
            'remote_id' => (string) $row->remote_id,
            'status' => $status,
            'currency' => 'CHF',
            'total_cents' => (int) $row->total_cents,
            'remaining_cents' => match ($status) {
                'draft', 'cancelled' => 0,
                null => null,
                default => (int) $row->remaining_cents,
            },
            'paid_cents' => (int) $row->paid_cents,
            'credit_cents' => (int) $row->credit_cents,
            'overpaid_cents' => (int) $row->overpaid_cents,
            'due_on' => null,
            'observed_at' => $row->observed_at,
            'sync_failed' => false,
        ];
    }

    private function erpBalance(object $row): array
    {
        if ($row->balance_observed_at === null) {
            return $this->unconfirmedBalance(AccountingProvider::ERPNEXT, (string) $row->remote_id);
        }

        return [
            'provider' => AccountingProvider::ERPNEXT,
            'remote_id' => (string) $row->remote_id,
            'status' => $row->balance_state,
            'currency' => 'CHF',
            'total_cents' => (int) $row->total_cents,
            'remaining_cents' => $row->balance_remaining_cents === null ? null : (int) $row->balance_remaining_cents,
            // Outstanding amount alone does not distinguish cash from credits.
            'paid_cents' => null,
            'credit_cents' => in_array($row->balance_state, ['credited', 'part_credited'], true)
                ? (int) ($row->credit_amount_cents ?? $row->total_cents) : null,
            'overpaid_cents' => null,
            'due_on' => $row->balance_due_on,
            'observed_at' => $row->balance_observed_at,
            'sync_failed' => (bool) ($row->status_sync_failed ?? false) || $row->state !== $row->balance_state,
        ];
    }

    private function unconfirmedBalance(string $provider, string $remoteId): array
    {
        return [
            'provider' => $provider,
            'remote_id' => $remoteId,
            'status' => null,
            'currency' => null,
            'total_cents' => null,
            'remaining_cents' => null,
            'paid_cents' => null,
            'credit_cents' => null,
            'overpaid_cents' => null,
            'due_on' => null,
            'observed_at' => null,
            'sync_failed' => false,
        ];
    }

    private static function validDate(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private function exactCents(mixed $value): ?int
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return null;
        }
        try {
            return BigDecimal::of((string) $value)->multipliedBy(100)->toInt();
        } catch (MathException) {
            return null;
        }
    }
}
