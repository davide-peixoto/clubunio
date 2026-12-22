<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BexioInvoiceImportService
{
    public function __construct(private BexioInvoiceImportClient $client) {}

    private function table(string $suffix = '')
    {
        return DB::connection('clubunio')->table('clubora.bexio_invoice_import'.$suffix);
    }

    public function metadata(Tenant $tenant, int $invoiceId): ?object
    {
        if (! DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.bexio_invoice_imports')) {
            return null;
        }

        return $this->table('s')->where('tenant_id', $tenant->id)->where('invoice_id', $invoiceId)
            ->orderByDesc('provider_owned')->orderByDesc('id')->first();
    }

    public function listMetadata(Tenant $tenant, array $nativeInvoiceIds): Collection
    {
        abort_unless(count($nativeInvoiceIds) <= 100, 422);
        $ids = [];
        foreach ($nativeInvoiceIds as $id) {
            abort_unless((is_int($id) && $id > 0)
                || (is_string($id) && preg_match('/^[1-9][0-9]{0,18}$/D', $id)), 422);
            $ids[(string) $id] = $id;
        }
        $db = DB::connection('clubunio');
        if ($ids === [] || ! $db->getSchemaBuilder()->hasTable('clubora.bexio_invoice_imports')) {
            return collect();
        }
        $hash = app(BexioConnectionService::class)->invoiceBinding($tenant);
        if ($hash === null) {
            return collect();
        }

        return $db->table('clubora.bexio_invoice_imports as imported')
            ->join('clubora.invoices as native', function ($join) {
                $join->on('native.tenant_id', '=', 'imported.tenant_id')->on('native.id', '=', 'imported.invoice_id')
                    ->on('native.member_id', '=', 'imported.member_id')->on('native.bexio_invoice_id', '=', 'imported.remote_id');
            })->where('imported.tenant_id', $tenant->id)->whereIn('imported.invoice_id', array_values($ids))
            ->where('imported.connection_hash', $hash)->where('imported.provider_owned', true)->where('imported.state', 'mirrored')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('clubora.bexio_invoice_imports as duplicate')
                    ->whereColumn('duplicate.tenant_id', 'imported.tenant_id')->whereColumn('duplicate.invoice_id', 'imported.invoice_id')
                    ->whereColumn('duplicate.connection_hash', 'imported.connection_hash')->whereColumn('duplicate.id', '<>', 'imported.id')
                    ->where('duplicate.provider_owned', true)->where('duplicate.state', 'mirrored');
            })->select(['imported.invoice_id', 'imported.member_id', 'imported.document_nr', 'imported.issued_on', 'imported.due_on',
                'imported.remote_status', 'imported.currency', 'imported.total_cents', 'imported.paid_cents', 'imported.credit_cents',
                'imported.remaining_cents', 'imported.overpaid_cents', 'imported.observed_at', 'imported.provider_owned', 'imported.state'])
            ->limit(count($ids))->get()->keyBy('invoice_id');
    }

    public function providerOwned(Tenant $tenant, int $invoiceId): bool
    {
        return (bool) ($this->metadata($tenant, $invoiceId)?->provider_owned ?? false);
    }

    public function assertWritable(Tenant $tenant, int $invoiceId): void
    {
        abort_if($this->providerOwned($tenant, $invoiceId), 403);
    }

    public function pdf(Account $actor, Tenant $tenant, int $invoiceId): string
    {
        $invoice = app(InvoiceAccessService::class)->visible($actor, $tenant)->findOrFail($invoiceId);
        if (app(ModulePermissionService::class)->isProfile($actor, $tenant)) {
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'download');
        }
        $row = $this->metadata($tenant, $invoiceId);
        abort_unless($row && $row->provider_owned && $row->state === 'mirrored'
            && (int) $row->member_id === (int) $invoice->member_id
            && $row->remote_id === (string) $invoice->bexio_invoice_id, 409);

        return $this->client->pdf($tenant, $row->connection_hash, $row->remote_id);
    }

    private function authorize(Account $actor, Tenant $tenant, string $hash): void
    {
        abort_unless(BexioConnectionService::canManage($actor, $tenant), 403);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'sync');
        $this->client->assertConnection($tenant, $hash);
    }

    public function run(Account $actor, Tenant $tenant, string $connectionHash, int $pageSize = 10, int $maxPages = 2, int $maxSeconds = 45): array
    {
        abort_unless($pageSize >= 1 && $pageSize <= 100 && $maxPages >= 1 && $maxPages <= 5 && $maxSeconds >= 1 && $maxSeconds <= 120, 422);
        // An enclosing transaction would also hold its locks during remote reads.
        abort_unless(DB::connection('clubunio')->transactionLevel() === 0, 409);
        $deadline = microtime(true) + $maxSeconds;
        $this->authorize($actor, $tenant, $connectionHash);
        $run = $this->table('_runs')->insertGetId(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'connection_hash' => $connectionHash, 'state' => 'running', 'created_at' => now(), 'updated_at' => now()]);
        $summary = ['run_id' => $run, 'state' => 'pending', 'cursor' => 0, 'imported' => 0, 'updated' => 0,
            'preserved' => 0, 'attention' => 0, 'attention_total' => 0, 'pages' => 0, 'complete' => false, 'error_code' => null];
        try {
            for ($page = 0; $page < $maxPages; $page++) {
                $this->authorize($actor, $tenant, $connectionHash);
                $snapshot = $this->table('_cursors')->where('tenant_id', $tenant->id)->where('connection_hash', $connectionHash)->first();
                $offset = (int) ($snapshot?->offset ?? 0);
                $rows = $this->client->invoices($tenant, $connectionHash, $offset, $pageSize, $deadline);
                $contacts = $currencies = $batch = [];
                $bytes = 0;
                foreach ($rows as $row) {
                    $id = BexioInvoiceImportClient::id($row['id']);
                    $detail = $this->client->invoice($tenant, $connectionHash, $id, $deadline);
                    $contactId = BexioInvoiceImportClient::id($detail['contact_id'] ?? null);
                    $currencyId = BexioInvoiceImportClient::id($detail['currency_id'] ?? null);
                    if (! array_key_exists($contactId, $contacts)) {
                        try {
                            $contacts[$contactId] = $this->client->contact($tenant, $connectionHash, $contactId, $deadline);
                        } catch (\RuntimeException $error) {
                            if ($error->getCode() !== 404) {
                                throw $error;
                            }
                            $contacts[$contactId] = null;
                        }
                    }
                    if ($contacts[$contactId] === null) {
                        $bytes += strlen(json_encode($detail, JSON_THROW_ON_ERROR));
                        if ($bytes > 16_000_000) {
                            throw new \RuntimeException('Import batch too large');
                        }
                        $batch[] = [$detail, null, null];

                        continue;
                    }
                    $currencies[$currencyId] ??= $this->client->currency($tenant, $connectionHash, $currencyId, $deadline);
                    $item = [$detail, $contacts[$contactId], $currencies[$currencyId]];
                    $bytes += strlen(json_encode($item, JSON_THROW_ON_ERROR));
                    if ($bytes > 16_000_000) {
                        throw new \RuntimeException('Import batch too large');
                    }
                    $batch[] = $item;
                }
                $this->authorize($actor, $tenant, $connectionHash);
                $result = DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $connectionHash, $pageSize, $run, $snapshot, $offset, $batch, $rows, $deadline) {
                    $milliseconds = (int) floor(($deadline - microtime(true)) * 1000);
                    if ($milliseconds <= 0) {
                        throw new \RuntimeException('Import deadline exceeded');
                    }
                    $db = DB::connection('clubunio');
                    if ($db->getDriverName() === 'pgsql') {
                        $db->selectOne("SELECT set_config('lock_timeout', ?, true), set_config('statement_timeout', ?, true)",
                            [$milliseconds.'ms', $milliseconds.'ms']);
                    }
                    Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                    $this->authorize($actor, $tenant, $connectionHash);
                    if (microtime(true) >= $deadline) {
                        throw new \RuntimeException('Import deadline exceeded');
                    }
                    $cursorQuery = $this->table('_cursors')->where('tenant_id', $tenant->id)->where('connection_hash', $connectionHash);
                    $cursor = $cursorQuery->first();
                    abort_unless($cursor?->id === $snapshot?->id && (int) ($cursor?->offset ?? 0) === $offset
                        && (int) ($cursor?->version ?? 0) === (int) ($snapshot?->version ?? 0), 409);
                    $counts = ['imported' => 0, 'updated' => 0, 'preserved' => 0, 'attention' => 0];
                    $members = $this->memberIndex($tenant, $connectionHash);
                    foreach ($batch as [$detail, $contact, $currency]) {
                        if (microtime(true) >= $deadline) {
                            throw new \RuntimeException('Import deadline exceeded');
                        }
                        $outcome = $contact === null
                            ? $this->missingContact($tenant, $connectionHash, $run, $detail)
                            : $this->mirror($tenant, $connectionHash, $run, $detail, $contact, $currency, $members);
                        $counts[$outcome]++;
                    }
                    $this->authorize($actor, $tenant, $connectionHash);
                    if (microtime(true) >= $deadline) {
                        throw new \RuntimeException('Import deadline exceeded');
                    }
                    $complete = count($rows) < $pageSize;
                    $next = $complete ? 0 : $offset + count($rows);
                    $this->table('_cursors')->updateOrInsert(['tenant_id' => $tenant->id, 'connection_hash' => $connectionHash],
                        ['offset' => $next, 'version' => (int) ($cursor?->version ?? 0) + 1,
                            'updated_at' => now(), 'created_at' => $cursor?->created_at ?? now()]);

                    return $counts + ['cursor' => $next, 'complete' => $complete];
                });
                foreach (['imported', 'updated', 'preserved', 'attention'] as $key) {
                    $summary[$key] += $result[$key];
                }
                $summary['pages']++;
                $summary['cursor'] = $result['cursor'];
                $summary['complete'] = $result['complete'];
                if ($result['complete']) {
                    break;
                }
            }
            $summary['state'] = $summary['complete'] ? 'completed' : 'pending';
        } catch (\Throwable $error) {
            // Preserve committed pages, retry the failed page, never persist provider bodies or credentials.
            $summary['state'] = 'attention';
            $summary['error_code'] = 'read_or_page_failed';
            $summary['cursor'] = (int) ($this->table('_cursors')->where('tenant_id', $tenant->id)
                ->where('connection_hash', $connectionHash)->value('offset') ?? 0);
        }
        $summary['attention_total'] = $this->table('s')->where('tenant_id', $tenant->id)->where('connection_hash', $connectionHash)
            ->where('state', 'attention')->count();
        if ($summary['attention_total'] > 0) {
            $summary['state'] = 'attention';
        }
        $this->table('_runs')->where('id', $run)->where('tenant_id', $tenant->id)->update(['state' => $summary['state'],
            'cursor' => $summary['cursor'], 'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
            'error_code' => $summary['error_code'], 'updated_at' => now()]);

        return $summary;
    }

    private function missingContact(Tenant $tenant, string $hash, int $run, array $detail): string
    {
        if ($approved = app(BexioContactBindings::class)->historical($tenant, $hash, $detail)) {
            return $this->mirror($tenant, $hash, $run, $detail, null, $approved['currency'], [], $approved['member']);
        }
        $identity = ['tenant_id' => $tenant->id, 'connection_hash' => $hash, 'remote_id' => (string) $detail['id']];
        $old = $this->table('s')->where($identity)->first();
        $links = Invoice::where('tenant_id', $tenant->id)->where('bexio_invoice_id', (string) $detail['id'])->pluck('id');
        $this->table('s')->updateOrInsert($identity, [
            'run_id' => $run, 'state' => 'attention', 'attention_code' => 'source_contact_unavailable',
            'contact_id' => (string) $detail['contact_id'],
            'document_nr' => mb_substr((string) ($detail['document_nr'] ?? ''), 0, 255),
            'invoice_id' => $old?->invoice_id ?? ($links->count() === 1 ? $links->first() : null),
            'member_id' => $old?->member_id, 'provider_owned' => (bool) ($old?->provider_owned ?? false),
            'observed_at' => now(), 'updated_at' => now(), 'created_at' => $old?->created_at ?? now(),
        ]);

        return 'attention';
    }

    private function number(mixed $value): ?string
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^[0-9]{1,20}$/D', (string) $value)) {
            return null;
        }
        $number = ltrim((string) $value, '0');

        return $number === '' ? null : $number;
    }

    public function memberIndex(Tenant $tenant, string $connectionHash): array
    {
        $index = ['contacts' => [], 'numbers' => []];
        // Preload once per page, after acquiring the commit lock; retain archived duplicates.
        foreach (Member::where('tenant_id', $tenant->id)->get(['id', 'legacy_id', 'member_number', 'bexio_contact_id', 'archived_at']) as $member) {
            if ($contact = $this->number($member->bexio_contact_id)) {
                $index['contacts'][$contact][$member->id] = $member;
            }
            foreach ([$member->legacy_id, $member->member_number] as $value) {
                if ($number = $this->number($value)) {
                    $index['numbers'][$number][$member->id] = $member;
                }
            }
        }

        $index = app(MemberMergeAliases::class)->index($tenant, $connectionHash, $index);

        return app(BexioContactBindings::class)->index($tenant, $connectionHash, $index);
    }

    public function member(array $index, array $contact): array
    {
        $number = $this->number($contact['nr'] ?? null);
        if ($number === null) {
            return [null, 'contact_number_invalid'];
        }
        if ($confirmed = app(BexioContactBindings::class)->resolve($index, $contact)) {
            return $confirmed;
        }
        $contactId = (string) $contact['id'];
        $candidates = ($index['contacts'][$contactId] ?? []) + ($index['numbers'][$number] ?? []);
        if (count($candidates) !== 1) {
            return [null, $candidates === [] ? 'member_unmatched' : 'member_ambiguous'];
        }
        $member = reset($candidates);
        $merged = $index['merge_pairs'][$contactId][$number][$member->id] ?? false;
        if (! $merged && (($this->number($member->legacy_id) !== $number && $this->number($member->member_number) !== $number)
            || ($member->bexio_contact_id && $this->number($member->bexio_contact_id) !== $contactId))) {
            return [null, 'contact_identity_conflict'];
        }

        return [$member, null];
    }

    private function mirror(Tenant $tenant, string $hash, int $run, array $data, ?array $contact, array $currency, array $members, ?Member $historicalMember = null): string
    {
        $identity = ['tenant_id' => $tenant->id, 'connection_hash' => $hash, 'remote_id' => (string) $data['id']];
        $old = $this->table('s')->where($identity)->first();
        $metadata = ['run_id' => $run, 'contact_id' => (string) ($contact['id'] ?? $data['contact_id']),
            'contact_number' => $contact === null ? null : mb_substr((string) ($contact['nr'] ?? ''), 0, 255),
            'document_nr' => mb_substr((string) ($data['document_nr'] ?? ''), 0, 255),
            'remote_status' => (string) ($data['kb_item_status_id'] ?? ''),
            'observed_at' => now(), 'updated_at' => now(), 'created_at' => $old?->created_at ?? now()];
        [$member, $attention] = $contact === null ? [$historicalMember, $historicalMember ? null : 'source_contact_unavailable'] : $this->member($members, $contact);
        $currencyCode = $currency['name'] ?? '';
        $balance = [];
        if (! $attention) {
            try {
                if ($currencyCode !== 'CHF') {
                    throw new \UnexpectedValueException('unsupported_currency');
                }
                $balance = app(BexioBalanceService::class)->normalize('invoice', $data,
                    app(BexioBalanceService::class)->cents($data['total'] ?? null));
            } catch (ValidationException|\UnexpectedValueException) {
                $attention = $currencyCode !== 'CHF' ? 'unsupported_currency' : 'invalid_financials';
            }
        }
        $status = DB::connection('clubunio')->table('clubora.invoice_statuses')->where('tenant_id', $tenant->id)
            ->where('active', true)->where('code', $metadata['remote_status'])->first();
        $lineStatus = $status ? DB::connection('clubunio')->table('clubora.invoice_line_statuses')->where('tenant_id', $tenant->id)
            ->where('active', true)->where('code', $status->position_code)->value('id') : null;
        if (! $status || ! $lineStatus) {
            $attention ??= 'status_mapping_missing';
        }
        foreach (['is_valid_from' => 'issued_on', 'is_valid_to' => 'due_on'] as $field => $target) {
            $value = $data[$field] ?? null;
            if ($value !== null && (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
                || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)))) {
                $attention ??= 'invalid_dates';
            } else {
                $metadata[$target] = $value;
            }
        }
        if ($balance) {
            $metadata += $balance + ['currency' => $currencyCode];
        }
        $metadata['positions'] = json_encode($data['positions'], JSON_THROW_ON_ERROR);
        $metadata['source_hash'] = hash('sha256', json_encode([$data, $contact['nr'] ?? null, $currencyCode, $status?->id, $lineStatus], JSON_THROW_ON_ERROR));
        $linked = Invoice::where('tenant_id', $tenant->id)->where('bexio_invoice_id', (string) $data['id'])->lockForUpdate()->get();
        $dispatches = DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')->where('tenant_id', $tenant->id)
            ->where('kind', 'invoice')->where('remote_id', (string) $data['id'])->get();
        $ids = $linked->pluck('id')->merge($dispatches->pluck('invoice_id'))->filter()->unique()->values();
        if ($old?->provider_owned && ($ids->count() !== 1 || (int) $ids->first() !== (int) $old->invoice_id)) {
            $attention ??= 'local_link_changed';
        }
        if ($ids->count() > 1) {
            $attention ??= 'native_link_ambiguous';
        }
        $invoice = $ids->count() === 1 ? Invoice::where('tenant_id', $tenant->id)->lockForUpdate()->find($ids->first()) : null;
        if ($ids->count() === 1 && ! $invoice) {
            $attention ??= 'native_link_missing';
        }
        if ($invoice && $member && (int) $invoice->member_id !== (int) $member->id) {
            $attention ??= 'native_member_conflict';
        }
        if ($invoice && ! $old?->provider_owned) {
            // A linked native invoice needs exact dispatch evidence or a separately confirmed binding.
            $authorization = app(BexioSandboxFixtureService::class)->optionalConnectionHash($tenant);
            $verified = $dispatches->contains(fn ($d) => (int) $d->invoice_id === (int) $invoice->id
                && (hash_equals($hash, $d->connection_hash) || ($authorization !== null && hash_equals($authorization, $d->connection_hash))));
            // A separately audited operator reconciliation may confirm a legacy binding without inventing a dispatch.
            $verified = $verified || ($old && $old->state === 'preserved' && ! $old->provider_owned
                && hash_equals($hash, $old->connection_hash) && (string) $old->remote_id === (string) $data['id']
                && (int) $old->invoice_id === (int) $invoice->id && $member
                && (int) $old->member_id === (int) $member->id && (int) $invoice->member_id === (int) $member->id);
            $attention ??= $verified ? null : 'native_connection_unverified';
        }
        if ($attention) {
            $this->table('s')->updateOrInsert($identity, $metadata + ['state' => 'attention', 'attention_code' => $attention,
                'invoice_id' => $old?->invoice_id ?? $invoice?->id, 'member_id' => $old?->member_id,
                'provider_owned' => (bool) ($old?->provider_owned ?? false)]);

            return 'attention';
        }
        if ($invoice && ! $old?->provider_owned) {
            $this->documentState($tenant, $invoice, $status->id, $lineStatus, $metadata['remote_status']);
            $this->balance($tenant, $invoice, $data, $metadata['remote_status'], $balance);
            $this->table('s')->updateOrInsert($identity, $metadata + ['state' => 'preserved', 'attention_code' => null,
                'invoice_id' => $invoice->id, 'member_id' => $invoice->member_id, 'provider_owned' => false]);

            return 'preserved';
        }
        $created = ! $invoice;
        if ($invoice && $old && ($old->state === 'mirrored' || $old->attention_code === 'source_contact_unavailable')
            && $old->source_hash === $metadata['source_hash']) {
            $this->documentState($tenant, $invoice, $status->id, $lineStatus, $metadata['remote_status']);
            $this->table('s')->where($identity)->update($metadata + ['state' => 'mirrored', 'attention_code' => null]);

            return 'updated';
        }
        $invoice ??= new Invoice;
        $workflow = $this->workflowState($tenant, $metadata['remote_status']);
        $invoice->forceFill(['tenant_id' => $tenant->id, 'member_id' => $member->id, 'status_id' => $status->id,
            'bexio_invoice_id' => (string) $data['id'], 'active' => true, 'tax_mode' => 'exempt', 'cash_rounding' => false,
            'rounding_cents' => 0, 'revision' => $created ? 1 : (int) $invoice->revision + 1]
            + ($workflow === null ? [] : ['workflow_status_id' => $workflow]))->save();
        // One total-bearing summary line avoids inventing local tax/discount accounting. Full source positions remain above.
        $line = InvoiceLine::where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->first() ?? new InvoiceLine;
        $decimal = app(InvoiceWorkflowService::class)->decimal($balance['total_cents']);
        $line->forceFill(['tenant_id' => $tenant->id, 'invoice_id' => $invoice->id,
            'description' => (string) (($data['title'] ?? '') ?: $data['document_nr']),
            'gross_amount' => $decimal, 'discount' => '0.00', 'net_amount' => $decimal, 'status_id' => $lineStatus,
            'active' => true, 'contribution' => $line->exists ? (bool) $line->contribution : false])->save();
        $this->documentState($tenant, $invoice, $status->id, $lineStatus, $metadata['remote_status']);
        $this->balance($tenant, $invoice, $data, $metadata['remote_status'], $balance);
        $this->table('s')->updateOrInsert($identity, $metadata + ['state' => 'mirrored', 'attention_code' => null,
            'invoice_id' => $invoice->id, 'member_id' => $member->id, 'provider_owned' => true]);

        return $created ? 'imported' : 'updated';
    }

    private function balance(Tenant $tenant, Invoice $invoice, array $data, string $status, array $balance): void
    {
        DB::connection('clubunio')->table('clubora.bexio_balances')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'object_type' => 'invoice', 'object_id' => $invoice->id],
            $balance + ['remote_id' => (string) $data['id'], 'remote_status' => $status, 'observed_at' => now(),
            ]);
    }

    /** Provider document/payment status is independent of local notes, amounts, classifications and activation. */
    private function documentState(Tenant $tenant, Invoice $invoice, int $statusId, int $lineStatus, string $remoteStatus): void
    {
        $db = DB::connection('clubunio');
        $changes = [];
        if ((int) $invoice->status_id !== $statusId) {
            $changes['status_id'] = $statusId;
        }
        $workflow = $this->workflowState($tenant, $remoteStatus);
        if ($workflow && (int) $invoice->workflow_status_id !== (int) $workflow) {
            $changes['workflow_status_id'] = $workflow;
        }
        if ($changes) {
            $changes['revision'] = (int) $invoice->revision + 1;
            $invoice->forceFill($changes)->save();
        }
        InvoiceLine::where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->where('active', true)
            ->where(fn ($q) => $q->whereNull('status_id')->orWhere('status_id', '<>', $lineStatus))->update(['status_id' => $lineStatus]);
    }

    private function workflowState(Tenant $tenant, string $remoteStatus): ?int
    {
        $db = DB::connection('clubunio');
        if (! $db->getSchemaBuilder()->hasTable('clubora.invoice_workflow_statuses')) {
            return null;
        }
        $code = match ($remoteStatus) {
            '7' => 'draft','19' => 'cancelled',default => 'released'
        };
        $id = $db->table('clubora.invoice_workflow_statuses')->where('tenant_id', $tenant->id)->where('active', true)->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }
}
