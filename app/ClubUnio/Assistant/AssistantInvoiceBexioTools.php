<?php

namespace App\ClubUnio\Assistant;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioReconciliationService;
use Illuminate\Support\Facades\DB;

class AssistantInvoiceBexioTools
{
    public function check(Account $actor, Tenant $tenant, int $invoiceId): array
    {
        $service = app(BexioReconciliationService::class);
        // Existing per-document permissions and sandbox/legacy safeguards apply.
        $invoice = $service->document($actor, $tenant, 'invoice', $invoiceId);
        $revision = (string) $invoice->revision;
        $remote = (string) $invoice->bexio_invoice_id;
        $state = 'not_linked';
        $checkId = null;
        if (trim($remote) !== '') {
            $checkId = $service->previewNow($actor, $tenant, 'invoice', $invoiceId);
            $check = DB::connection('clubunio')->table('clubora.bexio_checks')
                ->where('tenant_id', $tenant->id)->where('actor_id', $actor->id)->find($checkId);
            abort_unless($check && (int) $check->object_id === $invoiceId && $check->object_type === 'invoice', 409);
            $state = in_array($check->state, ['ready', 'unchanged'], true) ? 'status_checked' : 'failed';
            if ($check->state === 'disabled') {
                $state = 'disabled';
            }
            $current = Invoice::where('tenant_id', $tenant->id)->where('active', true)->findOrFail($invoiceId);
            if ((string) $current->revision !== $revision || (string) $current->bexio_invoice_id !== $remote) {
                $state = 'stale';
            }
        }

        return ['title' => trans('assistant_billing.bexio'), 'summary' => trans('assistant_billing.bexio_coverage'),
            'rows' => [['id' => $invoiceId, 'label' => trans('assistant_billing.invoice', ['id' => $invoiceId]),
                'status_label' => trans('assistant_billing.bexio_state.'.$state), 'state' => $state, 'check_id' => $checkId]],
            'total' => 1, 'returned' => 1, 'has_more' => false,
            'coverage' => ['scope' => 'single_invoice_status_and_amount', 'checked_at' => now()->toIso8601String(),
                'full_transfer_verified' => false, 'changes_applied' => false]];
    }
}
