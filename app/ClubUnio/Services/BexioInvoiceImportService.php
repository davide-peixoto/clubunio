<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\InvoiceLine;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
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
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'download');
        $row = $this->metadata($tenant, $invoiceId);
        abort_unless($row && $row->provider_owned && $row->state === 'mirrored'
            && (int) $row->member_id === (int) $invoice->member_id, 409);

        return $this->client->pdf($tenant, $row->connection_hash, $row->remote_id);
    }

    private function authorize(Account $actor, Tenant $tenant, string $hash): void
    {
        abort_unless(BexioConnectionService::canManage($actor, $tenant), 403);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'sync');
        $this->client->assertConnection($tenant, $hash);
    }

    public function run(Account $actor, Tenant $tenant, string $connectionHash, int $pageSize = 50, int $maxPages = 2): array
    {
        abort_unless($pageSize >= 1 && $pageSize <= 100 && $maxPages >= 1 && $maxPages <= 5, 422);
        $this->authorize($actor, $tenant, $connectionHash);
        $run = $this->table('_runs')->insertGetId(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
            'connection_hash' => $connectionHash, 'state' => 'running', 'created_at' => now(), 'updated_at' => now()]);
        $summary = ['run_id' => $run, 'state' => 'pending', 'cursor' => 0, 'imported' => 0, 'updated' => 0,
            'preserved' => 0, 'attention' => 0, 'attention_total' => 0, 'pages' => 0, 'complete' => false, 'error_code' => null];
        try {
            for ($page = 0; $page < $maxPages; $page++) {
                $result = DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $connectionHash, $pageSize, $run) {
                    Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                    $this->authorize($actor, $tenant, $connectionHash);
                    $cursorQuery = $this->table('_cursors')->where('tenant_id', $tenant->id)->where('connection_hash', $connectionHash);
                    $cursor = $cursorQuery->first();
                    $offset = (int) ($cursor?->offset ?? 0);
                    $counts = ['imported' => 0, 'updated' => 0, 'preserved' => 0, 'attention' => 0];
                    $rows = $this->client->invoices($tenant, $connectionHash, $offset, $pageSize);
                    $contacts = $currencies = [];
                    foreach ($rows as $row) {
                        $id = BexioInvoiceImportClient::id($row['id']);
                        $detail = $this->client->invoice($tenant, $connectionHash, $id);
                        $contactId = BexioInvoiceImportClient::id($detail['contact_id'] ?? null);
                        $currencyId = BexioInvoiceImportClient::id($detail['currency_id'] ?? null);
                        $contacts[$contactId] ??= $this->client->contact($tenant, $connectionHash, $contactId);
                        $currencies[$currencyId] ??= $this->client->currency($tenant, $connectionHash, $currencyId);
                        $outcome = $this->mirror($tenant, $connectionHash, $run, $detail, $contacts[$contactId], $currencies[$currencyId]);
                        $counts[$outcome]++;
                    }
                    $this->authorize($actor, $tenant, $connectionHash);
                    $complete = count($rows) < $pageSize;
                    $next = $complete ? 0 : $offset + count($rows);
                    $this->table('_cursors')->updateOrInsert(['tenant_id' => $tenant->id, 'connection_hash' => $connectionHash],
                        ['offset' => $next, 'updated_at' => now(), 'created_at' => $cursor?->created_at ?? now()]);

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

    private function number(mixed $value): ?string
    {
        if ((! is_string($value) && ! is_int($value)) || ! preg_match('/^[0-9]{1,20}$/D', (string) $value)) {
            return null;
        }
        $number = ltrim((string) $value, '0');

        return $number === '' ? null : $number;
    }

    private function member(Tenant $tenant, array $contact): array
    {
        $number = $this->number($contact['nr'] ?? null);
        if ($number === null) {
            return [null, 'contact_number_invalid'];
        }
        $contactId = (string) $contact['id'];
        // Scan identifiers only: archived members still participate in ambiguity detection.
        $candidates = Member::where('tenant_id', $tenant->id)->get(['id', 'legacy_id', 'member_number', 'bexio_contact_id', 'archived_at'])
            ->filter(fn ($m) => $this->number($m->bexio_contact_id) === $contactId
                || $this->number($m->legacy_id) === $number || $this->number($m->member_number) === $number)->values();
        if ($candidates->count() !== 1) {
            return [null, $candidates->isEmpty() ? 'member_unmatched' : 'member_ambiguous'];
        }
        $member = $candidates->first();
        if (($this->number($member->legacy_id) !== $number && $this->number($member->member_number) !== $number)
            || ($member->bexio_contact_id && $this->number($member->bexio_contact_id) !== $contactId)) {
            return [null, 'contact_identity_conflict'];
        }

        return [$member, null];
    }

    private function mirror(Tenant $tenant, string $hash, int $run, array $data, array $contact, array $currency): string
    {
        $identity = ['tenant_id' => $tenant->id, 'connection_hash' => $hash, 'remote_id' => (string) $data['id']];
        $old = $this->table('s')->where($identity)->first();
        $metadata = ['run_id' => $run, 'contact_id' => (string) $contact['id'],
            'contact_number' => mb_substr((string) ($contact['nr'] ?? ''), 0, 255),
            'document_nr' => mb_substr((string) ($data['document_nr'] ?? ''), 0, 255),
            'remote_status' => (string) ($data['kb_item_status_id'] ?? ''),
            'observed_at' => now(), 'updated_at' => now(), 'created_at' => $old?->created_at ?? now()];
        [$member, $attention] = $this->member($tenant, $contact);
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
            // Never overwrite linked native/legacy invoices; without exact dispatch evidence, flag the binding.
            $verified = $dispatches->contains(fn ($d) => (int) $d->invoice_id === (int) $invoice->id && hash_equals($hash, $d->connection_hash));
            $attention ??= $verified ? null : 'native_connection_unverified';
        }
        if ($attention) {
            $this->table('s')->updateOrInsert($identity, $metadata + ['state' => 'attention', 'attention_code' => $attention,
                'invoice_id' => $old?->invoice_id ?? $invoice?->id, 'member_id' => $old?->member_id,
                'provider_owned' => (bool) ($old?->provider_owned ?? false)]);

            return 'attention';
        }
        if ($invoice && ! $old?->provider_owned) {
            $this->table('s')->updateOrInsert($identity, $metadata + ['state' => 'preserved', 'attention_code' => null,
                'invoice_id' => $invoice->id, 'member_id' => $invoice->member_id, 'provider_owned' => false]);

            return 'preserved';
        }
        $created = ! $invoice;
        if ($invoice && $old?->state === 'mirrored' && $old->source_hash === $metadata['source_hash']) {
            $this->table('s')->where($identity)->update($metadata);

            return 'updated';
        }
        $invoice ??= new Invoice;
        $invoice->forceFill(['tenant_id' => $tenant->id, 'member_id' => $member->id, 'status_id' => $status->id,
            'bexio_invoice_id' => (string) $data['id'], 'active' => true, 'tax_mode' => 'exempt', 'cash_rounding' => false,
            'rounding_cents' => 0, 'revision' => $created ? 1 : (int) $invoice->revision + 1])->save();
        // One total-bearing summary line avoids inventing local tax/discount accounting. Full source positions remain above.
        $line = InvoiceLine::where('tenant_id', $tenant->id)->where('invoice_id', $invoice->id)->first() ?? new InvoiceLine;
        $decimal = app(InvoiceWorkflowService::class)->decimal($balance['total_cents']);
        $line->forceFill(['tenant_id' => $tenant->id, 'invoice_id' => $invoice->id,
            'description' => (string) (($data['title'] ?? '') ?: $data['document_nr']),
            'gross_amount' => $decimal, 'discount' => '0.00', 'net_amount' => $decimal, 'status_id' => $lineStatus,
            'active' => true, 'contribution' => false])->save();
        DB::connection('clubunio')->table('clubora.bexio_balances')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'object_type' => 'invoice', 'object_id' => $invoice->id],
            $balance + ['remote_id' => (string) $data['id'], 'remote_status' => $metadata['remote_status'], 'observed_at' => now()]);
        $this->table('s')->updateOrInsert($identity, $metadata + ['state' => 'mirrored', 'attention_code' => null,
            'invoice_id' => $invoice->id, 'member_id' => $member->id, 'provider_owned' => true]);

        return $created ? 'imported' : 'updated';
    }
}
