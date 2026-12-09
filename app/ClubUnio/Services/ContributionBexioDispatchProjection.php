<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Use the latest proven adjustment for later status/release checks, retaining the creation request. */
final class ContributionBexioDispatchProjection
{
    public function current(Tenant $tenant, object $dispatch): object
    {
        if ($dispatch->kind !== 'invoice' || ! Schema::connection('clubunio')->hasTable('clubora.contribution_bexio_adjustments')) {
            return $dispatch;
        }
        abort_unless((int) $dispatch->tenant_id === (int) $tenant->id, 409, trans('contribution_decisions.conflict'));
        $query = DB::connection('clubunio')->table('clubora.contribution_bexio_adjustments')
            ->where('tenant_id', $tenant->id)->where('invoice_id', $dispatch->invoice_id);
        abort_if((clone $query)->where('state', '<>', 'accepted')->exists(), 409, trans('contribution_decisions.pending_adjustment'));
        $last = (clone $query)->where('state', 'accepted')->orderByDesc('id')->first();
        if (! $last) {
            return $dispatch;
        }
        abort_unless((int) $last->dispatch_id === (int) $dispatch->id && $last->remote_invoice_id === (string) $dispatch->remote_id
            && is_string($last->connection_hash) && hash_equals($last->connection_hash, $dispatch->connection_hash), 409, trans('contribution_decisions.conflict'));
        $calc = json_decode($last->calculation, true, 64, JSON_THROW_ON_ERROR);
        $position = json_decode($last->after_position, true, 64, JSON_THROW_ON_ERROR);
        $remote = json_decode($last->remote_after, true, 128, JSON_THROW_ON_ERROR);
        $invoice = Invoice::where('tenant_id', $tenant->id)->findOrFail($dispatch->invoice_id);
        $line = InvoiceLine::where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)
            ->where('active', true)->where('contribution', true)->findOrFail($last->invoice_line_id);
        $money = app(InvoiceWorkflowService::class);
        foreach (['gross', 'discount', 'net'] as $amount) {
            abort_unless(is_int($calc[$amount.'_cents'] ?? null)
                && $money->cents((string) $line->{$amount === 'discount' ? 'discount' : $amount.'_amount'}) === $calc[$amount.'_cents'],
                409, trans('contribution_decisions.conflict'));
        }
        abort_unless($invoice->active && (int) $invoice->member_id === (int) $calc['member_id']
            && (int) $invoice->season_id === (int) $calc['season_id']
            && (string) $line->bexio_product_id === (string) ($calc['bexio_product_id'] ?? '')
            && (string) ($remote['id'] ?? '') === (string) $dispatch->remote_id
            && count($remote['positions'] ?? []) === 1
            && (string) ($remote['positions'][0]['id'] ?? '') === $last->remote_position_id,
            409, trans('contribution_decisions.conflict'));
        $payload = json_decode($dispatch->payload, true, 128, JSON_THROW_ON_ERROR);
        abort_unless(count($payload['positions'] ?? []) === 1, 409, trans('contribution_decisions.conflict'));
        $payload['positions'] = [$position];
        $current = clone $dispatch;
        $current->expected_cents = $calc['net_cents'];
        $current->payload = json_encode($payload, JSON_THROW_ON_ERROR);

        return $current;
    }
}
