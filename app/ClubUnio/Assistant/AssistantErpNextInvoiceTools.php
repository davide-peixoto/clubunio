<?php

namespace App\ClubUnio\Assistant;

use App\ClubUnio\Integrations\Accounting\AccountingAdapterRegistry;
use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextConfiguration;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use App\ClubUnio\Services\ErpNextRepresentativeAddress;
use App\ClubUnio\Services\InvoiceAccessService;
use App\ClubUnio\Services\InvoiceTaxService;
use App\ClubUnio\Services\MemberBillingRecipientService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class AssistantErpNextInvoiceTools
{
    public function prepare(Account $actor, Tenant $tenant, int $id, bool $lock = false): array
    {
        $site = $this->site($tenant);
        $invoice = app(InvoiceAccessService::class)->visible($actor, $tenant)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        $member = $invoice->member()->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        $row = ErpNextInvoiceTransferService::query($tenant)->where('invoice_id', $id)->first();
        abort_unless(!$invoice->legacy_id && !$invoice->bexio_invoice_id && $invoice->workflowStatus?->code === 'released'
            && (!$row || ($row->state === 'pending' && $row->origin === $site->origin)),
            409, trans('assistant_billing.erpnext_draft_unavailable'));
        $settings = app(ErpNextConfiguration::class)->verifiedConnection($tenant);
        $summary = app(InvoiceTaxService::class)->summary($invoice, true);
        abort_unless($summary['total_cents'] > 0, 409, trans('assistant_billing.erpnext_draft_unavailable'));
        $recipient = app(MemberBillingRecipientService::class);
        $identity = $postal = null;
        if ($member->billing_recipient_mode === 'representative') {
            $identity = $recipient->identity($member);
            $postal = app(ErpNextRepresentativeAddress::class)->read($member, $identity);
            abort_unless($postal, 409, trans('erpnext.errors.billing_recipient'));
        }
        $lines = $invoice->activeLines()->orderBy('id')->get()->map->getAttributes()->all();
        $fingerprint = hash_hmac('sha256', json_encode([
            $actor->id, $tenant->id, $site->id, $settings, $invoice->getAttributes(), $member->getAttributes(),
            $lines, $identity, $postal, $row?->reference,
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return [
            'fingerprint' => $fingerprint,
            'revision' => (int) $invoice->revision,
            'total_cents' => $summary['total_cents'],
            'line_count' => count($lines),
            'company' => $settings['company'],
        ];
    }

    public function transfer(Account $actor, Tenant $tenant, int $id, string $fingerprint): array
    {
        $result = DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $fingerprint) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless(app(ErpNextSites::class)->role($actor->fresh(), $tenant) !== null, 403);
            $prepared = $this->prepare($actor, $tenant, $id, lock: true);
            abort_unless(hash_equals($prepared['fingerprint'], $fingerprint), 409, trans('assistant_billing.erpnext_draft_stale'));

            try {
                return app(AccountingAdapterRegistry::class)->forTenant($tenant)->transferDraft($actor, $tenant, $id, $prepared['revision']);
            } catch (HttpExceptionInterface|ValidationException $error) {
                // Preserve the existing pending transfer if ERPNext received the draft but lost the response.
                return $error;
            }
        });
        if ($result instanceof \Throwable) {
            throw $result;
        }
        abort_unless($result->state === 'draft' && $result->remote_id, 409, trans('assistant_billing.erpnext_draft_unavailable'));

        return ['operation' => 'prepare_erpnext_transfer', 'status' => 'executed', 'id' => $id,
            'state' => 'draft', 'total_cents' => (int) $result->total_cents];
    }

    public function check(Account $actor, Tenant $tenant, int $id): array
    {
        $this->site($tenant);
        $invoice = app(InvoiceAccessService::class)->visible($actor, $tenant)->findOrFail($id);
        abort_if($invoice->bexio_invoice_id || $invoice->legacy_id, 409, trans('assistant_billing.erpnext_draft_unavailable'));
        $row = app(ErpNextInvoiceTransferService::class)->refresh($actor, $tenant, $id);

        return ['title' => trans('assistant_billing.erpnext'), 'summary' => trans('assistant_billing.erpnext_coverage'),
            'rows' => [['id' => $id, 'label' => trans('assistant_billing.invoice', ['id' => $id]), 'state' => $row->state,
                'status_label' => trans('erpnext.states.'.$row->state), 'total_cents' => (int) $row->total_cents,
                'remaining_cents' => ($row->balance_observed_at ?? null) && !$row->status_sync_failed
                    ? $row->balance_remaining_cents : null]],
            'total' => 1, 'returned' => 1, 'has_more' => false];
    }

    private function site(Tenant $tenant): object
    {
        AccountingProvider::require($tenant, AccountingProvider::ERPNEXT);

        return app(ErpNextSites::class)->activeSite((int) $tenant->id)
            ?? abort(404, trans('erpnext.errors.destination'));
    }
}
