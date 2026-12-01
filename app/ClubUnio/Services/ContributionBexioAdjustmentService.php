<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Mobile\MobileReadContext;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\ContributionPrimaryTeam;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Durable sandbox-only mutation. Remote acceptance is evidence, not a local rollback promise. */
class ContributionBexioAdjustmentService
{
    private const TABLE = 'clubora.contribution_bexio_adjustments';

    private function db()
    {
        return DB::connection('clubunio');
    }

    private function query()
    {
        return $this->db()->table(self::TABLE);
    }

    private function client(): ContributionBexioAdjustmentClient
    {
        return app(ContributionBexioAdjustmentClient::class);
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['contribution' => trans('contribution_bexio_adjustments.'.$key)]);
    }

    private function check(bool $ok, string $key): void
    {
        if (! $ok) {
            $this->fail($key);
        }
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function decode(mixed $value): array
    {
        return is_array($value) ? $value : json_decode($value, true, 128, JSON_THROW_ON_ERROR);
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($item) => $this->canonical($item), $value);
    }

    private function hash(mixed $value): string
    {
        return hash('sha256', $this->json($this->canonical($value)));
    }

    private function outside(): void
    {
        $this->check($this->db()->transactionLevel() === 0, 'transaction');
    }

    /** Never reuse GET/Livewire/mobile/owner permission snapshots for a write/reconciliation. */
    private function fresh(callable $action): mixed
    {
        $request = request();
        $match = static fn ($key) => in_array($key, [BackofficeReadContext::class, MobileReadContext::class, OwnerSupport::READ_SNAPSHOT], true)
            || str_starts_with($key, PortalReadContext::class.':');
        $saved = array_filter($request->attributes->all(), $match, ARRAY_FILTER_USE_KEY);
        foreach ($saved as $key => $value) {
            $request->attributes->remove($key);
        }
        try {
            return $action();
        } finally {
            foreach (array_keys($request->attributes->all()) as $key) {
                if ($match($key)) {
                    $request->attributes->remove($key);
                }
            }
            foreach ($saved as $key => $value) {
                $request->attributes->set($key, $value);
            }
        }
    }

    private function authorize(Account $actor, Tenant $tenant): void
    {
        $this->client()->gate($tenant);
        $this->fresh(function () use ($actor, $tenant) {
            $this->check(! request()->attributes->has('clubunio_impersonation')
                && (! request()->hasSession() || ! request()->session()->has(ImpersonationService::KEY)), 'forbidden');
            $actor = Account::whereKey($actor->id)->where('active', true)->where('api_only', false)->first();
            $this->check($actor !== null && Tenant::whereKey($tenant->id)->exists(), 'forbidden');
            $permissions = app(ModulePermissionService::class);
            foreach ([['contributions', 'update'], ['invoices', 'update'], ['invoices', 'send'], ['bexio', 'sync']] as [$module,$function]) {
                $this->check($permissions->allows($actor, $tenant, $module, $function), 'forbidden');
            }
        });
    }

    /** Exact decimal comparison without floating point rounding or implicit null-to-zero. */
    private function units(mixed $value): int
    {
        $this->check((is_string($value) || is_int($value)) && preg_match('/^(\d{1,9})(?:\.(\d{1,6}))?$/D', (string) $value, $m) === 1, 'remote');

        return (int) $m[1] * 1000000 + (int) str_pad($m[2] ?? '', 6, '0');
    }

    private function amount(InvoiceLine $line): int
    {
        $money = app(InvoiceWorkflowService::class);
        $gross = $money->cents((string) $line->gross_amount);
        $discount = $money->cents((string) ($line->discount ?? '0'));
        $net = $money->cents((string) $line->net_amount);
        $this->check($gross >= $discount && $net === $gross - $discount && $net > 0, 'financial');

        return $net;
    }

    private function local(Tenant $tenant, int $invoiceId, int $lineId, bool $lock = false): array
    {
        $invoice = Invoice::where('tenant_id', $tenant->id)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($invoiceId);
        $member = app(MemberAccessService::class)->activeMembers($tenant)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($invoice->member_id);
        $lines = $invoice->lines()->where('tenant_id', $tenant->id)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $this->check($invoice->active && ! $invoice->legacy_id && ! $member->archived_at
            && $invoice->season_id && $invoice->tax_mode === 'exempt' && (int) $invoice->rounding_cents === 0, 'financial');
        $this->check($lines->count() === 1 && (int) $lines->first()->id === $lineId, 'positions');
        $line = $lines->sole();
        $this->check($line->active && $line->contribution && ! $line->legacy_id && ! $line->tax_snapshot, 'positions');
        $this->check($invoice->workflowStatus?->active && in_array($invoice->workflowStatus?->code, ['draft', 'released', 'transmitted'], true)
            && (int) $invoice->workflowStatus->tenant_id === (int) $tenant->id && $invoice->status_id === null, 'financial');
        $this->check($line->status?->active && $line->status?->code === 'P'
            && (int) $line->status->tenant_id === (int) $tenant->id, 'financial');
        $this->check(! $this->db()->table('clubora.bexio_invoice_imports')->where('tenant_id', $tenant->id)->where('invoice_id', $invoiceId)->exists(), 'imported');
        foreach (['credit_notes', 'refunds', 'customer_credit_allocations', 'erpnext_invoice_transfers'] as $table) {
            $this->check(! $this->db()->table('clubora.'.$table)->where('tenant_id', $tenant->id)->where('invoice_id', $invoiceId)->exists(), 'financial');
        }
        $balances = $this->db()->table('clubora.bexio_balances')->where('tenant_id', $tenant->id)->where('object_type', 'invoice')->where('object_id', $invoiceId)->get();
        $this->check($balances->count() <= 1, 'financial');
        foreach ($balances as $balance) {
            $this->check((string) $balance->remote_id === (string) $invoice->bexio_invoice_id && (string) $balance->remote_status === '7'
                && (int) $balance->paid_cents === 0 && (int) $balance->credit_cents === 0
                && (int) ($balance->overpaid_cents ?? 0) === 0 && (int) $balance->total_cents === $this->amount($line)
                && (int) $balance->remaining_cents === $this->amount($line), 'financial');
        }
        $dispatches = $this->db()->table('clubora.bexio_sandbox_dispatches')->where('tenant_id', $tenant->id)->where('invoice_id', $invoiceId)->get();
        $this->check($dispatches->count() === 1, 'unmapped');
        $dispatch = $dispatches->sole();
        $this->check($dispatch->kind === 'invoice' && $dispatch->state === 'accepted' && $dispatch->source_trial_id !== null
            && (string) $dispatch->remote_id === (string) $invoice->bexio_invoice_id, 'unmapped');
        foreach (['bexio_invoice_actions', 'bexio_financial_actions'] as $table) {
            $this->check(! $this->db()->table('clubora.'.$table)->where('dispatch_id', $dispatch->id)->exists(), 'financial');
        }
        $this->check(! $this->db()->table('clubora.sync_work_items')->where('tenant_id', $tenant->id)
            ->whereIn('object_id', [$invoiceId, $dispatch->id])->whereIn('state', ['pending', 'running', 'attention'])->exists(), 'financial');
        $original = $this->decode($dispatch->payload);
        $mapping = $original;
        $last = $this->query()->where('tenant_id', $tenant->id)->where('invoice_id', $invoiceId)->where('state', 'accepted')->orderByDesc('id')->first();
        if ($last) {
            $this->check((int) $last->invoice_line_id === $lineId && (int) $last->dispatch_id === (int) $dispatch->id
                && $last->connection_hash === $dispatch->connection_hash && $last->binding_hash === $this->hash((array) $dispatch)
                && $last->remote_invoice_id === (string) $invoice->bexio_invoice_id, 'unmapped');
            $mapping['positions'] = [$this->decode($last->after_position)];
        }
        // Original immutable creation audit supplies the local line ID absent from the provider payload.
        $audit = $this->db()->table('clubora.object_changes')->where('tenant_id', $tenant->id)->where('object_type', 'invoices')
            ->where('object_id', $invoiceId)->orderBy('id')->get()->filter(function ($row) use ($lineId) {
                $value = $row->after_value ? $this->decode($row->after_value) : [];

                return ($value['action'] ?? null) === 'contribution_draft' && (int) ($value['line_id'] ?? 0) === $lineId;
            });
        $this->check($audit->count() === 1, 'unmapped');
        $this->check(count($original['positions'] ?? []) === 1 && count($mapping['positions'] ?? []) === 1
            && (int) ($mapping['mwst_type'] ?? -1) === 2 && ($mapping['mwst_is_net'] ?? null) === true
            && in_array($mapping['api_reference'] ?? null, ['clubora-sandbox:'.$dispatch->reference, 'clubunio-sandbox:'.$dispatch->reference], true), 'unmapped');
        $pos = $mapping['positions'][0];
        $this->check(in_array($pos['type'] ?? null, ['KbPositionCustom', 'KbPositionArticle'], true)
            && $this->units($pos['amount'] ?? null) === 1000000
            && $this->units($pos['unit_price'] ?? null) === $this->amount($line) * 10000
            && ($pos['type'] === 'KbPositionArticle' ? (string) ($pos['article_id'] ?? '') === (string) $line->bexio_product_id : $line->bexio_product_id === null), 'unmapped');
        $money = app(InvoiceWorkflowService::class);
        $currentPosition = $this->position($line, $mapping, ['gross_cents' => $money->cents((string) $line->gross_amount),
            'discount_cents' => $money->cents((string) ($line->discount ?? '0')), 'net_cents' => $this->amount($line), 'bexio_product_id' => $line->bexio_product_id]);
        $this->check(($pos['text'] ?? null) === $currentPosition['text']
            && (! $invoice->cash_rounding || $this->amount($line) % 5 === 0), 'unmapped');
        $facts = [$invoice->getAttributes(), $line->getAttributes(), $member->getAttributes(), (array) $dispatch, $mapping,
            $invoice->workflowStatus->getAttributes(), $line->status->getAttributes(), $audit->values()->all(),
            $balances->map(fn ($balance) => array_diff_key((array) $balance, array_flip(['observed_at'])))->all(),
            $this->db()->table('clubora.contribution_primary_teams')->where('tenant_id', $tenant->id)->where('member_id', $invoice->member_id)->where('season_id', $invoice->season_id)->orderBy('id')->get()->all(),
            $this->db()->table('clubora.team_players')->where('tenant_id', $tenant->id)->where('member_id', $invoice->member_id)->orderBy('id')->get()->all()];

        return compact('invoice', 'line', 'dispatch', 'mapping') + ['hash' => $this->hash($facts), 'binding_hash' => $this->hash((array) $dispatch)];
    }

    private function remote(array $data, array $mapping, string $invoiceId, int $cents, ?string $positionId = null): array
    {
        $this->check((string) ($data['id'] ?? '') === $invoiceId && (string) ($data['kb_item_status_id'] ?? '') === '7'
            && (string) ($data['contact_id'] ?? '') === (string) ($mapping['contact_id'] ?? '')
            && (string) ($data['currency_id'] ?? '') === (string) ($mapping['currency_id'] ?? '')
            && ($data['api_reference'] ?? null) === $mapping['api_reference'] && (int) ($data['mwst_type'] ?? -1) === 2
            && ($data['mwst_is_net'] ?? null) === true && $this->units($data['total'] ?? null) === $cents * 10000, 'remote');
        foreach (['total_received_payments', 'total_credit_vouchers', 'total_taxes'] as $field) {
            $this->check($this->units($data[$field] ?? null) === 0, 'financial');
        }
        foreach (['total_gross', 'total_net', 'total_remaining_payments'] as $field) {
            if (array_key_exists($field, $data)) {
                $this->check($this->units($data[$field]) === $cents * 10000, 'remote');
            }
        }
        foreach (['total_discount', 'total_rounding_difference'] as $field) {
            if (array_key_exists($field, $data)) {
                $this->check($this->units($data[$field]) === 0, 'financial');
            }
        }
        $this->check(is_array($data['positions'] ?? null) && array_is_list($data['positions']) && count($data['positions']) === 1, 'positions');
        $p = $data['positions'][0];
        $expected = $mapping['positions'][0];
        $this->check(preg_match('/^[1-9][0-9]{0,14}$/D', (string) ($p['id'] ?? '')) === 1
            && ($positionId === null || (string) $p['id'] === $positionId) && ($p['type'] ?? '') === $expected['type'], 'unmapped');
        foreach (['text', 'unit_id', 'tax_id', 'article_id', 'account_id'] as $field) {
            if (array_key_exists($field, $expected)) {
                $this->check((string) ($p[$field] ?? '') === (string) $expected[$field], 'remote');
            }
        }
        foreach (['unit_id', 'account_id', 'tax_id'] as $field) {
            $this->check(is_int($p[$field] ?? null) && $p[$field] > 0 && $p[$field] <= 2147483647, 'unmapped');
        }
        $this->check($this->units($p['amount'] ?? null) === 1000000 && $this->units($p['unit_price'] ?? null) === $cents * 10000
            && $this->units($p['position_total'] ?? null) === $cents * 10000 && $this->units($p['discount_in_percent'] ?? null) === 0
            && $this->units($p['tax_value'] ?? null) === 0 && ($p['parent_id'] ?? null) === null
            && ($p['is_optional'] ?? false) === false, 'financial');

        return $p;
    }

    /** Provider GET only; never call this from a surrounding local transaction. */
    public function inspect(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line): array
    {
        $base = ['editable' => false, 'source' => 'bexio', 'fingerprint' => null, 'proof' => null,
            'pending_operation_id' => null, 'pending_operation_state' => null];
        try {
            $this->outside();
            $this->authorize($actor, $tenant);
            $this->check((int) $invoice->tenant_id === (int) $tenant->id && (int) $line->tenant_id === (int) $tenant->id
                && (int) $line->invoice_id === (int) $invoice->id, 'unmapped');
            $pending = $this->query()->where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->where('state', '<>', 'accepted')->first();
            if ($pending) {
                return array_replace($base, ['reason' => 'contribution_bexio_adjustments.pending',
                    'pending_operation_id' => (int) $pending->actor_id === (int) $actor->id ? (int) $pending->id : null,
                    'pending_operation_state' => $pending->state]);
            }
            $local = $this->local($tenant, $invoice->id, $line->id);
            $connection = $this->client()->connectionHash($tenant);
            $this->check(hash_equals($local['dispatch']->connection_hash, $connection), 'changed');
            $remote = $this->client()->read($tenant, (string) $local['invoice']->bexio_invoice_id, $connection);
            $p = $this->remote($remote, $local['mapping'], (string) $local['invoice']->bexio_invoice_id, $this->amount($local['line']));
            $this->check($this->local($tenant, $invoice->id, $line->id)['hash'] === $local['hash'], 'changed');
            $proof = ['actor_id' => (int) $actor->id, 'tenant_id' => (int) $tenant->id, 'invoice_id' => (int) $invoice->id,
                'line_id' => (int) $line->id, 'local_hash' => $local['hash'], 'connection_hash' => $connection,
                'remote' => $remote, 'remote_position_id' => (string) $p['id']];
            $fingerprint = hash_hmac('sha256', $this->json($proof), (string) config('app.key'));
            $proof['expires_at'] = time() + min(300, max(1, (int) config('clubunio-contribution-adjustments.inspection_seconds', 300)));

            return array_replace($base, ['editable' => true, 'reason' => 'contribution_bexio_adjustments.ready',
                'fingerprint' => $fingerprint, 'proof' => Crypt::encryptString($this->json($proof))]);
        } catch (ValidationException $e) {
            $text = collect($e->errors())->flatten()->first();
            $key = collect(trans('contribution_bexio_adjustments'))->search($text, true);

            return $base + ['reason' => 'contribution_bexio_adjustments.'.($key === false ? 'unavailable' : $key)];
        } catch (\Throwable) {
            return $base + ['reason' => 'contribution_bexio_adjustments.unavailable'];
        }
    }

    private function calculation(Account $actor, Tenant $tenant, array $local, array $supplied, ?int $primary): array
    {
        $preview = $this->fresh(fn () => app(ContributionInvoiceService::class)->preview($actor, $tenant,
            $local['invoice']->member_id, $local['invoice']->season_id, $primary));
        foreach (['fingerprint', 'member_id', 'season_id', 'gross_cents', 'discount_cents', 'net_cents', 'bexio_product_id'] as $key) {
            $this->check(array_key_exists($key, $supplied) && $preview[$key] === $supplied[$key], 'changed');
        }
        $this->check((int) $preview['existing_invoice_id'] === (int) $local['invoice']->id
            && is_int($preview['net_cents']) && $preview['net_cents'] > 0 && $preview['net_cents'] <= 99999999999
            && is_int($preview['gross_cents']) && is_int($preview['discount_cents']) && $preview['discount_cents'] >= 0
            && $preview['net_cents'] === $preview['gross_cents'] - $preview['discount_cents'], 'changed');
        $this->check(! $local['invoice']->cash_rounding || $preview['net_cents'] % 5 === 0, 'financial');
        $this->check(! $local['line']->bexio_catalog_article_id
            || (string) $local['line']->bexio_product_id === (string) $preview['bexio_product_id'], 'unmapped');

        return $preview;
    }

    private function position(InvoiceLine $line, array $mapping, array $calc): array
    {
        $p = $mapping['positions'][0];
        $this->check($p['type'] === 'KbPositionArticle' || $calc['bexio_product_id'] === null, 'unmapped');
        if ($p['type'] === 'KbPositionArticle') {
            $this->check(preg_match('/^[1-9][0-9]{0,9}$/D', (string) $calc['bexio_product_id']) === 1, 'unmapped');
            $p['article_id'] = (int) $calc['bexio_product_id'];
        }
        $money = app(InvoiceWorkflowService::class);
        $p['unit_price'] = $money->decimal($calc['net_cents']);
        $p['text'] = htmlspecialchars($line->description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($calc['discount_cents'] > 0) {
            $oldText = $mapping['positions'][0]['text'] ?? '';
            $locale = str_contains($oldText, '<br>Brutto CHF ') ? 'de'
                : (str_contains($oldText, '<br>Gross CHF ') ? 'en' : app()->getLocale());
            $p['text'] .= trans('contribution_bexio_adjustments.discount_details', ['gross' => $money->decimal($calc['gross_cents']),
                'discount' => $money->decimal($calc['discount_cents']), 'net' => $money->decimal($calc['net_cents'])], $locale);
        }

        return $p;
    }

    public function prepare(Account $actor, Tenant $tenant, Invoice $invoice, InvoiceLine $line, array $calculation,
        ?int $primaryTeamId, string $decisionFingerprint, array $inspection): object
    {
        $this->outside();
        $this->authorize($actor, $tenant);
        $this->check(($calculation['confirmed'] ?? null) === true, 'confirmation');
        $this->check(preg_match('/^[a-f0-9]{64}$/D', $decisionFingerprint) === 1 && ($inspection['editable'] ?? false) === true, 'changed');
        try {
            $proof = $this->decode(Crypt::decryptString($inspection['proof'] ?? ''));
        } catch (\Throwable) {
            $this->fail('changed');
        }
        $this->check(($proof['expires_at'] ?? 0) >= time() && ($proof['actor_id'] ?? null) === (int) $actor->id
            && ($proof['tenant_id'] ?? null) === (int) $tenant->id && ($proof['invoice_id'] ?? null) === (int) $invoice->id
            && ($proof['line_id'] ?? null) === (int) $line->id && (int) $invoice->tenant_id === (int) $tenant->id
            && (int) $line->tenant_id === (int) $tenant->id && (int) $line->invoice_id === (int) $invoice->id, 'changed');

        return $this->db()->transaction(function () use ($actor, $tenant, $invoice, $line, $calculation, $primaryTeamId, $decisionFingerprint, $proof) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $tenant);
            $local = $this->local($tenant, $invoice->id, $line->id, true);
            $this->check($local['hash'] === $proof['local_hash'] && $this->client()->connectionHash($tenant) === $proof['connection_hash'], 'changed');
            $calc = $this->calculation($actor, $tenant, $local, $calculation, $primaryTeamId);
            $key = $this->hash([$actor->id, $tenant->id, $invoice->id, $line->id, $local['hash'], $calc, $primaryTeamId, $decisionFingerprint, $proof['remote']]);
            $existing = $this->query()->where('tenant_id', $tenant->id)->where('idempotency_hash', $key)->first();
            if ($existing) {
                return $existing;
            }
            $this->check(! $this->query()->where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->where('state', '<>', 'accepted')->exists(), 'pending');
            $this->remote($proof['remote'], $local['mapping'], (string) $local['invoice']->bexio_invoice_id, $this->amount($local['line']), $proof['remote_position_id']);
            $id = $this->query()->insertGetId(['tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'invoice_id' => $invoice->id,
                'invoice_line_id' => $line->id, 'dispatch_id' => $local['dispatch']->id, 'primary_team_id' => $primaryTeamId,
                'remote_invoice_id' => (string) $local['invoice']->bexio_invoice_id, 'remote_position_id' => $proof['remote_position_id'],
                'connection_hash' => $proof['connection_hash'], 'binding_hash' => $local['binding_hash'], 'local_hash' => $local['hash'],
                'decision_fingerprint' => $decisionFingerprint, 'idempotency_hash' => $key, 'state' => 'pending',
                'calculation' => $this->json($calc), 'mapping_payload' => $this->json($local['mapping']),
                'after_position' => $this->json($this->position($local['line'], $local['mapping'], $calc)), 'remote_before' => $this->json($proof['remote'])]);
            $row = $this->query()->where('id', $id)->first();
            $this->event($actor, $row, 'pending');

            return $row;
        });
    }

    private function event(Account $actor, object $row, string $state, ?string $reason = null): void
    {
        $this->db()->table('clubora.contribution_bexio_adjustment_events')->insert(['tenant_id' => $row->tenant_id,
            'adjustment_id' => $row->id, 'actor_id' => $actor->id, 'state' => $state, 'reason' => $reason]);
    }

    private function checked(Account $actor, Tenant $tenant, int $id): object
    {
        $this->authorize($actor, $tenant);
        $row = $this->query()->where('tenant_id', $tenant->id)->where('id', $id)->first();
        $this->check($row !== null && (int) $row->actor_id === (int) $actor->id, 'forbidden');

        return $row;
    }

    private function transition(Account $actor, Tenant $tenant, int $id, string $state, string $reason, ?array $remote = null): void
    {
        $this->db()->transaction(function () use ($actor, $tenant, $id, $state, $reason, $remote) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $row = $this->query()->where('tenant_id', $tenant->id)->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($row->state === 'accepted' || ($row->state === 'remote_confirmed' && $remote === null)) {
                return;
            }
            $values = ['state' => $state, 'reason' => $reason, 'revision' => $row->revision + 1, 'updated_at' => now()];
            if ($remote !== null) {
                $values += ['remote_after' => $this->json($remote), 'confirmed_at' => now()];
            }
            $this->query()->where('id', $id)->update($values);
            $this->event($actor, $row, $state, $reason);
        });
    }

    private function afterProof(object $row, array $remote): void
    {
        $mapping = $this->decode($row->mapping_payload);
        $mapping['positions'] = [$this->decode($row->after_position)];
        $calc = $this->decode($row->calculation);
        $this->remote($remote, $mapping, $row->remote_invoice_id, $calc['net_cents'], $row->remote_position_id);
        $before = $this->decode($row->remote_before);
        $keys = static function (array $value): array {
            $keys = array_keys($value);
            sort($keys);

            return $keys;
        };
        $this->check($keys($remote) === $keys($before) && $keys($remote['positions'][0]) === $keys($before['positions'][0]), 'remote');
        $skeleton = function (array $data): array {
            unset($data['updated_at']);
            foreach (['total', 'total_gross', 'total_net', 'total_remaining_payments'] as $key) {
                unset($data[$key]);
            }
            foreach (['unit_price', 'text', 'position_total', 'updated_at'] as $key) {
                unset($data['positions'][0][$key]);
            }
            if ($data['positions'][0]['type'] === 'KbPositionArticle') {
                unset($data['positions'][0]['article_id']);
            }

            return $data;
        };
        // Everything not explicitly changed/computed must still equal the complete before GET.
        $this->check($this->hash($skeleton($remote)) === $this->hash($skeleton($this->decode($row->remote_before))), 'remote');
    }

    public function execute(Account $actor, Tenant $tenant, int $operationId): Invoice
    {
        $this->outside();
        $row = $this->checked($actor, $tenant, $operationId);
        if ($row->state === 'accepted') {
            return Invoice::where('tenant_id', $tenant->id)->findOrFail($row->invoice_id);
        }
        if ($row->state !== 'pending') {
            return $this->reconcile($actor, $tenant, $operationId);
        }
        try {
            $before = $this->client()->read($tenant, $row->remote_invoice_id, $row->connection_hash);
            $this->check($this->hash($before) === $this->hash($this->decode($row->remote_before)), 'remote');
            $claimed = $this->db()->transaction(function () use ($actor, $tenant, $row) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $this->authorize($actor, $tenant);
                $fresh = $this->query()->where('tenant_id', $tenant->id)->where('id', $row->id)->lockForUpdate()->firstOrFail();
                if ($fresh->state !== 'pending') {
                    return false;
                }
                $local = $this->local($tenant, $row->invoice_id, $row->invoice_line_id, true);
                $this->check($local['hash'] === $row->local_hash && $local['binding_hash'] === $row->binding_hash
                    && $this->client()->connectionHash($tenant) === $row->connection_hash, 'changed');
                $this->calculation($actor, $tenant, $local, $this->decode($row->calculation), $row->primary_team_id === null ? null : (int) $row->primary_team_id);
                $this->query()->where('id', $row->id)->update(['state' => 'running', 'started_at' => now(), 'updated_at' => now(), 'revision' => $fresh->revision + 1]);
                $this->event($actor, $fresh, 'running');

                return true;
            });
            if (! $claimed) {
                return $this->reconcile($actor, $tenant, $operationId);
            }
        } catch (\Throwable $e) {
            $this->transition($actor, $tenant, $operationId, 'conflict', 'before_changed');
            throw $e;
        }
        try {
            $this->authorize($actor, $tenant);
            $p = $this->decode($row->after_position);
            // Full documented mutable body. All non-target values come verbatim from the
            // signed before GET, which was compared in full immediately before claiming.
            $beforePosition = $this->decode($row->remote_before)['positions'][0];
            $body = array_intersect_key($beforePosition, array_flip(['amount', 'amount_reserved', 'amount_open', 'amount_completed',
                'unit_id', 'account_id', 'tax_id', 'discount_in_percent']));
            $body = array_replace($body, array_intersect_key($p, array_flip(['unit_price', 'text', 'article_id'])));
            $this->client()->update($tenant, $row->remote_invoice_id, $row->remote_position_id, $p['type'], $body, $row->connection_hash);
        } catch (\Throwable) {
            $this->transition($actor, $tenant, $operationId, 'uncertain', 'write_unproven');
            $this->fail('uncertain');
        }

        return $this->reconcile($actor, $tenant, $operationId);
    }

    /** Read-only provider recovery, including running after a process crash. Never replays POST. */
    public function reconcile(Account $actor, Tenant $tenant, int $operationId): Invoice
    {
        $this->outside();
        $row = $this->checked($actor, $tenant, $operationId);
        if ($row->state === 'accepted') {
            return Invoice::where('tenant_id', $tenant->id)->findOrFail($row->invoice_id);
        }
        $this->check($row->state !== 'pending', 'pending');
        try {
            $remote = $this->client()->read($tenant, $row->remote_invoice_id, $row->connection_hash);
            $this->afterProof($row, $remote);
        } catch (\Throwable) {
            $this->transition($actor, $tenant, $operationId, 'uncertain', 'read_unproven');
            $this->fail('uncertain');
        }
        $this->transition($actor, $tenant, $operationId, 'remote_confirmed', 'after_verified', $remote);
        try {
            return $this->db()->transaction(function () use ($actor, $tenant, $row) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $this->authorize($actor, $tenant);
                $intent = $this->query()->where('tenant_id', $tenant->id)->where('id', $row->id)->lockForUpdate()->firstOrFail();
                if ($intent->state === 'accepted') {
                    return Invoice::where('tenant_id', $tenant->id)->findOrFail($intent->invoice_id);
                }
                $this->check($intent->state === 'remote_confirmed', 'changed');
                $local = $this->local($tenant, $row->invoice_id, $row->invoice_line_id, true);
                $this->check($local['hash'] === $row->local_hash && $local['binding_hash'] === $row->binding_hash
                    && $this->client()->connectionHash($tenant) === $row->connection_hash, 'changed');
                $calc = $this->calculation($actor, $tenant, $local, $this->decode($row->calculation), $row->primary_team_id === null ? null : (int) $row->primary_team_id);
                $line = $local['line'];
                $before = $line->getAttributes();
                $money = app(InvoiceWorkflowService::class);
                $line->forceFill(['gross_amount' => $money->decimal($calc['gross_cents']), 'discount' => $money->decimal($calc['discount_cents']),
                    'net_amount' => $money->decimal($calc['net_cents']), 'bexio_product_id' => $calc['bexio_product_id']])->save();
                $invoice = $local['invoice'];
                $invoice->revision++;
                $invoice->save();
                if ($row->primary_team_id !== null) {
                    $primary = ContributionPrimaryTeam::where('tenant_id', $tenant->id)->where('member_id', $invoice->member_id)->where('season_id', $invoice->season_id)->lockForUpdate()->first();
                    if (! $primary || ! $primary->active || (int) $primary->team_season_id !== (int) $row->primary_team_id) {
                        app(ContributionPolicyService::class)->save($actor, $tenant, ContributionPrimaryTeam::class, $primary?->id,
                            ['member_id' => $invoice->member_id, 'season_id' => $invoice->season_id, 'team_season_id' => (int) $row->primary_team_id,
                                'active' => true, 'revision' => $primary?->revision]);
                    }
                }
                $this->authorize($actor, $tenant);
                $this->query()->where('id', $row->id)->update(['state' => 'accepted', 'reason' => null, 'finished_at' => now(), 'updated_at' => now(), 'revision' => $intent->revision + 1]);
                $this->event($actor, $intent, 'accepted');
                $this->db()->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                    'object_type' => 'invoice_lines', 'object_id' => $line->id, 'before_value' => $this->json($before),
                    'after_value' => $this->json(['action' => 'contribution_bexio_adjustment', 'operation_id' => $row->id,
                        'decision_fingerprint' => $row->decision_fingerprint, 'calculation_fingerprint' => $calc['fingerprint'], 'values' => $line->getAttributes()])]);

                return $invoice->refresh();
            });
        } catch (\Throwable $e) {
            // Remote proof survives local rollback/revoked rights. No false claim of remote undo.
            $this->db()->transaction(function () use ($actor, $tenant, $row) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $this->query()->where('tenant_id', $tenant->id)->where('id', $row->id)->where('state', 'remote_confirmed')->update(['reason' => 'local_finalize_blocked', 'updated_at' => now()]);
                $this->event($actor, $row, 'remote_confirmed', 'local_finalize_blocked');
            });
            throw $e;
        }
    }
}
