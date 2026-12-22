<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** User intent, provider execution and assignment review share the normal sync journal. */
class BexioInvoiceImportWorkService
{
    public function available(Account $actor, Tenant $tenant): bool
    {
        $available = BexioConnectionService::canManage($actor, $tenant)
            && app(ModulePermissionService::class)->allows($actor, $tenant, 'invoices', 'sync')
            && AccountingProvider::current($tenant) === AccountingProvider::BEXIO
            && DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.bexio_invoice_imports');
        if (! $available) {
            return false;
        }
        try {
            return app(BexioConnectionService::class)->invoiceBinding($tenant) !== null;
        } catch (DecryptException|\JsonException) {
            return false;
        }
    }

    public function request(Account $actor, Tenant $tenant): int
    {
        abort_unless($this->available($actor, $tenant), 403);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->available($actor, $tenant), 403);
            $hash = (app(BexioConnectionService::class)->invoiceBinding($tenant) ?? abort(409));
            $work = app(SyncWorkService::class)->table()->where('tenant_id', $tenant->id)->where('operation', 'invoice_import')
                ->where('connection_hash', $hash)->whereIn('state', ['pending', 'running'])->orderBy('id')->first();
            if ($work) {
                return (int) $work->id;
            }

            return app(SyncWorkService::class)->remember($actor, $tenant, 'invoice_import', $tenant->id,
                ['request' => (string) Str::uuid()]);
        });
    }

    public function process(Account $actor, Tenant $tenant, object $work): array
    {
        abort_unless(config('clubunio-bexio-invoices.allow_reads'), 503);
        abort_unless($work->operation === 'invoice_import' && (int) $work->tenant_id === (int) $tenant->id
            && (int) $work->object_id === (int) $tenant->id && is_string($work->connection_hash), 403);
        abort_unless($this->available($actor, $tenant), 403);
        $result = app(BexioInvoiceImportService::class)->run($actor, $tenant, $work->connection_hash,
            max(1, min(25, (int) config('clubunio-bexio-invoices.page_size', 10))), 1);
        if (! $result['complete'] && $result['error_code'] === null && $result['pages'] > 0) {
            DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $work) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                abort_unless($this->available($actor, $tenant), 403);
                abort_unless(hash_equals($work->connection_hash, (app(BexioConnectionService::class)->invoiceBinding($tenant) ?? abort(409))), 409);
                $pending = app(SyncWorkService::class)->table()->where('tenant_id', $tenant->id)->where('operation', 'invoice_import')
                    ->where('connection_hash', $work->connection_hash)->where('state', 'pending')->exists();
                if (! $pending) {
                    app(SyncWorkService::class)->remember($actor, $tenant, 'invoice_import', $tenant->id,
                        ['request' => (string) Str::uuid(), 'continues' => (int) $work->id]);
                }
            });
        }

        return $result;
    }

    public function attention(Account $actor, Tenant $tenant, int $page = 1): LengthAwarePaginator
    {
        abort_unless($this->available($actor, $tenant), 403);
        abort_unless($page >= 1 && $page <= 100000, 422);
        $hash = (app(BexioConnectionService::class)->invoiceBinding($tenant) ?? abort(409));

        return DB::connection('clubunio')->table('clubora.bexio_invoice_imports')->where('tenant_id', $tenant->id)
            ->where('connection_hash', $hash)->where('state', 'attention')->orderByDesc('id')
            ->paginate(20, ['id', 'document_nr', 'remote_id', 'contact_id', 'contact_number', 'attention_code', 'observed_at'], 'importPage', $page);
    }

    public function source(Account $actor, Tenant $tenant, int $invoiceId): ?object
    {
        $invoice = app(InvoiceAccessService::class)->visible($actor, $tenant)->findOrFail($invoiceId);
        if (app(ModulePermissionService::class)->isProfile($actor, $tenant)) {
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'download');
        }
        $metadata = app(BexioInvoiceImportService::class)->metadata($tenant, $invoiceId);

        if (! $metadata?->provider_owned || $metadata->state !== 'mirrored'
            || (int) $metadata->member_id !== (int) $invoice->member_id
            || (string) $metadata->remote_id !== (string) $invoice->bexio_invoice_id) {
            return null;
        }
        $hash = app(BexioConnectionService::class)->invoiceBinding($tenant);

        return $hash && hash_equals($metadata->connection_hash, $hash) ? $metadata : null;
    }

    public function providerOwned(Account $actor, Tenant $tenant, int $invoiceId): bool
    {
        // Dossier restoration needs ownership metadata for archived invoices too.
        // Personal portal access continues to use its active-only invoice scope.
        $query = app(ModulePermissionService::class)->allows($actor, $tenant, 'invoices', 'view')
            ? \App\ClubUnio\Models\Invoice::withoutGlobalScopes()->where('tenant_id', $tenant->id)
            : app(InvoiceAccessService::class)->visible($actor, $tenant);
        $query->findOrFail($invoiceId);

        return app(BexioInvoiceImportService::class)->providerOwned($tenant, $invoiceId);
    }

    public function runOne(): bool
    {
        if (! config('clubunio-bexio-invoices.automatic') || ! config('clubunio-bexio-invoices.allow_reads')) {
            return false;
        }
        $row = app(SyncWorkService::class)->table()->where('operation', 'invoice_import')->where('state', 'pending')->orderBy('id')->first();
        if (! $row) {
            return false;
        }
        try {
            app(SyncWorkService::class)->runInvoiceImport(Account::findOrFail($row->created_by), Tenant::findOrFail($row->tenant_id), $row->id);
        } catch (\Throwable) {
            app(SyncWorkService::class)->table()->where('tenant_id', $row->tenant_id)->where('id', $row->id)->where('state', 'pending')
                ->update(['state' => 'attention', 'error_code' => 'operation_failed', 'revision' => DB::connection('clubunio')->raw('revision + 1'), 'updated_at' => now()]);
        }

        return true;
    }

    public function scheduleRefreshes(): int
    {
        if (! config('clubunio-bexio-invoices.automatic') || ! config('clubunio-bexio-invoices.allow_reads')) {
            return 0;
        }
        $count = 0;
        foreach (Tenant::where('accounting_provider', AccountingProvider::BEXIO)->orderBy('id')->cursor() as $tenant) {
            try {
                $connection = app(BexioConnectionService::class)->connection($tenant);
                $actor = Account::find($connection['connected_by'] ?? null);
                if ($actor && $this->available($actor, $tenant)) {
                    $this->request($actor, $tenant);
                    $count++;
                }
            } catch (\Throwable) {
                // Existing failed jobs remain visible; a broken tenant must not stop other clubs.
            }
        }

        return $count;
    }
}
