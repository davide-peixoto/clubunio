<?php

namespace App\ClubUnio\Assistant;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\AdmissionContributionService;
use App\ClubUnio\Services\BexioBillingRecipientService;
use App\ClubUnio\Services\BexioCatalogService;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioContactPayload;
use App\ClubUnio\Services\BexioDispatchTrialService;
use App\ClubUnio\Services\BexioInvoiceVerification;
use App\ClubUnio\Services\BexioSandboxClient;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use App\ClubUnio\Services\ImpersonationService;
use App\ClubUnio\Services\InvoiceTaxService;
use App\ClubUnio\Services\InvoiceWorkflowService;
use App\ClubUnio\Services\ModulePermissionService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One durable POST claim per invoice; sandbox or separately pinned production company. */
class AssistantBexioTransfer
{
    public static function claimed(Tenant $tenant, int $id): bool
    {
        return Schema::connection('clubunio')->hasTable('clubora.assistant_bexio_transfers')
            && DB::connection('clubunio')->table('clubora.assistant_bexio_transfers')->where('tenant_id', $tenant->id)->where('invoice_id', $id)->exists();
    }

    private function table(Tenant $tenant)
    {
        return DB::connection('clubunio')->table('clubora.assistant_bexio_transfers')->where('tenant_id', $tenant->id);
    }

