<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ErpNextInvoiceTransferService
{
    public function __construct(private ErpNextConfiguration $configuration, private ErpNextClient $client) {}

    public static function query(Tenant $tenant): Builder
    {
        return DB::connection('clubunio')->table('clubora.erpnext_invoice_transfers')->where('tenant_id', $tenant->id);
    }

    public function transfer(Account $actor, Tenant $tenant, int $id, int $revision): object
    {
        app(BexioInvoiceImportService::class)->assertWritable($tenant, $id);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', 'send');
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $revision) {
            $this->lockAndAuthorize($actor, $tenant, 'send');
            $invoice = $this->invoice($tenant, $id);
            app(AdmissionContributionService::class)->assertInvoice($tenant, $invoice);
            $row = self::query($tenant)->where('invoice_id', $id)->first();
            if ($row) {
                return;
            }
            $config = $this->configuration->verifiedConnection($tenant);
            $bexio = DB::connection('clubunio')->table('clubora.bexio_sandbox_dispatches')
                ->where('tenant_id', $tenant->id)->where('kind', 'invoice')->where('invoice_id', $id)->exists();
            abort_if($bexio || $invoice->bexio_invoice_id, 409, trans('erpnext.errors.already_linked'));
            abort_unless((int) $invoice->revision === $revision && $invoice->workflowStatus?->code === 'released'
                && $invoice->active && ! $invoice->legacy_id, 409, trans('erpnext.errors.release'));
            abort_unless(in_array($invoice->tax_mode, ['exempt', 'inclusive'], true), 422, trans('erpnext.errors.tax'));
            $summary = app(InvoiceTaxService::class)->summary($invoice);
            abort_unless($summary['total_cents'] > 0, 422, trans('erpnext.errors.amount'));
            $fiscal = app(ErpNextInvoiceMapping::class)->snapshot($config, $invoice, $summary, now('Europe/Zurich')->toDateString());
            $recipient = $this->billingAddress($tenant, $invoice, isset($config['site_id']));
            self::query($tenant)->insert([
                'tenant_id' => $tenant->id,
                'invoice_id' => $id,
                'reference' => $this->configuration->reference($tenant, 'invoice', $id),
                'origin' => $config['origin'],
                'total_cents' => $summary['total_cents'],
            ] + ($recipient['hash'] === null ? [] : ['recipient_hash' => $recipient['hash']])
                + ($fiscal === null ? [] : ['fiscal_snapshot' => json_encode($fiscal, JSON_THROW_ON_ERROR)]));
        });

        return $this->sync($actor, $tenant, $id, true);
    }

    public function refresh(Account $actor, Tenant $tenant, int $id): object
    {
        return $this->sync($actor, $tenant, $id, false);
    }

    public function credit(Account $actor, Tenant $tenant, int $id, int $revision, ?int $amountCents = null): object
    {
        $db = DB::connection('clubunio');
        $db->transaction(function () use ($actor, $tenant, $id, $revision, $amountCents): void {
            [$row, $config] = $this->creditContext($actor, $tenant, $id, $revision);
            $requested = $amountCents ?? (int) $row->total_cents;
            abort_unless($requested > 0 && $requested <= (int) $row->total_cents, 422, trans('erpnext.errors.amount'));
            if ($row->credit_requested_on !== null) {
                abort_unless($requested === (int) ($row->credit_amount_cents ?? $row->total_cents),
                    409, trans('erpnext.errors.credit_state'));
                return;
            }
            $state = $this->syncLocked($tenant, $row)?->state;
            abort_unless(in_array($state, ['open', 'paid', 'part_paid'], true), 409, trans('erpnext.errors.credit_state'));
            $query = self::query($tenant)->where('invoice_id', $id)->whereNull('credit_requested_on');
            $mode = match ($state) {
                'paid' => 'customer',
                'part_paid' => 'mixed',
                default => 'invoice',
            };
            $settlement = [];
            if ($mode === 'mixed') {
                $quote = $this->client->invoiceCreditQuote($config, [
                    'document' => $row->remote_id, 'reference' => $row->reference,
                    'company' => $config['company'], 'total_cents' => (int) $row->total_cents,
                ]);
                abort_unless(($quote['document'] ?? null) === $row->remote_id && ($quote['reference'] ?? null) === $row->reference
                    && is_int($quote['original_open_cents'] ?? null) && $quote['original_open_cents'] > 0
                    && $quote['original_open_cents'] < (int) $row->total_cents
                    && is_string($quote['receipt_sha256'] ?? null) && preg_match('/\A[0-9a-f]{64}\z/D', $quote['receipt_sha256']),
                    409, trans('erpnext.errors.credit_state'));
                $settlement = ['credit_original_open_cents' => $quote['original_open_cents'], 'credit_receipt_sha256' => $quote['receipt_sha256']];
            }
            $typed = $mode !== 'invoice' || $requested !== (int) $row->total_cents;
            $query->update(['credit_requested_on' => now('Europe/Zurich')->toDateString()] + ($typed ? [
                'credit_amount_cents' => $requested,
                'credit_settlement_mode' => $mode,
            ] : []) + $settlement);
        });

        return $db->transaction(function () use ($actor, $tenant, $id, $revision, $db): object {
            [$row, $config] = $this->creditContext($actor, $tenant, $id, $revision);
            $reference = $this->configuration->reference($tenant, 'credit-note', $id);
            if (($row->credit_remote_id ?? null) !== null) {
                return $this->syncLocked($tenant, $row) ?? abort(409, trans('erpnext.errors.identity'));
            }
            $creditAmount = (int) ($row->credit_amount_cents ?? $row->total_cents);
            $mode = $row->credit_settlement_mode ?? 'invoice';
            $originalOpen = $mode === 'mixed' ? (int) $row->credit_original_open_cents : ($mode === 'customer' ? 0 : (int) $row->total_cents);
            $applied = min($originalOpen, $creditAmount);
            $remaining = $originalOpen - $applied;
            $additional = isset($row->credit_amount_cents) ? ['credit_cents' => $creditAmount, 'settlement_mode' => $mode] : [];
            if ($mode === 'mixed') {
                $additional += ['original_open_cents' => $originalOpen, 'receipt_sha256' => $row->credit_receipt_sha256];
            }
            $result = $this->client->invoiceCredit($config, [
                'document' => $row->remote_id, 'reference' => $row->reference, 'credit_reference' => $reference,
                'company' => $config['company'], 'total_cents' => (int) $row->total_cents,
                'posting_date' => (string) $row->credit_requested_on,
            ] + $additional);
            abort_unless(($result['original_document'] ?? null) === $row->remote_id
                && ($result['reference'] ?? null) === $reference && ($result['docstatus'] ?? null) === 1
                && ($result['total_cents'] ?? null) === $creditAmount
                && ($result['outstanding_cents'] ?? null) === $remaining
                && (!$additional || (($result['settlement_mode'] ?? null) === $mode
                    && ($result['customer_credit_cents'] ?? null) === $creditAmount - $applied))
                && ($mode !== 'mixed' || (($result['original_open_cents'] ?? null) === $originalOpen
                    && ($result['applied_cents'] ?? null) === $applied
                    && ($result['receipt_sha256'] ?? null) === $row->credit_receipt_sha256))
                && is_string($result['document'] ?? null) && $result['document'] !== $row->remote_id,
                409, trans('erpnext.errors.identity'));
            $current = $this->syncLocked($tenant, $row, verifiedCreditId: $result['document']);
            abort_unless(in_array($current?->state, ['credited', 'part_credited'], true)
                && $current->credit_remote_id === $result['document'],
                409, trans('erpnext.errors.identity'));
            if (($row->credit_remote_id ?? null) === null) {
                $db->table('clubora.object_changes')->insert([
                    'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'invoices', 'object_id' => $id,
                    'after_value' => json_encode(['erpnext_state' => $current->state, 'reference' => $reference,
                        'document' => $current->credit_remote_id, 'credit_cents' => $creditAmount,
                        'applied_cents' => $applied, 'customer_credit_cents' => $creditAmount - $applied], JSON_THROW_ON_ERROR),
                ]);
            }

            return $current;
        });
    }

    private function creditContext(Account $actor, Tenant $tenant, int $id, int $revision): array
    {
        $this->lockAndAuthorize($actor, $tenant, 'cancel');
        $invoice = $this->invoice($tenant, $id);
        app(BexioInvoiceImportService::class)->assertWritable($tenant, $id);
        app(AdmissionContributionService::class)->assertInvoice($tenant, $invoice);
        $config = $this->configuration->verifiedConnection($tenant);
        $row = self::query($tenant)->where('invoice_id', $id)->lockForUpdate()->first();
        abort_unless($row?->remote_id && $row->origin === $config['origin'] && isset($config['site_id'])
            && $invoice->active && !$invoice->legacy_id && !$invoice->bexio_invoice_id && $invoice->tax_mode === 'exempt'
            && $invoice->workflowStatus?->code === 'released' && (int) $invoice->revision === $revision
            && in_array($row->state, ['open', 'part_paid', 'paid', 'credited', 'part_credited'], true)
            && (int) $row->total_cents === app(InvoiceTaxService::class)->summary($invoice)['total_cents'],
            409, trans('erpnext.errors.credit_state'));

        return [$row, $config];
    }

    public function act(Account $actor, Tenant $tenant, int $id, int $revision, string $operation): object
    {
        $permission = match ($operation) {
            'issue' => 'send',
            'cancel' => 'cancel',
            default => abort(422),
        };
        $db = DB::connection('clubunio');

        return $db->transaction(function () use ($db, $actor, $tenant, $id, $revision, $operation, $permission): object {
            $this->lockAndAuthorize($actor, $tenant, $permission);
            $invoice = $this->invoice($tenant, $id);
            app(BexioInvoiceImportService::class)->assertWritable($tenant, $id);
            app(AdmissionContributionService::class)->assertInvoice($tenant, $invoice);
            $config = $this->configuration->verifiedConnection($tenant);
            abort_unless(isset($config['site_id']) && $invoice->active && !$invoice->legacy_id
                && !$invoice->bexio_invoice_id && in_array($invoice->tax_mode, ['exempt', 'inclusive'], true)
                && $invoice->workflowStatus?->code === 'released'
                && (int) $invoice->revision === $revision, 409, trans('erpnext.errors.release'));
            $row = self::query($tenant)->where('invoice_id', $id)->lockForUpdate()->first();
            $fiscal = $row ? app(ErpNextInvoiceMapping::class)->stored($row) : null;
            $total = app(InvoiceTaxService::class)->summary($invoice)['total_cents'];
            abort_unless($row?->remote_id && $row->origin === $config['origin'] && (int) $row->total_cents === $total,
                409, trans('erpnext.errors.destination'));
            $states = $operation === 'issue' ? ['draft', 'open'] : ['open', 'cancelled'];
            abort_unless(in_array($row->state, $states, true), 409, trans('erpnext.errors.action_state'));
            abort_if(($row->credit_requested_on ?? null) !== null, 409, trans('erpnext.errors.credit_state'));
            $current = $this->syncLocked($tenant, $row, $operation === 'issue' ? $invoice : null);
            abort_unless($current && in_array($current->state, $states, true), 409, trans('erpnext.errors.action_state'));
            $target = $operation === 'issue' ? 1 : 2;
            $result = $this->client->invoiceAction($config, [
                'operation' => $operation,
                'document' => $row->remote_id,
                'reference' => $row->reference,
                'company' => $config['company'],
                'total_cents' => $total,
            ] + ($fiscal === null ? [] : ['fiscal' => $fiscal]));
            abort_unless(($result['document'] ?? null) === $row->remote_id
                && ($result['reference'] ?? null) === $row->reference && ($result['docstatus'] ?? null) === $target,
                409, trans('erpnext.errors.identity'));
            $confirmed = $this->syncLocked($tenant, $row);
            abort_unless($confirmed && $confirmed->state === ($operation === 'issue' ? 'open' : 'cancelled'),
                409, trans('erpnext.errors.action_state'));
            if ($row->state !== $confirmed->state) {
                $db->table('clubora.object_changes')->insert([
                    'tenant_id' => $tenant->id, 'actor_id' => $actor->id, 'object_type' => 'invoices', 'object_id' => $id,
                    'before_value' => json_encode(['erpnext_state' => $row->state], JSON_THROW_ON_ERROR),
                    'after_value' => json_encode(['erpnext_state' => $confirmed->state, 'reference' => $row->reference], JSON_THROW_ON_ERROR),
                ]);
            }

            return $confirmed;
        });
    }

    private function sync(Account $actor, Tenant $tenant, int $id, bool $create): object
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $create) {
            $this->lockAndAuthorize($actor, $tenant, $create ? 'send' : 'view');
            $invoice = $this->invoice($tenant, $id);
            if ($create) app(AdmissionContributionService::class)->assertInvoice($tenant, $invoice);
            $row = self::query($tenant)->where('invoice_id', $id)->first();
            abort_unless($row, 404);
            $result = $this->syncLocked($tenant, $row, $create ? $invoice : null);
            abort_unless($result, 409, trans('erpnext.errors.pending'));

            return $result;
        });
    }

    public function reconcile(int $tenantId, int $id, CarbonImmutable $currentCutoff, CarbonImmutable $paidCutoff): string
    {
        return DB::connection('clubunio')->transaction(function () use ($tenantId, $id, $currentCutoff, $paidCutoff) {
            $tenant = Tenant::whereKey($tenantId)->lockForUpdate()->first();
            if (! $tenant || AccountingProvider::current($tenant) !== AccountingProvider::ERPNEXT) {
                return 'skipped';
            }
            $query = self::query($tenant)->where('invoice_id', $id);
            $row = $query->first();
            if (! $row || $row->state === 'cancelled') {
                return 'skipped';
            }
            $cutoff = $row->state === 'paid' && ! $row->status_sync_failed ? $paidCutoff : $currentCutoff;
            if ($row->last_status_attempt_at && CarbonImmutable::parse($row->last_status_attempt_at)->greaterThan($cutoff)) {
                return 'skipped';
            }
            try {
                if ($this->syncLocked($tenant, $row) === null) {
                    $query->update(['last_status_attempt_at' => now(), 'status_sync_failed' => false]);

                    return 'unconfirmed';
                }
                return 'confirmed';
            } catch (HttpExceptionInterface) {
                $query->update(['last_status_attempt_at' => now(), 'status_sync_failed' => true]);

                return 'failed';
            }
        });
    }

    private function syncLocked(Tenant $tenant, object $row, ?Invoice $invoice = null, ?string $verifiedCreditId = null): ?object
    {
        $config = $this->configuration->verifiedConnection($tenant);
        abort_unless($config['origin'] === $row->origin, 409, trans('erpnext.errors.destination'));
        $remote = $row->remote_id
            ? $this->client->get($config, 'Sales Invoice', $row->remote_id)
            : $this->client->find($config, 'Sales Invoice', $row->reference);
        $mapping = app(ErpNextInvoiceMapping::class);
        $fiscal = $mapping->stored($row);
        if ($fiscal !== null && $invoice !== null && ($remote === null || (string) ($remote['docstatus'] ?? '') === '0')) {
            $summary = app(InvoiceTaxService::class)->summary($invoice);
            $postingDate = CarbonImmutable::parse($row->created_at)->setTimezone('Europe/Zurich')->toDateString();
            abort_unless($mapping->snapshot($config, $invoice, $summary, $postingDate) == $fiscal,
                409, trans('erpnext.errors.fiscal_mismatch'));
        }
        if ($invoice !== null && isset($config['site_id'])) {
            $this->checkRecipient($config, $tenant, $invoice, $row, $remote);
        }
        if ($remote === null && $invoice !== null) {
            app(AdmissionContributionService::class)->assertInvoice($tenant, $invoice);
            $payload = $this->payload($config, $tenant, $invoice, $row);
            $remote = $this->client->create($config, 'Sales Invoice', $payload);
            abort_unless((string) ($remote['docstatus'] ?? '') === '0'
                && ($remote['customer_address'] ?? null) === $payload['customer_address']
                && ($remote['company_address'] ?? null) === $payload['company_address'], 409, trans('erpnext.errors.identity'));
            if (isset($payload['custom_clubunio_qrr'])) {
                $referenceField = $this->qrReferenceField($config);
                abort_unless(($remote['custom_clubunio_qrr'] ?? null) === $payload['custom_clubunio_qrr']
                    && ($remote[$referenceField] ?? null) === $payload['custom_clubunio_qrr'], 409, trans('erpnext.errors.identity'));
            }
        }
        if ($remote === null) {
            return null;
        }
        $remoteId = $remote['name'] ?? '';
        abort_unless(is_string($remoteId) && $remoteId !== '' && strlen($remoteId) <= 140
            && ($row->remote_id === null || $row->remote_id === $remoteId)
            && ($remote['company'] ?? null) === $config['company']
            && ($remote['custom_clubunio_reference'] ?? null) === $row->reference
            && ($remote['currency'] ?? null) === 'CHF', 409, trans('erpnext.errors.identity'));
        if (isset($config['site_id']) && (config('clubunio-erpnext.qrr_enabled') || ! empty($remote['custom_clubunio_qrr']))) {
            $expected = ErpNextQrReference::fromInvoiceReference($row->reference);
            abort_unless(($remote['custom_clubunio_qrr'] ?? null) === $expected
                && ($remote[$this->qrReferenceField($config)] ?? null) === $expected, 409, trans('erpnext.errors.identity'));
        }
        $total = ErpNextClient::moneyCents(($remote['rounded_total'] ?? null) ?: ($remote['grand_total'] ?? null));
        if ($fiscal === null) {
            abort_unless(ErpNextClient::moneyCents($remote['total_taxes_and_charges'] ?? 0) === 0,
                409, trans('erpnext.errors.tax'));
        } else {
            $mapping->assertRemote($remote, $fiscal);
        }
        abort_unless($total === (int) $row->total_cents, 409, trans('erpnext.errors.amount'));
        $status = ErpNextClient::documentState($remote, $total);
        $credit = [];
        if (($row->credit_requested_on ?? null) !== null
            && (($row->credit_settlement_mode ?? null) !== 'mixed' || $verifiedCreditId !== null || ($row->credit_remote_id ?? null) !== null)
            && (in_array($status, ['paid', 'part_paid'], true) || ($row->credit_remote_id ?? null) !== null)) {
            $reference = $this->configuration->reference($tenant, 'credit-note', (int) $row->invoice_id);
            $return = $this->client->find($config, 'Sales Invoice', $reference);
            $mode = $row->credit_settlement_mode ?? 'invoice';
            $amount = (int) ($row->credit_amount_cents ?? $total);
            $maximumRemaining = match ($mode) {
                'customer' => 0,
                'mixed' => max(0, (int) $row->credit_original_open_cents - $amount),
                default => $total - $amount,
            };
            if ($return !== null || $mode === 'invoice' || ($row->credit_remote_id ?? null) !== null) {
                $remaining = ErpNextClient::moneyCents($remote['outstanding_amount'] ?? null);
                abort_unless(in_array($status, ['part_paid', 'paid'], true) && $return !== null
                && $remaining >= 0 && $remaining <= $maximumRemaining && (string) ($return['docstatus'] ?? '') === '1'
                && (string) ($return['is_return'] ?? '') === '1' && ($return['return_against'] ?? null) === $remoteId
                && ($return['custom_clubunio_reference'] ?? null) === $reference && ($return['posting_date'] ?? null) === $row->credit_requested_on
                && ($return['currency'] ?? null) === 'CHF' && ($return['company'] ?? null) === $config['company']
                && (int) ($return['update_outstanding_for_self'] ?? 0) === ($mode === 'invoice' ? 0 : 1)
                && ($mode !== 'mixed' || (ErpNextClient::moneyCents($return['outstanding_amount'] ?? null) <= 0
                    && ErpNextClient::moneyCents($return['outstanding_amount'] ?? null) >= -max(0, $amount - (int) $row->credit_original_open_cents)))
                && ErpNextClient::moneyCents($return['grand_total'] ?? null) === -$amount
                && is_string($return['name'] ?? null) && preg_match('/\\A[A-Za-z0-9_.-]{1,140}\\z/D', $return['name'])
                && ($verifiedCreditId === null || $verifiedCreditId === $return['name'])
                && (($row->credit_remote_id ?? null) === null || $row->credit_remote_id === $return['name']),
                409, trans('erpnext.errors.credit_state'));
                $status = $maximumRemaining > 0 ? 'part_credited' : 'credited';
                $credit['credit_remote_id'] = $return['name'];
            }
        }
        $query = self::query($tenant)->where('invoice_id', $row->invoice_id);
        $query->update([
            'remote_id' => $remoteId,
            'state' => $status,
            'last_status_attempt_at' => now(),
            'status_sync_failed' => false,
            'updated_at' => now(),
        ] + $credit + app(AccountingBalances::class)->verifiedErpObservation($remote, $status, $total));

        return $query->first();
    }

    private function payload(array $config, Tenant $tenant, Invoice $invoice, object $row): array
    {
        $member = $invoice->member;
        $managedSite = isset($config['site_id']);
        $recipient = $this->billingAddress($tenant, $invoice, $managedSite);
        $addressFields = $recipient['fields'];
        $name = trim((string) ($member->company ?: trim($member->first_name.' '.$member->last_name)));
        abort_if($name === '', 422, trans('erpnext.errors.identity'));
        $memberRef = $this->configuration->reference($tenant, 'member', (int) $member->id);
        $customer = $this->client->find($config, 'Customer', $memberRef)
            ?? $this->client->create($config, 'Customer', [
                'custom_clubunio_reference' => $memberRef,
                'customer_name' => $name,
                'customer_type' => $member->company ? 'Company' : 'Individual',
                'customer_group' => $config['customer_group'],
                'territory' => $config['territory'],
            ]);
        abort_unless(($customer['custom_clubunio_reference'] ?? null) === $memberRef && ! empty($customer['name']), 409, trans('erpnext.errors.identity'));
        $addressReference = $recipient['reference'];
        $address = $this->client->find($config, 'Address', $addressReference)
            ?? $this->client->create($config, 'Address', $addressFields + [
                'custom_clubunio_reference' => $addressReference,
                'address_title' => $recipient['name'],
                'address_type' => 'Billing',
                'links' => [['link_doctype' => 'Customer', 'link_name' => $customer['name']]],
            ]);
        abort_unless(($address['custom_clubunio_reference'] ?? null) === $addressReference
            && ! empty($address['name'])
            && collect($address['links'] ?? [])->contains(fn ($link) => ($link['link_doctype'] ?? null) === 'Customer'
                && ($link['link_name'] ?? null) === $customer['name']), 409, trans('erpnext.errors.identity'));
        if ($managedSite) {
            foreach ($addressFields as $field => $value) {
                abort_unless((string) ($address[$field] ?? '') === $value, 409, trans('erpnext.errors.address'));
            }
        }

        $money = app(InvoiceWorkflowService::class);
        $summary = app(InvoiceTaxService::class)->summary($invoice);
        abort_unless($summary['total_cents'] === (int) $row->total_cents, 409, trans('erpnext.errors.amount'));
        $fiscal = app(ErpNextInvoiceMapping::class)->stored($row);
        $items = $invoice->activeLines()->orderBy('id')->get()->values()->map(fn ($line, int $index) => [
            'item_code' => $fiscal['items'][$index]['item_code'] ?? $config['item_code'],
            'income_account' => $fiscal['items'][$index]['income_account'] ?? $config['income_account'],
            'description' => htmlspecialchars($line->description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'qty' => 1,
            'rate' => $money->decimal($fiscal['items'][$index]['gross_cents'] ?? $money->cents((string) $line->net_amount)),
        ] + (empty($fiscal['items'][$index]['template']) ? [] : ['item_tax_template' => $fiscal['items'][$index]['template']]))->all();
        // ERPNext's CHF rounding depends on System Settings; use the ClubUnio released amount.
        if ($fiscal === null && $summary['rounding_cents'] !== 0) {
            $rates = array_column($items, 'rate');
            $index = array_search(max($rates), $rates, true);
            $items[$index]['rate'] = $money->decimal($money->cents($items[$index]['rate']) + $summary['rounding_cents']);
        }
        $date = CarbonImmutable::parse($row->created_at)->setTimezone('Europe/Zurich')->startOfDay();

        $qrReference = config('clubunio-erpnext.qrr_enabled') ? ErpNextQrReference::fromInvoiceReference($row->reference) : null;

        return [
            'docstatus' => 0,
            'custom_clubunio_reference' => $row->reference,
            'company' => $config['company'],
            'company_address' => $config['company_address'],
            'customer' => $customer['name'],
            'customer_address' => $address['name'],
            'currency' => 'CHF',
            'conversion_rate' => 1,
            'posting_date' => $date->toDateString(),
            'due_date' => $date->addDays((int) $config['due_days'])->toDateString(),
            'ignore_pricing_rule' => 1,
            'disable_rounded_total' => 1,
            'taxes_and_charges' => '',
            'taxes' => empty($fiscal['tax_account']) ? [] : [[
                'account_head' => $fiscal['tax_account'], 'charge_type' => 'On Net Total',
                'rate' => 0, 'included_in_print_rate' => 1, 'description' => $fiscal['tax_account'],
            ]],
            'items' => $items,
        ] + ($qrReference === null ? [] : [$this->qrReferenceField($config) => $qrReference, 'custom_clubunio_qrr' => $qrReference]);
    }

    private function qrReferenceField(array $config): string
    {
        return isset($config['site_id']) ? 'esr_reference_code' : 'esr_reference';
    }

    private function billingAddress(Tenant $tenant, Invoice $invoice, bool $managedSite): array
    {
        $member = $invoice->member;
        abort_unless((int) $member?->tenant_id === (int) $tenant->id, 409, trans('erpnext.errors.identity'));
        if ($managedSite && $member->billing_recipient_mode === 'representative') {
            $canonical = app(MemberBillingRecipientService::class);
            abort_unless($canonical->enabled($tenant), 422, trans('erpnext.errors.billing_recipient'));
            try {
                $identity = $canonical->identity($member);
            } catch (ValidationException) {
                abort(422, trans('erpnext.errors.billing_recipient'));
            }
            $addresses = app(ErpNextRepresentativeAddress::class);
            $address = $addresses->read($member, $identity);
            abort_unless($address, 422, trans('erpnext.recipient_address.missing'));
            $fields = ['address_title' => trim($identity['name']), 'address_line1' => $address->street,
                'address_line2' => $address->house_number ?? '', 'pincode' => $address->postal_code,
                'city' => $address->city, 'country' => 'Switzerland'];
            $hash = $addresses->fingerprint([$identity, $fields]);

            return ['fields' => $fields, 'name' => $fields['address_title'], 'hash' => $hash,
                'reference' => $this->configuration->reference($tenant, 'recipient-'.substr($hash, 0, 40), (int) $member->id)];
        }
        if ($managedSite && $member->billing_recipient_mode !== 'self' && $member->billing_recipient_id !== null) {
            $legacy = $member->billingRecipient;
            abort_unless($legacy?->active && (int) $legacy->tenant_id === (int) $tenant->id
                && $legacy->email_field === 'email', 422, trans('erpnext.errors.billing_recipient'));
        }
        abort_if($managedSite && $member->billing_representative_id !== null, 422, trans('erpnext.errors.billing_recipient'));
        abort_unless(trim((string) $member->street) !== '' && trim((string) $member->postal_code) !== ''
            && trim((string) $member->city) !== '' && $member->country?->code === 'CH'
            && (int) $member->country?->tenant_id === (int) $tenant->id, 422, trans('erpnext.errors.address'));

        $address = $managedSite ? [
            'address_line1' => trim((string) $member->street),
            'address_line2' => trim((string) $member->house_number),
        ] : [
            'address_line1' => trim($member->street.' '.$member->house_number),
        ];

        return ['fields' => $address + [
            'pincode' => (string) $member->postal_code,
            'city' => (string) $member->city,
            'country' => 'Switzerland',
        ], 'hash' => null, 'reference' => $this->configuration->reference($tenant, 'address', (int) $member->id),
            'name' => trim((string) ($member->company ?: $member->first_name.' '.$member->last_name))];
    }

    public function assertDeliveryRecipient(Tenant $tenant, Invoice $invoice): void
    {
        $config = $this->configuration->verifiedConnection($tenant);
        $row = self::query($tenant)->where('invoice_id', $invoice->id)->first();
        abort_unless(isset($config['site_id']) && (int) $invoice->tenant_id === (int) $tenant->id
            && $row?->remote_id && $row->origin === $config['origin'], 409, trans('erpnext.errors.identity'));
        $remote = $this->client->get($config, 'Sales Invoice', $row->remote_id);
        abort_unless(($remote['name'] ?? null) === $row->remote_id && ($remote['company'] ?? null) === $config['company']
            && ($remote['custom_clubunio_reference'] ?? null) === $row->reference
            && (string) ($remote['docstatus'] ?? '') === '1', 409, trans('erpnext.errors.identity'));
        $this->checkRecipient($config, $tenant, $invoice, $row, $remote, delivery: true);
    }

    private function checkRecipient(array $config, Tenant $tenant, Invoice $invoice, object $row, ?array $remote, bool $delivery = false): void
    {
        if (! $delivery && $remote && (string) ($remote['docstatus'] ?? '') !== '0') {
            return;
        }
        $recipient = $this->billingAddress($tenant, $invoice, true);
        abort_unless(($row->recipient_hash ?? null) === $recipient['hash'], 409, trans('erpnext.recipient_address.changed'));
        if ($remote === null) {
            return;
        }
        abort_unless(is_string($remote['customer_address'] ?? null) && $remote['customer_address'] !== '', 409, trans('erpnext.errors.identity'));
        $address = $this->client->get($config, 'Address', $remote['customer_address']);
        abort_unless(($address['custom_clubunio_reference'] ?? null) === $recipient['reference']
            && ($remote['customer'] ?? null) && collect($address['links'] ?? [])->contains(fn ($link) =>
                ($link['link_doctype'] ?? null) === 'Customer' && ($link['link_name'] ?? null) === $remote['customer']),
            409, trans('erpnext.errors.identity'));
        if ($recipient['hash'] !== null) {
            $customer = $this->client->get($config, 'Customer', $remote['customer']);
            abort_unless(($customer['custom_clubunio_reference'] ?? null) === $this->configuration->reference($tenant, 'member', (int) $invoice->member_id),
                409, trans('erpnext.errors.identity'));
        }
        foreach ($recipient['fields'] as $field => $value) {
            abort_unless((string) ($address[$field] ?? '') === $value, 409, trans('erpnext.errors.address'));
        }
    }

    private function lockAndAuthorize(Account $actor, Tenant $tenant, string $ability): void
    {
        Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'invoices', $ability);
        AccountingProvider::require($tenant, 'erpnext');
        if (in_array($ability, ['send', 'cancel'], true) && app(\App\ClubUnio\Integrations\Accounting\AccountingFrameworkGate::class)->enabled()) {
            app(\App\ClubUnio\Integrations\Accounting\AccountingConnections::class)->assertBound($tenant, 'erpnext');
        }
    }

    private function invoice(Tenant $tenant, int $id): Invoice
    {
        return Invoice::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
    }

}
