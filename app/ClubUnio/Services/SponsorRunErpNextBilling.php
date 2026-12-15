<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class SponsorRunErpNextBilling
{
    private const KEY = 'ERPNEXT_BILLING';

    public function __construct(private ErpNextConfiguration $configuration, private ErpNextClient $erp) {}

    public static function enabled(Tenant $tenant): bool
    {
        return AccountingProvider::current($tenant) === AccountingProvider::ERPNEXT
            && config('clubunio-erpnext.qrr_enabled') && app(ErpNextSites::class)->activeSite((int) $tenant->id) !== null;
    }

    public function authorize(Account $actor, Tenant $tenant, string $action): void
    {
        abort_unless(self::enabled($tenant), 404);
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'sponsor_runs', $action);
    }

    public function mapping(Tenant $tenant): array
    {
        $value = Setting::where('tenant_id', $tenant->id)->where('area', 'sponsor_run')
            ->where('key', self::KEY)->where('enabled', true)->value('encrypted_value');

        return $value === null ? [] : json_decode(Crypt::decryptString($value), true, 16, JSON_THROW_ON_ERROR);
    }

    public function saveMapping(Account $actor, Tenant $tenant, array $values): void
    {
        $this->authorize($actor, $tenant, 'approve');
        abort_unless(ErpNextConfiguration::canManage($actor, $tenant), 403);
        $data = Validator::make($values, ['item_code' => 'required|string|max:140', 'income_account' => 'required|string|max:140'],
            [], ['item_code' => trans('erpnext.fields.item_code'), 'income_account' => trans('erpnext.fields.income_account')])->validate();
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $data): void {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $tenant, 'approve');
            abort_unless(ErpNextConfiguration::canManage($actor, $tenant), 403);
            $site = $this->configuration->verifiedConnection($tenant);
            $mapping = ['site_id' => $site['site_id']] + $data;
            $this->verifyMapping($site, $mapping);
            $entry = Setting::where('tenant_id', $tenant->id)->where('area', 'sponsor_run')->where('key', self::KEY)->first()
                ?? new Setting;
            $entry->forceFill(['tenant_id' => $tenant->id, 'area' => 'sponsor_run', 'key' => self::KEY,
                'label' => 'erpnext.sponsor.mapping', 'enabled' => true, 'value_type' => 'string', 'is_secret' => false,
                'encrypted_value' => Crypt::encryptString(json_encode($mapping, JSON_THROW_ON_ERROR))])->save();
            DB::connection('clubunio')->table('clubora.setting_changes')->insert([
                'tenant_id' => $tenant->id, 'setting_id' => $entry->id, 'actor_id' => $actor->id,
            ]);
        });
    }

    public function prepare(Account $actor, Tenant $tenant, int $pledge): int
    {
        return DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $pledge): int {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $tenant, 'approve');
            $site = $this->configuration->verifiedConnection($tenant);
            $rows = app(SponsorRunBillingService::class)->table($tenant);
            $existing = (clone $rows)->where('pledge_id', $pledge)->first();
            if ($existing) {
                abort_unless($existing->erp_site_id === $site['site_id'], 409, trans('erpnext.errors.already_linked'));

                return (int) $existing->id;
            }
            $mapping = $this->mapping($tenant);
            $this->verifyMapping($site, $mapping);
            $source = app(SponsorRunService::class)->billingSource($actor, $tenant, $pledge);
            abort_unless($source['total_cents'] > 0, 409, trans('erpnext.errors.amount'));
            $this->recipient($source['recipient']);
            $id = $rows->insertGetId(['tenant_id' => $tenant->id, 'pledge_id' => $pledge, 'event_id' => $source['event_id'],
                'reference' => (string) Str::uuid(), 'connection_hash' => $this->siteHash($site),
                'configuration_hash' => $this->hash($mapping), 'erp_site_id' => $site['site_id'],
                'snapshot_encrypted' => Crypt::encryptString(json_encode($source + ['invoice_date' => now('Europe/Zurich')->toDateString(),
                    'mapping' => $mapping], JSON_THROW_ON_ERROR)), 'total_cents' => $source['total_cents'], 'created_by' => $actor->id]);
            $this->audit($actor, $tenant, $id, 'erpnext_prepare', 'prepared');

            return $id;
        });
    }

    public function execute(Account $actor, Tenant $tenant, int $id, int $revision, string $operation): void
    {
        $permission = match ($operation) {
            'create-draft' => 'approve', 'issue' => 'send', 'cancel' => 'cancel', 'sync' => 'sync',
            default => abort(422),
        };
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $revision, $operation, $permission): void {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $this->authorize($actor, $tenant, $permission);
            $query = app(SponsorRunBillingService::class)->table($tenant)->where('id', $id)->whereNotNull('erp_site_id');
            $row = (clone $query)->lockForUpdate()->first() ?? abort(404);
            abort_unless((int) $row->revision === $revision, 409, trans('erpnext.errors.action_state'));
            $site = $this->configuration->verifiedConnection($tenant);
            abort_unless($row->erp_site_id === $site['site_id'] && hash_equals($row->connection_hash, $this->siteHash($site)),
                409, trans('erpnext.errors.destination'));
            $snapshot = json_decode(Crypt::decryptString($row->snapshot_encrypted), true, 32, JSON_THROW_ON_ERROR);
            $reference = $this->configuration->reference($tenant, 'sponsor-invoice', $id);
            $remote = $row->erp_remote_id ? $this->erp->get($site, 'Sales Invoice', $row->erp_remote_id)
                : $this->erp->find($site, 'Sales Invoice', $reference);
            if ($operation === 'create-draft' || $operation === 'issue') {
                $mapping = $this->mapping($tenant);
                $this->verifyMapping($site, $mapping);
                abort_unless(hash_equals($row->configuration_hash, $this->hash($mapping)), 409, trans('erpnext.sponsor.mapping_changed'));
                $fresh = app(SponsorRunService::class)->billingSource($actor, $tenant, (int) $row->pledge_id);
                abort_unless($fresh === array_intersect_key($snapshot, $fresh), 409, trans('erpnext.sponsor.source_changed'));
            }
            if ($operation === 'create-draft' && $remote === null) {
                abort_unless($row->state === 'prepared', 409, trans('erpnext.errors.action_state'));
                $identity = $this->party($site, $tenant, $id, $snapshot['recipient']);
                $due = CarbonImmutable::parse($snapshot['invoice_date'])->addDays((int) $site['due_days'])->toDateString();
                $qr = ErpNextQrReference::fromInvoiceReference($reference);
                $remote = $this->erp->create($site, 'Sales Invoice', $identity + [
                    'docstatus' => 0, 'custom_clubunio_reference' => $reference, 'company' => $site['company'],
                    'company_address' => $site['company_address'], 'currency' => 'CHF', 'conversion_rate' => 1,
                    'posting_date' => $snapshot['invoice_date'], 'due_date' => $due, 'disable_rounded_total' => 1,
                    'ignore_pricing_rule' => 1, 'taxes_and_charges' => '', 'taxes' => [],
                    'custom_clubunio_qrr' => $qr, 'esr_reference_code' => $qr,
                    'items' => [['item_code' => $mapping['item_code'], 'income_account' => $mapping['income_account'],
                        'qty' => 1, 'rate' => app(InvoiceWorkflowService::class)->decimal((int) $row->total_cents),
                        'description' => htmlspecialchars($snapshot['event_title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')]],
                ]);
            }
            abort_unless($remote !== null, 409, trans('erpnext.errors.pending'));
            $this->verifyInvoice($site, $tenant, $row, $snapshot, $reference, $remote);
            if (in_array($operation, ['issue', 'cancel'], true)) {
                $target = $operation === 'issue' ? 1 : 2;
                $allowed = $operation === 'issue' ? ['draft', 'issued'] : ['issued', 'cancelled'];
                abort_unless(in_array($row->state, $allowed, true), 409, trans('erpnext.errors.action_state'));
                $result = $this->erp->sponsorInvoiceAction($site, ['operation' => $operation, 'document' => $remote['name'],
                    'reference' => $reference, 'company' => $site['company'], 'total_cents' => (int) $row->total_cents]);
                abort_unless(($result['document'] ?? null) === $remote['name'] && ($result['reference'] ?? null) === $reference
                    && ($result['docstatus'] ?? null) === $target, 409, trans('erpnext.errors.identity'));
                $remote = $this->erp->get($site, 'Sales Invoice', $remote['name']);
                $this->verifyInvoice($site, $tenant, $row, $snapshot, $reference, $remote);
                abort_unless((string) $remote['docstatus'] === (string) $target, 409, trans('erpnext.errors.action_state'));
            }
            $state = match (ErpNextClient::documentState($remote, (int) $row->total_cents)) {
                'open' => 'issued', 'part_paid' => 'partial', 'paid' => 'paid', 'cancelled' => 'cancelled', default => 'draft',
            };
            $outstanding = in_array($state, ['draft', 'cancelled'], true) ? null : ErpNextClient::moneyCents($remote['outstanding_amount']);
            abort_if($outstanding !== null && ($outstanding < 0 || $outstanding > (int) $row->total_cents),
                409, trans('erpnext.errors.amount'));
            $query->update(['erp_remote_id' => $remote['name'], 'state' => $state, 'erp_remaining_cents' => $outstanding,
                'last_operation' => 'erpnext_'.$operation, 'revision' => $revision + 1, 'updated_at' => now()]);
            $this->audit($actor, $tenant, $id, 'erpnext_'.$operation, $state);
        });
    }

    private function verifyMapping(array $site, array $mapping): void
    {
        abort_unless(isset($site['site_id'], $mapping['site_id'], $mapping['item_code'], $mapping['income_account'])
            && $site['site_id'] === $mapping['site_id'], 409, trans('erpnext.sponsor.mapping_changed'));
        $expected = ['company' => $site['company'], 'item_code' => $mapping['item_code'], 'income_account' => $mapping['income_account']];
        $confirmed = $this->erp->sponsorMapping($site, $expected);
        abort_unless(($confirmed['company'] ?? null) === $expected['company'] && ($confirmed['item_code'] ?? null) === $expected['item_code']
            && ($confirmed['income_account'] ?? null) === $expected['income_account'],
            409, trans('erpnext.sponsor.mapping_changed'));
    }

    public function pdf(Account $actor, Tenant $tenant, int $id)
    {
        $this->authorize($actor, $tenant, 'view');
        $this->authorize($actor, $tenant, 'download');
        $site = $this->configuration->verifiedConnection($tenant);
        $row = app(SponsorRunBillingService::class)->table($tenant)->where('id', $id)
            ->where('erp_site_id', $site['site_id'])->whereIn('state', ['issued', 'partial', 'paid'])->first() ?? abort(404);
        abort_unless($row->erp_remote_id && hash_equals($row->connection_hash, $this->siteHash($site)), 409, trans('erpnext.errors.destination'));
        $reference = $this->configuration->reference($tenant, 'sponsor-invoice', $id);
        $snapshot = json_decode(Crypt::decryptString($row->snapshot_encrypted), true, 32, JSON_THROW_ON_ERROR);
        $remote = $this->erp->get($site, 'Sales Invoice', $row->erp_remote_id);
        $this->verifyInvoice($site, $tenant, $row, $snapshot, $reference, $remote);
        $result = $this->erp->invoicePdf($site, [
            'document' => $row->erp_remote_id, 'reference' => $reference, 'company' => $site['company'],
            'total_cents' => (int) $row->total_cents, 'qr_reference' => ErpNextQrReference::fromInvoiceReference($reference),
            'language' => str_starts_with(app()->getLocale(), 'en') ? 'en' : 'de',
        ]);
        $content = $result['content'] ?? null;
        $bytes = is_string($content) && strlen($content) <= 28_000_000 ? base64_decode($content, true) : false;
        abort_unless(($result['document'] ?? null) === $row->erp_remote_id && ($result['reference'] ?? null) === $reference
            && $bytes !== false && str_starts_with($bytes, '%PDF-') && strlen($bytes) <= 20_000_000,
            502, trans('erpnext.errors.pdf_unavailable'));

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Length' => strlen($bytes),
            'Content-Disposition' => 'inline; filename="Sponsor-'.$id.'.pdf"', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'SAMEORIGIN']);
    }

    private function recipient(array $data): array
    {
        $name = trim((string) ($data['type'] === 'company' ? $data['company'] : $data['first_name'].' '.$data['last_name']));
        abort_unless($name !== '' && mb_strlen($name) <= 140 && ($data['country'] ?? null) === 'CH'
            && preg_match('/\A[1-9][0-9]{3}\z/D', $data['postal_code']) && trim($data['street']) !== '' && trim($data['city']) !== '',
            422, trans('erpnext.errors.address'));

        return ['name' => $name, 'customer_type' => $data['type'] === 'company' ? 'Company' : 'Individual',
            'address' => ['address_line1' => trim($data['street']), 'address_line2' => trim($data['house_number'] ?? ''),
                'pincode' => $data['postal_code'], 'city' => trim($data['city']), 'country' => 'Switzerland']];
    }

    private function party(array $site, Tenant $tenant, int $id, array $snapshot, bool $create = true): array
    {
        $recipient = $this->recipient($snapshot);
        $customerRef = $this->configuration->reference($tenant, 'sponsor-customer', $id);
        $customer = $this->erp->find($site, 'Customer', $customerRef);
        if ($customer === null && $create) {
            $customer = $this->erp->create($site, 'Customer', [
                'custom_clubunio_reference' => $customerRef, 'customer_name' => $recipient['name'],
                'customer_type' => $recipient['customer_type'], 'customer_group' => $site['customer_group'], 'territory' => $site['territory'],
            ]);
        }
        abort_unless(($customer['custom_clubunio_reference'] ?? null) === $customerRef && !empty($customer['name'])
            && ($customer['customer_name'] ?? null) === $recipient['name'] && ($customer['customer_type'] ?? null) === $recipient['customer_type'],
            409, trans('erpnext.errors.identity'));
        $addressRef = $this->configuration->reference($tenant, 'sponsor-address', $id);
        $address = $this->erp->find($site, 'Address', $addressRef);
        if ($address === null && $create) {
            $address = $this->erp->create($site, 'Address', $recipient['address'] + [
                'custom_clubunio_reference' => $addressRef, 'address_title' => $recipient['name'], 'address_type' => 'Billing',
                'links' => [['link_doctype' => 'Customer', 'link_name' => $customer['name']]],
            ]);
        }
        abort_unless(($address['custom_clubunio_reference'] ?? null) === $addressRef && !empty($address['name'])
            && collect($address['links'] ?? [])->contains(fn ($link) => ($link['link_doctype'] ?? null) === 'Customer'
                && ($link['link_name'] ?? null) === $customer['name']), 409, trans('erpnext.errors.identity'));
        foreach ($recipient['address'] as $name => $value) {
            abort_unless((string) ($address[$name] ?? '') === $value, 409, trans('erpnext.errors.address'));
        }

        return ['customer' => $customer['name'], 'customer_address' => $address['name']];
    }

    private function verifyInvoice(array $site, Tenant $tenant, object $row, array $source, string $reference, array $remote): void
    {
        $party = $this->party($site, $tenant, (int) $row->id, $source['recipient'], create: false);
        $qr = ErpNextQrReference::fromInvoiceReference($reference);
        $item = $remote['items'][0] ?? [];
        abort_unless(is_string($remote['name'] ?? null) && preg_match('/\A[A-Za-z0-9_.-]{1,140}\z/D', $remote['name'])
            && (!$row->erp_remote_id || $row->erp_remote_id === $remote['name'])
            && ($remote['custom_clubunio_reference'] ?? null) === $reference && ($remote['company'] ?? null) === $site['company']
            && ($remote['currency'] ?? null) === 'CHF' && ($remote['customer'] ?? null) === $party['customer']
            && ($remote['customer_address'] ?? null) === $party['customer_address'] && ($remote['custom_clubunio_qrr'] ?? null) === $qr
            && ($remote['esr_reference_code'] ?? null) === $qr && empty($remote['taxes']) && empty($remote['is_return'])
            && ErpNextClient::moneyCents($remote['grand_total'] ?? null) === (int) $row->total_cents
            && count($remote['items'] ?? []) === 1 && ($item['item_code'] ?? null) === $source['mapping']['item_code']
            && ($item['income_account'] ?? null) === $source['mapping']['income_account'],
            409, trans('erpnext.errors.identity'));
    }

    private function siteHash(array $site): string
    {
        return $this->hash([$site['site_id'], $site['origin'], $site['company']]);
    }

    private function hash(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function audit(Account $actor, Tenant $tenant, int $id, string $action, string $state): void
    {
        DB::connection('clubunio')->table('clubora.sponsor_run_billing_audit')->insert([
            'tenant_id' => $tenant->id, 'invoice_id' => $id, 'actor_id' => $actor->id, 'action' => $action, 'state' => $state,
        ]);
    }
}