    public function authorize(Account $actor, Tenant $tenant): void
    {
        app(AssistantBexioEnvironment::class)->authorize($tenant);
        $fresh = $actor->fresh();
        abort_unless($fresh?->active && ! $fresh->api_only && DB::connection('clubunio')->table('clubora.tenant_accounts')
            ->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->where('role', 'admin')->exists(), 403);
        abort_if(request()->attributes->has('clubunio_impersonation')
            || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
        abort_unless(BexioConnectionService::canManage($actor->fresh(), $tenant), 403);
        AccountingProvider::require($tenant, AccountingProvider::BEXIO);
        foreach ([['bexio', 'view'], ['invoices', 'view'], ['invoices', 'send']] as [$module, $function]) {
            app(ModulePermissionService::class)->authorize($actor, $tenant, $module, $function);
        }
    }

    private function invoice(Tenant $tenant, int $id): Invoice
    {
        return Invoice::where('tenant_id', $tenant->id)->where('active', true)->whereNull('legacy_id')->findOrFail($id);
    }

    private function binding(Tenant $tenant): string
    {
        return app(BexioSandboxFixtureService::class)->connectionHash($tenant);
    }

    private function local(Invoice $invoice): string
    {
        $invoice->refresh();

        return hash('sha256', json_encode([$invoice->getAttributes(), $invoice->lines()->orderBy('id')->get()->map->getAttributes()->all(),
            app(BexioBillingRecipientService::class)->version($invoice->member)], JSON_THROW_ON_ERROR));
    }

    public function prepare(Account $actor, Tenant $tenant, int $invoiceId): array
    {
        $this->authorize($actor, $tenant);
        abort_if($this->table($tenant)->where('invoice_id', $invoiceId)->exists(), 409, trans('assistant_bexio.claim_exists'));
        abort_if(ErpNextInvoiceTransferService::query($tenant)->where('invoice_id', $invoiceId)->exists()
            || DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')->where('tenant_id', $tenant->id)->where('kind', 'invoice')->where('invoice_id', $invoiceId)->exists(), 409, trans('assistant_bexio.claim_exists'));
        $invoice = $this->invoice($tenant, $invoiceId);
        app(AdmissionContributionService::class)->assertInvoice($tenant, $invoice);
        $domain = app(BexioDispatchTrialService::class)->invoiceSnapshot($actor, $tenant, $invoiceId);
        $hash = $this->binding($tenant);
        $token = app(BexioConnectionService::class)->accessToken($tenant);
        $client = app(AssistantBexioEnvironment::class)->client($tenant);
        $client->verify($token);
        $contact = app(BexioContactPayload::class)->build($tenant, $invoice->member);
        $contact['mail_second'] = null;
        $payload = $domain['_request']['payload'];
        $payload['contact_sub_id'] = null;
        $payload['contact_address_manual'] = implode("\n", array_filter([
            trim(($contact['name_2'] ?? '').' '.($contact['name_1'] ?? '')),
            trim((string) ($contact['address_addition'] ?? '')),
            trim(($contact['street_name'] ?? '').' '.($contact['house_number'] ?? '')),
            trim(($contact['postcode'] ?? '').' '.($contact['city'] ?? '')),
        ], fn ($line) => $line !== ''));
        $remoteContact = $client->get($token, '/2.0/contact/'.$payload['contact_id']);
        abort_unless((string) ($remoteContact['id'] ?? '') === (string) $payload['contact_id']
            && app(BexioInvoiceVerification::class)->contact($contact, $remoteContact), 409, trans('assistant_bexio.recipient_changed'));
        $summary = app(InvoiceTaxService::class)->summary($invoice, true);
        abort_unless(hash_equals($domain['fingerprint'], app(BexioDispatchTrialService::class)->invoiceSnapshot($actor, $tenant, $invoiceId)['fingerprint'])
            && $contact === app(BexioContactPayload::class)->build($tenant, $invoice->fresh()->member) + ['mail_second' => null], 409, trans('assistant_bexio.changed'));
        $money = app(InvoiceWorkflowService::class);
        $expected = ['payload' => $payload, 'contact' => $contact, 'total' => $money->decimal($domain['total_cents']),
            'tax' => $summary['tax'], 'rounding' => ($summary['rounding_cents'] < 0 ? '-' : '').$money->decimal(abs($summary['rounding_cents'])),
            'domain_fingerprint' => $domain['fingerprint'], 'connection_hash' => $hash,
            'local_fingerprint' => $this->local($invoice)];
        abort_unless(hash_equals($hash, $this->binding($tenant)), 409);

        return ['fingerprint' => hash('sha256', json_encode($expected, JSON_THROW_ON_ERROR)), 'expected' => $expected,
            'invoice_id' => $invoiceId, 'recipient' => trim(($contact['name_1'] ?? '').' '.($contact['name_2'] ?? '')),
            'contact_id' => $payload['contact_id'], 'total_cents' => $domain['total_cents'], 'line_count' => $domain['line_count']];
    }

    public function transfer(Account $actor, Tenant $tenant, int $id, string $fingerprint): array
    {
        $this->authorize($actor, $tenant);
        // The durable assistant action claim has already committed. No external work in a caller transaction.
        abort_unless(DB::connection('clubunio')->transactionLevel() === 0, 409, trans('assistant_bexio.transaction'));
        $prepared = $this->prepare($actor, $tenant, $id);
        abort_unless(hash_equals($prepared['fingerprint'], $fingerprint), 409, trans('assistant_bexio.changed'));
        $expected = $prepared['expected'];
        $claim = DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $fingerprint, $expected) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $tenant);
            abort_if($this->table($tenant)->where('invoice_id', $id)->exists(), 409, trans('assistant_bexio.claim_exists'));
            abort_if(DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')->where('tenant_id', $tenant->id)->where('kind', 'invoice')->where('invoice_id', $id)->exists()
                || ErpNextInvoiceTransferService::query($tenant)->where('invoice_id', $id)->exists(), 409, trans('assistant_bexio.claim_exists'));
            abort_unless(hash_equals($expected['domain_fingerprint'], app(BexioDispatchTrialService::class)->invoiceSnapshot($actor, $tenant, $id)['fingerprint']), 409, trans('assistant_bexio.changed'));
            abort_unless(hash_equals($expected['connection_hash'], $this->binding($tenant))
                && hash_equals($expected['local_fingerprint'], $this->local($this->invoice($tenant, $id))), 409, trans('assistant_bexio.changed'));

            return $this->table($tenant)->insertGetId(['tenant_id' => $tenant->id, 'invoice_id' => $id, 'actor_id' => $actor->id,
                'fingerprint' => $fingerprint, 'connection_hash' => $expected['connection_hash'],
                'expected_encrypted' => Crypt::encryptString(json_encode($expected, JSON_THROW_ON_ERROR)), 'state' => 'running']);
        });
        // A crash from this point never permits another POST, even if no remote ID was received.
        try {
            $token = app(BexioConnectionService::class)->accessToken($tenant);
            $client = app(AssistantBexioEnvironment::class)->client($tenant);
            $client->verify($token);
            app(BexioCatalogService::class)->verifyRemoteArticles($tenant, $token, $expected['payload']['positions']);
            app(InvoiceTaxService::class)->verifyProvider($this->invoice($tenant, $id), $token);
            $result = DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $expected, $token, $client) {
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $invoice = $this->invoice($tenant, $id);
                DB::connection('clubunio')->table('clubora.invoices')->where('tenant_id', $tenant->id)->where('id', $id)->lockForUpdate()->first();
                DB::connection('clubunio')->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $invoice->member_id)->lockForUpdate()->first();
                $this->authorize($actor, $tenant);
                app(AdmissionContributionService::class)->assertInvoice($tenant, $invoice);
                abort_unless(hash_equals($expected['connection_hash'], $this->binding($tenant))
                    && hash_equals($expected['local_fingerprint'], $this->local($invoice)), 409, trans('assistant_bexio.changed'));
                abort_unless(hash_equals($expected['domain_fingerprint'], app(BexioDispatchTrialService::class)->invoiceSnapshot($actor, $tenant, $id, true)['fingerprint']), 409, trans('assistant_bexio.changed'));
                $contact = $client->get($token, '/2.0/contact/'.$expected['payload']['contact_id']);
                abort_unless(app(BexioInvoiceVerification::class)->contact($expected['contact'], $contact), 409, trans('assistant_bexio.recipient_changed'));

                return $client->send($token, 'invoice', $expected['payload']);
            });
            $this->table($tenant)->where('id', $claim)->update(['state' => $result['state'] === 'rejected' ? 'rejected' : 'uncertain',
                'remote_id' => $result['id'] ?? null]);
            if ($result['state'] === 'accepted') {
                return $this->check($actor, $tenant, $id);
            }
        } catch (\Throwable) {
            $this->table($tenant)->where('id', $claim)->where('state', 'running')->update(['state' => 'uncertain']);
        }

        return $this->result($id, 'uncertain', false);
    }

    public function check(Account $actor, Tenant $tenant, int $id): array
    {
        $this->authorize($actor, $tenant);
        $row = $this->table($tenant)->where('invoice_id', $id)->first();
        abort_unless($row, 404, trans('assistant_bexio.no_claim'));
        abort_unless(hash_equals($row->connection_hash, $this->binding($tenant)), 409, trans('assistant_bexio.changed'));
        $expected = json_decode(Crypt::decryptString($row->expected_encrypted), true, 64, JSON_THROW_ON_ERROR);
        $invoice = $this->invoice($tenant, $id);
        $localBefore = $this->local($invoice);
        if (! hash_equals($row->linked_fingerprint ?? $expected['local_fingerprint'], $localBefore)) {
            $this->table($tenant)->where('id', $row->id)->update(['state' => 'mismatch', 'mismatch_codes' => '["local"]', 'checked_at' => now()->toIso8601String()]);

            return $this->result($id, 'local_changed', false);
        }
        $token = app(BexioConnectionService::class)->accessToken($tenant);
        $client = app(AssistantBexioEnvironment::class)->client($tenant);
        $client->verify($token);
        $remoteId = $row->remote_id;
        if (! $remoteId) {
            $items = $client->get($token, '/2.0/kb_invoice', ['limit' => 500]);
            // A bounded incomplete scan never proves absence and never enables a new POST.
            abort_unless(array_is_list($items) && count($items) < 500, 409, trans('assistant_bexio.incomplete'));
            $matches = array_values(array_filter($items, fn ($item) => ($item['api_reference'] ?? null) === $expected['payload']['api_reference']));
            if (count($matches) !== 1) {
                return $this->result($id, 'unresolved', false);
            }
            $remoteId = (string) $matches[0]['id'];
            abort_unless(preg_match('/^[1-9][0-9]{0,14}$/D', $remoteId), 409);
            $this->table($tenant)->where('id', $row->id)->update(['remote_id' => $remoteId]);
        }
        $remote = $client->get($token, '/2.0/kb_invoice/'.$remoteId);
        $contact = $client->get($token, '/2.0/contact/'.$expected['payload']['contact_id']);
        $comparison = app(BexioInvoiceVerification::class)->compare($expected, $remote, $contact, $remoteId);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $row, $remoteId, $comparison, $localBefore) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $tenant);
            $invoice = $this->invoice($tenant, $id);
            DB::connection('clubunio')->table('clubora.invoices')->where('tenant_id', $tenant->id)->where('id', $id)->lockForUpdate()->first();
            DB::connection('clubunio')->table('clubora.members')->where('tenant_id', $tenant->id)->where('id', $invoice->member_id)->lockForUpdate()->first();
            abort_unless(hash_equals($row->connection_hash, $this->binding($tenant)), 409);
            if (! hash_equals($localBefore, $this->local($invoice))) {
                return $this->result($id, 'local_changed', false);
            }
            $state = $comparison['verified'] ? 'verified' : 'mismatch';
            if ($comparison['verified']) {
                abort_unless(! $invoice->bexio_invoice_id || (string) $invoice->bexio_invoice_id === $remoteId, 409);
                if (! $invoice->bexio_invoice_id) {
                    $invoice->bexio_invoice_id = $remoteId;
                    $invoice->revision++;
                    $invoice->save();
                }
            }
            $this->table($tenant)->where('id', $row->id)->update(['state' => $state, 'remote_id' => $remoteId,
                'mismatch_codes' => json_encode($comparison['mismatches'], JSON_THROW_ON_ERROR), 'checked_at' => now()->toIso8601String(),
                'linked_fingerprint' => $comparison['verified'] ? $this->local($invoice) : $row->linked_fingerprint]);
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'invoices', 'object_id' => $id, 'after_value' => json_encode([
                    'action' => 'assistant_bexio_verification', 'transfer_id' => $row->id, 'remote_id' => $remoteId,
                    'state' => $state, 'mismatches' => $comparison['mismatches'],
                ], JSON_THROW_ON_ERROR)]);

            return $this->result($id, $state, $comparison['verified'], $comparison['mismatches']);
        });
    }

    private function result(int $id, string $state, bool $verified, array $mismatches = []): array
    {
        return ['title' => trans('assistant_bexio.title'), 'summary' => trans('assistant_bexio.scope'),
            'rows' => [['id' => $id, 'label' => trans('assistant_billing.invoice', ['id' => $id]), 'state' => $state,
                'status_label' => trans('assistant_bexio.state.'.$state), 'summary' => implode(', ', array_map(fn ($code) => trans('assistant_bexio.mismatch.'.$code), $mismatches))]],
            'total' => 1, 'returned' => 1, 'has_more' => false,
            'full_transfer_verified' => $verified, 'checked_at' => now()->toIso8601String(), 'mismatches' => $mismatches];
    }
}
