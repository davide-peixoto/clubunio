<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Mobile\MobileReadContext;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Existing contribution only. No creation, provider mutation, queues or notification. */
final class ContributionInvoiceAdjustmentService
{
    private const TABLES = ['invoices', 'invoice_lines', 'invoice_workflow_statuses', 'invoice_line_statuses',
        'bexio_invoice_imports', 'bexio_balances', 'bexio_sandbox_dispatches', 'erpnext_invoice_transfers',
        'credit_notes', 'refunds', 'customer_credit_allocations', 'sync_work_items', 'team_players', 'team_seasons', 'object_changes'];

    private function fail(string $reason): never
    {
        throw ValidationException::withMessages(['contribution' => trans('contribution_decisions.'.$reason)]);
    }

    /** Discard request-local read proofs for this check, then restore the caller's frame. */
    private function freshContext(Closure $run): mixed
    {
        $request = request();
        $matches = static fn (string $key) => in_array($key, [BackofficeReadContext::class, MobileReadContext::class, OwnerSupport::READ_SNAPSHOT], true)
            || str_starts_with($key, PortalReadContext::class.':');
        $saved = array_filter($request->attributes->all(), fn ($key) => $matches($key), ARRAY_FILTER_USE_KEY);
        foreach ($saved as $key => $value) {
            $request->attributes->remove($key);
        }
        try {
            return $run();
        } finally {
            foreach (array_keys($request->attributes->all()) as $key) {
                if ($matches($key)) {
                    $request->attributes->remove($key);
                }
            }
            foreach ($saved as $key => $value) {
                $request->attributes->set($key, $value);
            }
        }
    }

    private function permitted(Account $actor, Tenant $tenant): bool
    {
        return $this->freshContext(function () use ($actor, $tenant): bool {
            $fresh = Account::whereKey($actor->id)->where('active', true)->first();
            if (! $fresh) {
                return false;
            }
            $permissions = app(ModulePermissionService::class);

            return $permissions->allows($fresh, $tenant, 'invoices', 'update')
                && $permissions->allows($fresh, $tenant, 'contributions', 'update');
        });
    }

    private function outcome(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line, string $reason, array $facts = [], string $source = 'local', array $provider = []): array
    {
        return ['editable' => $reason === 'adjustment_ready', 'reason' => 'contribution_decisions.'.$reason, 'source' => $source,
            'fingerprint' => hash_hmac('sha256', json_encode([1, $actor->id, $tenant->id, $invoice->id, $line->id,
                $reason, $source, $facts, $provider], JSON_THROW_ON_ERROR), (string) config('app.key'))]
            + $provider + ['provider_editable' => null, 'provider_reason' => null, 'remote_status_version' => null];
    }

    private function providerInspection(Tenant $tenant, Invoice $invoice): array
    {
        $result = ['provider_editable' => null, 'provider_reason' => 'contribution_decisions.adjustment_provider_unavailable', 'remote_status_version' => null];
        if (DB::connection('clubunio')->transactionLevel() > 0) {
            return array_replace($result, ['provider_reason' => 'contribution_decisions.adjustment_provider_outside_transaction']);
        }
        try {
            $id = (string) $invoice->bexio_invoice_id;
            if (! preg_match('/^[1-9][0-9]{0,14}$/D', $id)) {
                return $result;
            }
            $unbound = array_replace($result, ['provider_reason' => 'contribution_decisions.adjustment_provider_unbound']);
            $bindings = fn () => DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')
                ->where('tenant_id', $tenant->id)->where('kind', 'invoice')->where('invoice_id', $invoice->id)
                ->where('state', 'accepted')->where('remote_id', $id)->orderBy('id')->limit(2)->get();
            $owned = $bindings();
            $connection = app(BexioSandboxFixtureService::class)->connectionHash($tenant);
            if ($owned->count() !== 1 || ! is_string($owned->first()->connection_hash)
                || ! hash_equals($owned->first()->connection_hash, $connection)) {
                return $unbound;
            }
            $data = app(BexioDocumentClient::class)->read($tenant, 'invoice', $id);
            $after = $bindings();
            if ($after->count() !== 1 || (int) $after->first()->id !== (int) $owned->first()->id
                || ! is_string($after->first()->connection_hash) || ! hash_equals($connection, $after->first()->connection_hash)
                || ! hash_equals($connection, app(BexioSandboxFixtureService::class)->connectionHash($tenant))) {
                return $unbound;
            }
            if ((string) ($data['id'] ?? '') !== $id || ! is_array($data['positions'] ?? null)
                || ! array_is_list($data['positions']) || count($data['positions']) > 2000) {
                return $result;
            }
            $version = array_intersect_key($data, array_flip(['id', 'kb_item_status_id', 'updated_at', 'total',
                'total_received_payments', 'total_credit_vouchers', 'total_remaining_payments', 'currency_id', 'contact_id', 'positions']));
            // The read clock is deliberately absent; provider updated_at is a source version.
            $result['remote_status_version'] = hash('sha256', json_encode($this->stableProviderValue($version), JSON_THROW_ON_ERROR));
            $status = (string) ($data['kb_item_status_id'] ?? '');
            if (! in_array($status, ['7', '8', '9', '16', '19', '31'], true)) {
                return $result;
            }
            if ($status !== '7') {
                return array_replace($result, ['provider_editable' => false, 'provider_reason' => 'contribution_decisions.adjustment_provider_not_draft']);
            }
            $money = app(BexioBalanceService::class);
            $balance = $money->normalize('invoice', $data, $money->cents($data['total'] ?? null));
            $result['provider_editable'] = $status === '7' && $balance['paid_cents'] === 0
                && $balance['credit_cents'] === 0 && $balance['overpaid_cents'] === 0;
            $result['provider_reason'] = 'contribution_decisions.'.($result['provider_editable'] ? 'adjustment_provider_draft' : 'adjustment_provider_not_draft');

            return $result;
        } catch (ValidationException) {
            return array_replace($result, ['provider_editable' => false, 'provider_reason' => 'contribution_decisions.adjustment_provider_conflict']);
        } catch (\Throwable) {
            return $result;
        }
    }

