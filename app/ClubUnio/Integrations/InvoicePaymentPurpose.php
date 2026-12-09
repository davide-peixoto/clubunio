<?php

namespace App\ClubUnio\Integrations;

use App\ClubUnio\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Classify current persisted business evidence, never labels or client input. */
final class InvoicePaymentPurpose
{
    public function purpose(Invoice $invoice, bool $lock = false): ?string
    {
        $schema = Schema::connection('clubunio');
        if (! $schema->hasTable('clubora.invoices')
            || ! $schema->hasColumns('clubora.invoices', ['id', 'tenant_id', 'active'])
            || ! $schema->hasTable('clubora.invoice_lines')
            || ! $schema->hasColumns('clubora.invoice_lines', ['invoice_id', 'tenant_id', 'active', 'contribution'])) {
            return null;
        }

        $db = DB::connection('clubunio');
        $query = $db->table('clubora.invoices')->where('tenant_id', $invoice->tenant_id)
            ->where('id', $invoice->id)->where('active', true);
        $fresh = ($lock ? $query->sharedLock() : $query)->first();
        if (! $fresh) {
            return null;
        }

        $category = null;
        if (isset($fresh->invoice_category_id)) {
            if (! $schema->hasTable('clubora.invoice_categories')
                || ! $schema->hasColumns('clubora.invoice_categories', ['id', 'tenant_id', 'active', 'code'])) {
                return null;
            }
            $query = $db->table('clubora.invoice_categories')->where('id', $fresh->invoice_category_id)
                ->where('tenant_id', $fresh->tenant_id)->where('active', true);
            $category = ($lock ? $query->sharedLock() : $query)->value('code');
            if ($category === null) {
                return null;
            }
        }

        $query = $db->table('clubora.invoice_lines')->where('invoice_id', $fresh->id)->where('active', true);
        $lines = ($lock ? $query->sharedLock() : $query)->get(['tenant_id', 'contribution']);
        if ($lines->isEmpty() || $lines->contains(fn ($row) => (int) $row->tenant_id !== (int) $fresh->tenant_id)) {
            return null;
        }
        $total = $lines->count();
        $contribution = $lines->filter(fn ($row) => $row->contribution !== null && (string) $row->contribution === '1')->count();
        $ordinary = $lines->filter(fn ($row) => $row->contribution !== null && in_array($row->contribution, [false, 0, '0'], true))->count();
        if ($contribution > 0 && $ordinary > 0) {
            return null;
        }

        // The explicit contribution category also protects older rows whose line flags are unset.
        if ($category === 'contribution' || $contribution === $total) {
            return 'membership_fee';
        }
        if ($ordinary === $total && in_array($category, ['fine', 'kit', 'merchandise', 'other'], true)) {
            return 'general_invoice';
        }

        return null;
    }
}
