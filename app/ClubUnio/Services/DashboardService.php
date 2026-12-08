<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\CreditNote;
use App\ClubUnio\Models\Expense;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\MemberChangeRequest;
use App\ClubUnio\Models\Refund;
use App\ClubUnio\Models\Registration;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Models\TrainingSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function overview(Account $actor, Tenant $tenant): array
    {
        abort_unless($actor->fresh()?->hasUnrestrictedBackofficeAccess($tenant), 403);
        $counts = [
            'members' => app(MemberAccessService::class)->activeMembers($tenant),
            'changes' => MemberChangeRequest::where('tenant_id', $tenant->id)->where('state', 'pending'),
            'registrations' => Registration::where('tenant_id', $tenant->id)->where('active', true)->whereHas('status', fn ($q) => $q->where('workflow_key', 'review')),
            'expenses_review' => Expense::where('tenant_id', $tenant->id)->where('active', true)->whereHas('status', fn ($q) => $q->where('code', 'F')),
            'expenses_payment' => Expense::where('tenant_id', $tenant->id)->where('active', true)->whereHas('status', fn ($q) => $q->where('code', 'Z')),
            'training_slots' => TrainingSlot::where('tenant_id', $tenant->id)->where('active', true),
            'credits' => CreditNote::where('tenant_id', $tenant->id)->whereHas('status', fn ($q) => $q->whereIn('code', ['draft', 'released'])),
            'refunds' => Refund::where('tenant_id', $tenant->id)->whereHas('status', fn ($q) => $q->where('code', 'draft')),
        ];
        $query = DB::connection('clubunio')->query();
        foreach ($counts as $name => $count) {
            $query->selectSub($count->selectRaw('count(*)')->toBase(), $name);
        }

        $open = $this->aggregateOpenInvoices($tenant);
        $row = (array) $query->fromSub($open, 'open_totals')->crossJoinSub($this->refundableCashQuery($tenant), 'cash_totals')
            ->addSelect('open_totals.total as open_count', 'open_totals.amount as open_amount', 'cash_totals.amount as refundable_cents')->first();
        $amount = (string) $row['open_amount'];

        return array_replace(array_map(intval(...), $row), ['open_amount' => $amount]);
    }

    public function refundableCash(Account $actor, Tenant $tenant): int
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'credits', 'view');

        return (int) $this->refundableCashQuery($tenant)->value('amount');
    }

    private function refundableCashQuery(Tenant $tenant): \Illuminate\Database\Query\Builder
    {
        return DB::connection('clubunio')->table('clubora.bexio_balances as b')->join('clubora.invoices as i', fn ($j) => $j->on('i.id', '=', 'b.object_id')->on('i.tenant_id', '=', 'b.tenant_id'))
            ->where('b.tenant_id', $tenant->id)->where('b.object_type', 'invoice')->where('i.active', true)
            ->selectRaw("COALESCE(SUM(GREATEST(0,COALESCE(b.cash_excess_cents,0)-(SELECT COALESCE(SUM(r.amount_cents),0) FROM clubora.refunds r
                JOIN clubora.financial_adjustment_statuses s ON s.id=r.status_id AND s.tenant_id=r.tenant_id WHERE r.invoice_id=i.id AND r.tenant_id=i.tenant_id AND s.code<>'cancelled'))),0) AS amount");
    }

    public function newMembersMonthly(Account $actor, Tenant $tenant): array
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'members', 'view');
        $first = now('Europe/Zurich')->startOfMonth()->subMonths(11);
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $months[$first->copy()->addMonths($i)->format('Y-m')] = 0;
        }
        $counts = DB::connection('clubunio')->table('clubora.members')->where('tenant_id', $tenant->id)->whereNull('archived_at')
            ->where('recorded_at', '>=', $first->toDateTimeString())->where('recorded_at', '<=', now('Europe/Zurich')->toDateTimeString())
            ->selectRaw("to_char(recorded_at, 'YYYY-MM') as month, count(*) as total")->groupBy('month')->pluck('total', 'month');

        return array_replace($months, $counts->map(fn ($count) => (int) $count)->all());
    }

    private function invoiceTotals(Account $actor, Tenant $tenant): \Illuminate\Database\Query\Builder
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'view');

        return DB::connection('clubunio')->table('clubora.invoices as i')
            ->leftJoin('clubora.invoice_lines as p', fn ($join) => $join->on('p.invoice_id', '=', 'i.id')->on('p.tenant_id', '=', 'i.tenant_id')->where('p.active', true))
            ->leftJoin('clubora.invoice_line_statuses as st', fn ($join) => $join->on('st.id', '=', 'p.status_id')->on('st.tenant_id', '=', 'p.tenant_id'))
            ->leftJoin('clubora.bexio_balances as b', fn ($join) => $join->on('b.object_id', '=', 'i.id')->on('b.tenant_id', '=', 'i.tenant_id')->where('b.object_type', 'invoice'))
            ->where('i.tenant_id', $tenant->id)->where('i.active', true)->groupBy('i.id', 'i.season_id')
            ->whereNotIn('i.id', app(LegacyInvoiceArchive::class)->archivedIds())
            ->selectRaw("i.id, i.season_id, count(p.id) as position_count, COALESCE(sum(COALESCE(NULLIF(p.net_amount,0),NULLIF(p.gross_amount,0),0)),0) + MAX(i.rounding_cents)/100.0 as amount,
                count(p.id) FILTER (WHERE st.code IN ('O','T','U')) as open_count, count(p.id) FILTER (WHERE st.code='B') as paid_count,
                count(p.id) FILTER (WHERE st.code='T') as partial_count, MAX(b.remote_status) as remote_status,
                count(p.id) FILTER (WHERE st.code='S') as cancelled_count, count(p.id) FILTER (WHERE st.code='E') as draft_count,
                CASE WHEN MAX(b.remote_status) IN ('7','19','9') THEN 0 ELSE COALESCE(MAX(b.remaining_cents)/100.0, sum(COALESCE(NULLIF(p.net_amount,0),NULLIF(p.gross_amount,0),0)) FILTER (WHERE st.code IN ('O','T','U')) + MAX(i.rounding_cents)/100.0,0) END as open_amount");
    }

    public function invoicesByStatus(Account $actor, Tenant $tenant): array
    {
        return DB::connection('clubunio')->query()->fromSub($this->invoiceTotals($actor, $tenant), 'totals')
            ->selectRaw("CASE WHEN remote_status='19' THEN 'Storniert' WHEN remote_status='7' THEN 'Entwurf' WHEN remote_status='9' THEN 'Bezahlt' WHEN remote_status='16' THEN 'Teilbezahlt' WHEN remote_status IN ('8','31') THEN 'Offen' WHEN position_count>0 AND cancelled_count=position_count THEN 'Storniert' WHEN position_count>0 AND draft_count=position_count THEN 'Entwurf' WHEN position_count=0 THEN 'Ohne Position' WHEN partial_count>0 THEN 'Teilbezahlt' WHEN open_count>0 THEN 'Offen' WHEN paid_count=position_count THEN 'Bezahlt' ELSE 'Teilweise' END as status, count(*) as total, sum(amount) as amount")
            ->groupBy('status')->orderBy('status')->get()->map(fn ($row) => (array) $row)->all();
    }

    public function invoicesBySeason(Account $actor, Tenant $tenant): array
    {
        return DB::connection('clubunio')->query()->fromSub($this->invoiceTotals($actor, $tenant), 'totals')
            ->leftJoin('clubora.seasons as s', fn ($join) => $join->on('s.id', '=', 'totals.season_id')->where('s.tenant_id', $tenant->id)->where('s.active', true))
            ->selectRaw("s.id as season_id, COALESCE(s.name,'Ohne Saison') as season, count(*) as total, sum(amount) as amount, sum(open_amount) as open_amount")
            ->groupBy('s.id', 's.name')->orderByDesc('s.id')->limit(10)->get()->map(fn ($row) => (array) $row)->all();
    }

    public function openInvoices(Account $actor, Tenant $tenant, bool $includeArchived = false): Builder
    {
        abort_unless(app(ModulePermissionService::class)->allows($actor, $tenant, 'invoices', 'view')
            || app(ModulePermissionService::class)->allows($actor, $tenant, 'reports', 'view'), 403);

        return $this->scopeOpenInvoices(app(LegacyInvoiceArchive::class)->apply(
            Invoice::where('tenant_id', $tenant->id)->where('active', true), $includeArchived), $tenant);
    }

    public function scopeOpenInvoices(Builder $query, Tenant $tenant): Builder
    {
        return $query->where('clubora.invoices.tenant_id', $tenant->id)->where(fn ($q) => $q
            ->whereHas('bexioBalance', fn ($b) => $b->where('tenant_id', $tenant->id)->where(fn ($q) => $q->whereNull('remote_status')->orWhereNotIn('remote_status', ['7', '19', '9']))->where('remaining_cents', '>', 0))
            ->orWhere(fn ($q) => $q->whereDoesntHave('bexioBalance')->whereHas('activeLines', fn ($p) => $p->whereHas('status', fn ($s) => $s->whereIn('code', ['O', 'T', 'U'])))))
            ->select('clubora.invoices.*')->selectRaw("COALESCE(
                (SELECT b.remaining_cents/100.0 FROM clubora.bexio_balances b WHERE b.object_type='invoice' AND b.object_id=invoices.id AND b.tenant_id=invoices.tenant_id),
                (SELECT COALESCE(sum(COALESCE(NULLIF(p.net_amount,0),NULLIF(p.gross_amount,0),0)),0) FROM clubora.invoice_lines p
                 JOIN clubora.invoice_line_statuses s ON s.id=p.status_id AND s.tenant_id=p.tenant_id
                 WHERE p.invoice_id=invoices.id AND p.tenant_id=invoices.tenant_id AND p.active AND s.code IN ('O','T','U')) + invoices.rounding_cents/100.0
                ) as open_amount");
    }

    public function openSummary(Account $actor, Tenant $tenant): array
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'view');
        $totals = $this->aggregateOpenInvoices($tenant)->first();

        return ['count' => (int) $totals->total, 'amount' => $totals->amount];
    }

    /** Same balance precedence as the dossier list, with one grouped line scan. */
    private function aggregateOpenInvoices(Tenant $tenant): \Illuminate\Database\Query\Builder
    {
        $db = DB::connection('clubunio');
        $lines = $db->table('clubora.invoice_lines as p')
            ->join('clubora.invoice_line_statuses as s', fn ($join) => $join->on('s.id', '=', 'p.status_id')->on('s.tenant_id', '=', 'p.tenant_id'))
            ->where('p.tenant_id', $tenant->id)->where('p.active', true)->whereIn('s.code', ['O', 'T', 'U'])
            ->groupBy('p.invoice_id', 'p.tenant_id')
            ->selectRaw('p.invoice_id,p.tenant_id,count(*) as open_count,COALESCE(sum(COALESCE(NULLIF(p.net_amount,0),NULLIF(p.gross_amount,0),0)),0) as amount');

        return $db->table('clubora.invoices as i')
            ->leftJoin('clubora.bexio_balances as b', fn ($join) => $join->on('b.object_id', '=', 'i.id')->on('b.tenant_id', '=', 'i.tenant_id')->where('b.object_type', 'invoice'))
            ->leftJoinSub($lines, 'l', fn ($join) => $join->on('l.invoice_id', '=', 'i.id')->on('l.tenant_id', '=', 'i.tenant_id'))
            ->where('i.tenant_id', $tenant->id)->where('i.active', true)
            ->whereNotIn('i.id', app(LegacyInvoiceArchive::class)->archivedIds())
            ->where(fn ($q) => $q->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('b.remote_status')->orWhereNotIn('b.remote_status', ['7', '19', '9']))->where('b.remaining_cents', '>', 0))->orWhere(fn ($q) => $q->whereNull('b.object_id')->where('l.open_count', '>', 0)))
            ->selectRaw('count(*) as total,COALESCE(sum(COALESCE(b.remaining_cents/100.0,l.amount+i.rounding_cents/100.0)),0) as amount');
    }

    private function summarizeOpenInvoices(Builder $query): \Illuminate\Database\Query\Builder
    {
        return DB::connection('clubunio')->query()->fromSub($query->toBase(), 'open_invoices')
            ->selectRaw('count(*) as total, COALESCE(sum(open_amount), 0) as amount');
    }

    public function ages(Account $actor, Tenant $tenant): array
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'members', 'view');
        $today = now('Europe/Zurich')->toDateString();
        $age = 'extract(year from age(CAST(? AS date), birth_date))';
        $rows = app(MemberAccessService::class)->activeMembers($tenant)
            ->selectRaw("CASE WHEN birth_date IS NULL OR birth_date > CAST(? AS date) THEN 'Unbekannt'
                WHEN $age < 6 THEN '0-5' WHEN $age < 13 THEN '6-12'
                WHEN $age < 18 THEN '13-17' WHEN $age < 30 THEN '18-29'
                WHEN $age < 50 THEN '30-49' ELSE '50+' END AS age_group, count(*) AS total",
                array_fill(0, 6, $today))->groupBy('age_group')->pluck('total', 'age_group');

        return array_replace(array_fill_keys(['0-5', '6-12', '13-17', '18-29', '30-49', '50+', 'Unbekannt'], 0), $rows->map(fn ($n) => (int) $n)->all());
    }
}