    private function stableProviderValue(array $value): array
    {
        unset($value['checked_at'], $value['observed_at']);
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->stableProviderValue($item);
            }
        }
        unset($item);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    public function inspect(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line): array
    {
        if ((int) $invoice->tenant_id !== (int) $tenant->id || (int) $line->tenant_id !== (int) $tenant->id
            || (int) $line->invoice_id !== (int) $invoice->id || ! $invoice->exists || ! $line->exists) {
            return $this->outcome($actor, $tenant, $invoice, $line, 'adjustment_scope');
        }
        if (! $this->permitted($actor, $tenant)) {
            return $this->outcome($actor, $tenant, $invoice, $line, 'adjustment_forbidden');
        }
        try {
            $db = DB::connection('clubunio');
            $listing = $db->getSchemaBuilder()->getTableListing('clubora');
            if (! config('app.key') || array_diff(array_map(fn ($name) => 'clubora.'.$name, self::TABLES), $listing)) {
                return $this->outcome($actor, $tenant, $invoice, $line, 'adjustment_unavailable');
            }
            $invoice = Invoice::where('tenant_id', $tenant->id)->findOrFail($invoice->id);
            $line = InvoiceLine::where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->findOrFail($line->id);
            $lines = $invoice->lines()->where('tenant_id', $tenant->id)->orderBy('id')->limit(151)->get();
            $workflow = $invoice->workflowStatus;
            $statuses = $db->table('clubora.invoice_line_statuses')->where('tenant_id', $tenant->id)
                ->whereIn('id', $lines->pluck('status_id')->filter()->unique())->orderBy('id')->get()->keyBy('id');
            $imports = $db->table('clubora.bexio_invoice_imports')->where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)
                ->orderBy('id')->limit(101)->get();
            $dispatches = $db->table('clubora.bexio_sandbox_dispatches')->where('tenant_id', $tenant->id)->where('kind', 'invoice')
                ->where('invoice_id', $invoice->id)->orderBy('id')->limit(101)->get();
            $evidence = [];
            foreach (['erpnext_invoice_transfers', 'credit_notes', 'refunds', 'customer_credit_allocations'] as $table) {
                $evidence[$table] = $db->table('clubora.'.$table)->where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)
                    ->orderBy('id')->limit(101)->get();
            }
            $evidence['balances'] = $db->table('clubora.bexio_balances')->where('tenant_id', $tenant->id)->where('object_type', 'invoice')
                ->where('object_id', $invoice->id)->orderBy('id')->limit(101)->get();
            $evidence['work'] = $db->table('clubora.sync_work_items')->where('tenant_id', $tenant->id)
                ->whereIn('operation', ['invoice_transfer', 'invoice_action', 'invoice_status', 'invoice_sync', 'invoice_result', 'finance_result', 'dispatch_result'])
                ->where(fn ($q) => $q->where('object_id', $invoice->id)->orWhereIn('object_id', $dispatches->pluck('id')))
                ->whereIn('state', ['pending', 'running', 'attention'])->orderBy('id')->limit(101)->get();
            $duplicates = InvoiceLine::query()->from('clubora.invoice_lines as cl')
                ->join('clubora.invoices as ci', fn ($j) => $j->on('ci.id', '=', 'cl.invoice_id')->on('ci.tenant_id', '=', 'cl.tenant_id'))
                ->where('cl.tenant_id', $tenant->id)->where('cl.active', true)->where('cl.contribution', true)->where('ci.active', true)
                ->where('ci.member_id', $invoice->member_id)->where('ci.season_id', $invoice->season_id)
                ->orderBy('cl.id')->limit(3)->get(['cl.id', 'cl.invoice_id']);
            $players = $db->table('clubora.team_players as tp')->join('clubora.team_seasons as ts', fn ($j) => $j->on('ts.id', '=', 'tp.team_season_id')->on('ts.tenant_id', '=', 'tp.tenant_id'))
                ->where('tp.tenant_id', $tenant->id)->where('tp.member_id', $invoice->member_id)->where('tp.active', true)
                ->where('ts.active', true)->where('ts.season_id', $invoice->season_id)->orderBy('tp.id')->limit(101)->get(['tp.*']);
            // Observation clocks do not version provider status. Content/state changes do.
            $stable = fn ($rows) => $rows->map(fn ($row) => array_diff_key((array) $row,
                array_flip(['checked_at', 'observed_at', 'created_at', 'updated_at'])))->all();
            $facts = [$invoice->getAttributes(), $lines->map->getAttributes()->all(), $workflow?->getAttributes(),
                $statuses->all(), $stable($imports), $stable($dispatches), array_map($stable, $evidence), $duplicates->all(), $stable($players)];
            $source = $invoice->bexio_invoice_id !== null ? 'bexio' : 'local';
            $result = fn (string $reason) => $this->outcome($actor, $tenant, $invoice, $line, $reason, $facts, $source);
            if ($imports->contains(fn ($row) => (bool) $row->provider_owned)) {
                return $this->outcome($actor, $tenant, $invoice, $line, 'adjustment_imported', $facts, 'bexio');
            }
            if ($source === 'bexio') {
                // Official docs (2026-12-01): POST invoice header and separate position POSTs.
                // https://docs.bexio.com/ . Existing clients expose no position update,
                // durable local<->remote position mapping, or uncertain-write recovery.
                // Even a remotely read draft is NOT an editable capability without these.
                return $this->outcome($actor, $tenant, $invoice, $line, 'adjustment_remote_unsupported', $facts,
                    'bexio', $this->providerInspection($tenant, $invoice));
            }
            if (! $invoice->active || $invoice->legacy_id !== null || ! $invoice->member_id || ! $invoice->season_id
                || ! $workflow || (int) $workflow->tenant_id !== (int) $tenant->id || ! $workflow->active || $workflow->code !== 'draft') {
                return $result('adjustment_not_draft');
            }
            if ($invoice->status_id !== null || $imports->isNotEmpty() || $dispatches->isNotEmpty()
                || collect($evidence)->contains(fn ($rows) => $rows->isNotEmpty())) {
                return $result('adjustment_financial_conflict');
            }
            if (! $line->active || ! $line->contribution || $line->legacy_id !== null || $lines->count() > 150 || $players->count() > 100
                || $lines->where('active', true)->contains(fn ($item) => ! ($status = $statuses->get($item->status_id)) || ! $status->active || $status->code !== 'P')
                || $players->contains(fn ($player) => $player->invoice_line_id !== null && (int) $player->invoice_line_id !== (int) $line->id)) {
                return $result('adjustment_position_conflict');
            }
            try {
                $money = app(InvoiceWorkflowService::class);
                foreach ($lines->where('active', true) as $position) {
                    $gross = $money->cents((string) $position->gross_amount);
                    $discount = $money->cents((string) $position->discount);
                    if (! trim((string) $position->description) || $discount > $gross
                        || $money->cents((string) $position->net_amount) !== $gross - $discount) {
                        return $result('adjustment_position_conflict');
                    }
                }
                if (! in_array($invoice->tax_mode, ['exempt', 'inclusive'], true)) {
                    return $result('adjustment_position_conflict');
                }
                app(InvoiceTaxService::class)->summary($invoice, true);
            } catch (ValidationException) {
                return $result('adjustment_position_conflict');
            }
            if ($duplicates->count() !== 1 || (int) $duplicates->first()->id !== (int) $line->id) {
                return $result('adjustment_duplicate');
            }
            if (! app(InvoiceWorkflowService::class)->editable($actor, $tenant, $invoice)) {
                return $result('adjustment_not_draft');
            }

            return $result('adjustment_ready');
        } catch (QueryException|ModelNotFoundException) {
            return $this->outcome($actor, $tenant, $invoice, $line, 'adjustment_unavailable');
        }
    }

    /** $calculation is ContributionInvoiceService::preview() plus confirmed=true. */
    public function apply(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line, array $calculation, string $fingerprint): Invoice
    {
        if (($calculation['confirmed'] ?? null) !== true) {
            $this->fail('adjustment_confirmation');
        }
        if (! $this->permitted($actor, $tenant)) {
            $this->fail('adjustment_forbidden');
        }
        // apply is also called inside Main's transaction. Never reach token/HTTP
        // code here, even for a stale caller object whose remote link just changed.
        $current = Invoice::where('tenant_id', $tenant->id)->find($invoice->id);
        if ($current && $current->bexio_invoice_id !== null) {
            $this->fail('adjustment_remote_unsupported');
        }

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $invoice, $line, $calculation, $fingerprint) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $inspection = $this->inspect($actor, $tenant, $invoice, $line);
            if (! $inspection['editable']) {
                $this->fail(substr($inspection['reason'], strlen('contribution_decisions.')));
            }
            $invoice = Invoice::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($invoice->id);
            Member::where('tenant_id', $tenant->id)->whereKey($invoice->member_id)->lockForUpdate()->firstOrFail();
            $line = InvoiceLine::where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->lockForUpdate()->findOrFail($line->id);
            $locked = $this->inspect($actor, $tenant, $invoice, $line);
            if (! $locked['editable'] || ! preg_match('/^[a-f0-9]{64}$/D', $fingerprint)
                || ! hash_equals($locked['fingerprint'], $fingerprint)) {
                $this->fail('adjustment_changed');
            }
            $primary = $calculation['decision_primary_team_id'] ?? null;
            if ($primary !== null && (! is_int($primary) || $primary < 1)) {
                $this->fail('adjustment_calculation');
            }
            $preview = app(ContributionInvoiceService::class)->preview($actor, $tenant, $invoice->member_id, $invoice->season_id, $primary);
            if (! is_string($calculation['fingerprint'] ?? null) || ! hash_equals($preview['fingerprint'], $calculation['fingerprint'])
                || (int) $preview['existing_invoice_id'] !== (int) $invoice->id) {
                $this->fail('adjustment_calculation_changed');
            }
            foreach (['member_id', 'season_id', 'gross_cents', 'discount_cents', 'net_cents', 'bexio_product_id'] as $field) {
                if (! array_key_exists($field, $calculation) || $calculation[$field] !== $preview[$field]) {
                    $this->fail('adjustment_calculation');
                }
            }
            if (! is_int($preview['gross_cents']) || ! is_int($preview['discount_cents']) || ! is_int($preview['net_cents'])
                || $preview['gross_cents'] < 0 || $preview['gross_cents'] > 99999999999 || $preview['discount_cents'] < 0
                || $preview['net_cents'] !== $preview['gross_cents'] - $preview['discount_cents'] || $preview['net_cents'] < 0
                || ($preview['bexio_product_id'] !== null && (! ctype_digit((string) $preview['bexio_product_id']) || (int) $preview['bexio_product_id'] < 1))) {
                $this->fail('adjustment_calculation');
            }
            if ($line->bexio_catalog_article_id && (string) $line->bexio_product_id !== (string) $preview['bexio_product_id']) {
                $this->fail('adjustment_product_conflict');
            }
            $money = app(InvoiceWorkflowService::class);
            $before = $line->only(['gross_amount', 'discount', 'net_amount', 'bexio_product_id']);
            $invoice = $money->change($actor, $tenant, $invoice->id, (int) $invoice->revision, 'line', [
                'line_id' => $line->id, 'description' => $line->description, 'notes' => $line->notes,
                'gross_amount' => $money->decimal($preview['gross_cents']), 'discount' => $money->decimal($preview['discount_cents']),
            ]);
            $line->refresh()->forceFill(['bexio_product_id' => $preview['bexio_product_id']])->save();
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'invoice_lines', 'object_id' => $line->id, 'before_value' => json_encode($before, JSON_THROW_ON_ERROR),
                'after_value' => json_encode(['action' => 'contribution_adjustment', 'inspection_fingerprint' => $fingerprint,
                    'calculation_fingerprint' => $preview['fingerprint'], 'values' => $line->only(array_keys($before))], JSON_THROW_ON_ERROR)]);
            if (! $this->permitted($actor, $tenant)) {
                $this->fail('adjustment_forbidden');
            }

            return $invoice->refresh();
        });
    }
}
