<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioBalanceService;
use App\ClubUnio\Services\BexioInvoiceImportService;
use App\ClubUnio\Services\InvoiceAccessService;
use App\ClubUnio\Services\InvoiceTaxService;
use App\ClubUnio\Services\MemberAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MobileInvoiceController
{
    public function query(Account $actor, Tenant $tenant, bool $history = false)
    {
        $access = app(MobileAccess::class);
        $access->enter($actor, $tenant);
        $query = app(InvoiceAccessService::class)->visible($actor, $tenant);
        if (! $access->canViewAllInvoices($actor, $tenant)) {
            $query->whereIn('member_id', app(MemberAccessService::class)->represented($actor, $tenant, false, 'billing')->select('clubora.members.id'));
        }

        app(\App\ClubUnio\Services\LegacyInvoiceArchive::class)->apply($query, $history);

        return app(MobileSeasonScope::class)->invoices($query, $tenant, $history);
    }

    public function index(Request $request)
    {
        $d = $request->validate(['start' => 'nullable|integer|min:0|max:100000', 'limit' => 'nullable|integer|min:1|max:100',
            'member_id' => 'nullable|integer|min:1', 'status_id' => 'nullable|integer|min:1',
            'history' => 'nullable|boolean', 'season_id' => 'nullable|integer|min:1']);
        $tenant = $request->attributes->get('mobile.tenant');
        $query = $this->query($request->attributes->get('mobile.actor'), $tenant, (bool) ($d['history'] ?? false));
        foreach (['member_id', 'status_id', 'season_id'] as $field) {
            if (isset($d[$field])) {
                $query->where($field, $d[$field]);
            }
        }
        $total = (clone $query)->count();
        $rows = $query->select(['id', 'tenant_id', 'member_id', 'season_id', 'status_id', 'bexio_invoice_id', 'legacy_id', 'tax_mode', 'cash_rounding', 'active', 'workflow_status_id', 'revision'])
            ->withSum('activeLines', 'net_amount')->with(['status:id,tenant_id,name,code', 'workflowStatus',
                'bexioBalance' => fn ($query) => $query->where('tenant_id', $tenant->id)->select(['object_id', 'tenant_id', 'object_type', 'remaining_cents', 'total_cents', 'remote_id', 'observed_at'])])
            ->orderByDesc('id')->offset($d['start'] ?? 0)->limit($d['limit'] ?? 20)->get();
        $sources = app(BexioInvoiceImportService::class)->listMetadata($tenant, $rows->pluck('id')->all());
        $erpNext = app(MobileErpNextInvoices::class)->forInvoices($tenant, $rows);
        $rows = $rows->map(function ($row) use ($sources, $erpNext) {
            $summary = app(InvoiceTaxService::class)->calculate([
                ['cents' => app(BexioBalanceService::class)->cents((string) ($row->active_lines_sum_net_amount ?? '0'))]],
                $row->tax_mode === 'inclusive', (bool) $row->cash_rounding);

            $source = $sources->get($row->id);

            $result = ['id' => (int) $row->id, 'member_id' => (int) $row->member_id, 'season_id' => (int) $row->season_id,
                'status_id' => $row->status_id, 'status' => $row->status?->name, 'total_cents' => $summary['total_cents'],
                'currency' => 'CHF', 'has_pdf' => (bool) $row->bexio_invoice_id,
                'payment' => app(\App\ClubUnio\Integrations\InvoicePaymentService::class)->metadata($row),
                'document_nr' => $source?->document_nr, 'issued_on' => $source?->issued_on, 'due_on' => $source?->due_on,
                'remaining_cents' => $row->bexioBalance && $row->bexioBalance->remaining_cents !== null
                    && $row->bexioBalance->remaining_cents >= 0 ? (int) $row->bexioBalance->remaining_cents : null];

            return array_replace($result, $erpNext->get($row->id, []));
        });

        return response()->json(['data' => ['rows' => $rows, 'total' => $total]]);
    }

    public function options(Request $request)
    {
        $d = $request->validate(['search' => 'nullable|string|max:100', 'history' => 'nullable|boolean']);
        $tenant = $request->attributes->get('mobile.tenant');
        $query = $this->query($request->attributes->get('mobile.actor'), $tenant, (bool) ($d['history'] ?? false));
        $db = DB::connection('clubunio');
        $members = $db->table('clubora.members')->where('tenant_id', $tenant->id)->whereIn('id', (clone $query)->select('member_id'));
        if (! empty($d['search'])) {
            $search = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $d['search']).'%';
            $members->where(fn ($q) => $q->where('first_name', 'like', $search)->orWhere('last_name', 'like', $search));
        }
        $season = app(MobileSeasonScope::class)->current($tenant);
        $seasons = $db->table('clubora.seasons')->where('tenant_id', $tenant->id)
            ->where(function ($q) use ($query, $season) {
                $q->whereIn('id', (clone $query)->select('season_id'));
                if ($season) {
                    $q->orWhere('id', $season->id);
                }
            })->orderByRaw('case when id = ? then 0 else 1 end', [$season?->id ?? 0])
            ->orderByDesc('id')->limit(100)->get(['id', 'name as label']);

        return response()->json(['data' => [
            'seasons' => $seasons,
            'members' => $members->orderBy('last_name')->orderBy('first_name')->orderBy('id')->limit(100)->get(['id', 'first_name', 'last_name']),
            'statuses' => $db->table('clubora.invoice_statuses')->where('tenant_id', $tenant->id)->where('active', true)->orderBy('id')->get(['id', 'name']),
        ]]);
    }
}
