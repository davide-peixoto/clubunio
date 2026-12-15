<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingBalances;
use App\ClubUnio\Services\ErpNextConfiguration;
use App\ClubUnio\Services\ErpNextInvoiceMapping;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use App\ClubUnio\Services\ErpNextInvoiceDeliveryTrial;
use App\ClubUnio\Services\ErpNextInvoiceSmtpSink;
use App\ClubUnio\Services\ErpNextQrReference;
use App\ClubUnio\Services\ErpNextStatusReconciliation;
use App\ClubUnio\Services\InvoicePdfService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class ErpNextInvoiceTransferTest extends TestCase
{
    private Tenant $tenant;

    private Account $actor;

    private array $remote = [];

    private bool $loseFirstInvoiceResponse = true;

    private bool $remoteUnavailable = false;

    private bool $loseIssueResponse = false;

    private bool $loseCreditResponse = false;

    private bool $changeCreditReceipt = false;

    private bool $useNativeInvoiceId = false;

    private ?string $badPdf = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'clubunio-erpnext.enabled' => true,
            'clubunio-erpnext.origin' => 'https://erp.example.test',
            'clubunio-erpnext.namespace' => 'test',
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        ]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        foreach ([
            'tenants' => 'id INTEGER PRIMARY KEY, active BOOLEAN, slug TEXT, accounting_provider TEXT',
            'accounts' => 'id INTEGER PRIMARY KEY, active BOOLEAN, api_only BOOLEAN, password TEXT',
            'tenant_accounts' => 'tenant_id INTEGER, account_id INTEGER, role TEXT',
            'tenant_settings' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, area TEXT, key TEXT, label TEXT, enabled BOOLEAN, value_type TEXT, is_secret BOOLEAN, encrypted_value TEXT, created_at TEXT, updated_at TEXT',
            'setting_changes' => 'tenant_id INTEGER, setting_id INTEGER, actor_id INTEGER',
            'members' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, first_name TEXT, last_name TEXT, company TEXT, street TEXT, house_number TEXT, postal_code TEXT, city TEXT, country_id INTEGER',
            'countries' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, code TEXT',
            'invoice_workflow_statuses' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, code TEXT',
            'invoices' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, member_id INTEGER, workflow_status_id INTEGER, created_at TEXT, revision INTEGER, active BOOLEAN, tax_mode TEXT, cash_rounding BOOLEAN, legacy_id INTEGER, bexio_invoice_id INTEGER',
            'invoice_lines' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, invoice_id INTEGER, description TEXT, net_amount NUMERIC, active BOOLEAN',
            'erpnext_invoice_transfers' => 'tenant_id INTEGER, invoice_id INTEGER PRIMARY KEY, reference TEXT UNIQUE, origin TEXT, total_cents INTEGER, remote_id TEXT, state TEXT DEFAULT \'pending\', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT, last_status_attempt_at TEXT, status_sync_failed BOOLEAN DEFAULT FALSE',
            'bexio_sandbox_dispatches' => 'tenant_id INTEGER, invoice_id INTEGER, kind TEXT',
            'object_changes' => 'tenant_id INTEGER, actor_id INTEGER, object_type TEXT, object_id INTEGER, before_value TEXT, after_value TEXT',
        ] as $table => $columns) {
            $db->statement('CREATE TABLE clubora.'.$table.' ('.$columns.')');
        }
        $this->insert('tenants', ['id' => 1, 'active' => true, 'slug' => 'club-1', 'accounting_provider' => 'erpnext']);
        $this->insert('tenants', ['id' => 2, 'active' => true, 'slug' => 'club-2', 'accounting_provider' => 'erpnext']);
        $this->insert('accounts', ['id' => 1, 'active' => true, 'api_only' => false, 'password' => 'fixture']);
        $this->insert('tenant_accounts', ['account_id' => 1, 'tenant_id' => 1, 'role' => 'admin']);
        $this->insert('tenant_accounts', ['account_id' => 1, 'tenant_id' => 2, 'role' => 'admin']);
        $this->insert('invoice_workflow_statuses', ['id' => 1, 'tenant_id' => 1, 'code' => 'released']);
        $this->insert('members', ['id' => 1, 'tenant_id' => 1, 'first_name' => 'Synthetic', 'last_name' => 'Member',
            'street' => 'Teststrasse', 'house_number' => '1', 'postal_code' => '4000', 'city' => 'Basel', 'country_id' => 1]);
        $this->insert('countries', ['id' => 1, 'tenant_id' => 1, 'code' => 'CH']);
        foreach ([1, 2] as $id) {
            $this->insert('invoices', ['id' => $id, 'tenant_id' => 1, 'member_id' => 1, 'workflow_status_id' => 1,
                'created_at' => '2026-11-16 12:00:00', 'revision' => 1, 'active' => true, 'tax_mode' => 'exempt', 'cash_rounding' => true]);
            $this->insert('invoice_lines', ['id' => $id, 'tenant_id' => 1, 'invoice_id' => $id, 'description' => 'Dues', 'net_amount' => 87.51, 'active' => true]);
        }
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        app(ErpNextConfiguration::class)->save($this->actor, $this->tenant, [
            'company' => 'Sandbox', 'company_address' => 'Sandbox-Billing', 'territory' => 'Switzerland',
            'customer_group' => 'Individual', 'item_code' => 'DUES', 'income_account' => 'Membership',
            'due_days' => 30, 'api_key' => 'fixture-key', 'api_secret' => 'fixture-secret',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://erp.example.test/*' => $this->handleRemote(...)]);
    }

    public function test_enabled_framework_binding_is_required_by_real_transfer_before_creating_a_draft(): void
    {
        config(['clubunio-integration-platform.enabled' => true, 'clubunio-accounting-framework.enabled' => true]);
        $this->app->instance(\App\ClubUnio\Integrations\Accounting\AccountingConnections::class, new class {
            public function assertBound(Tenant $tenant, string $provider): void { abort(409, 'stale_accounting_binding'); }
        });
        $this->reject(fn () => app(ErpNextInvoiceTransferService::class)->transfer($this->actor, $this->tenant, 1, 1), 409);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.erpnext_invoice_transfers')->count());
        Http::assertNothingSent();
    }

    public function test_lost_response_resumes_existing_draft_and_second_invoice_has_unique_id(): void
    {
        $service = app(ErpNextInvoiceTransferService::class);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 503);
        $this->assertSame('pending', $service::query($this->tenant)->where('invoice_id', 1)->value('state'));
        $first = $service->transfer($this->actor, $this->tenant, 1, 1);
        $second = $service->transfer($this->actor, $this->tenant, 2, 1);
        $this->assertSame('draft', $first->state);
        $this->assertSame('draft', $second->state);
        $this->assertNotSame($first->remote_id, $second->remote_id);
        $this->assertNotSame($first->reference, $second->reference);
        $this->assertCount(1, $this->remote['Customer']);
        $this->assertCount(1, $this->remote['Address']);
        $this->assertCount(2, $this->remote['Sales Invoice']);
        $this->remote['Sales Invoice'][$first->remote_id]['docstatus'] = 1;
        foreach ([8750 => 'open', 1500 => 'part_paid', 0 => 'paid'] as $outstanding => $state) {
            $this->remote['Sales Invoice'][$first->remote_id]['outstanding_amount'] = $outstanding / 100;
            $this->assertSame($state, $service->refresh($this->actor, $this->tenant, 1)->state);
        }
        $this->assertStringNotContainsString('fixture-secret', DB::connection('clubunio')->table('clubora.tenant_settings')->value('encrypted_value'));
    }

    public function test_other_tenant_and_disabled_provider_cannot_export(): void
    {
        $service = app(ErpNextInvoiceTransferService::class);
        $this->reject(fn () => $service->transfer($this->actor, Tenant::findOrFail(2), 1, 1), 404);
        DB::connection('clubunio')->table('clubora.tenants')->where('id', 1)->update(['accounting_provider' => 'none']);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 409);
        Http::assertNothingSent();
    }

    public function test_status_reconciliation_only_reads_and_retries_failed_checks(): void
    {
        $service = app(ErpNextInvoiceTransferService::class);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 503);
        $this->insert('erpnext_invoice_transfers', ['tenant_id' => 1, 'invoice_id' => 2, 'reference' => 'missing',
            'origin' => 'https://erp.example.test', 'total_cents' => 8750]);
        $priorRequests = Http::recorded()->count();
        $reconciliation = app(ErpNextStatusReconciliation::class);
        $this->assertSame(['confirmed' => 1, 'unconfirmed' => 1, 'failed' => 0, 'skipped' => 0], $reconciliation->run(20));
        $row = $service::query($this->tenant)->where('invoice_id', 1);
        $this->assertSame('draft', $row->value('state'));
        $remoteId = $row->value('remote_id');
        $this->remote['Sales Invoice'][$remoteId]['docstatus'] = 1;
        $this->remote['Sales Invoice'][$remoteId]['outstanding_amount'] = 0;
        $this->travel(5)->minutes();
        $this->remoteUnavailable = true;
        $this->assertSame(2, $reconciliation->run(20)['failed']);
        $this->assertTrue((bool) $row->value('status_sync_failed'));
        $this->assertSame('draft', $row->value('state'));
        $this->travel(5)->minutes();
        $this->remoteUnavailable = false;
        $this->assertSame(1, $reconciliation->run(20)['confirmed']);
        $this->assertFalse((bool) $row->value('status_sync_failed'));
        $this->assertSame('paid', $row->value('state'));
        $this->assertTrue(Http::recorded()->slice($priorRequests)->every(fn ($entry) => $entry[0]->method() === 'GET'));
        $priorRequests = Http::recorded()->count();
        $this->travel(5)->minutes();
        DB::connection('clubunio')->table('clubora.tenants')->where('id', 1)->update(['accounting_provider' => 'bexio']);
        $this->assertSame(['confirmed' => 0, 'unconfirmed' => 0, 'failed' => 0, 'skipped' => 0], $reconciliation->run(20));
        Http::assertSentCount($priorRequests);
    }

    public function test_confirmed_balance_preserves_partial_amounts_and_rejects_unverified_sources(): void
    {
        config(['clubunio-accounting-balances.enabled' => true]);
        $db = DB::connection('clubunio');
        foreach (['balance_observed_at TEXT', 'balance_state TEXT', 'balance_due_on TEXT', 'balance_remaining_cents INTEGER'] as $column) {
            $db->statement('ALTER TABLE clubora.erpnext_invoice_transfers ADD COLUMN '.$column);
        }
        $db->statement('CREATE TABLE clubora.bexio_balances (
            tenant_id INTEGER, object_type TEXT, object_id INTEGER, remote_id TEXT, remote_status TEXT,
            total_cents INTEGER, remaining_cents INTEGER, paid_cents INTEGER, credit_cents INTEGER,
            overpaid_cents INTEGER, observed_at TEXT
        )');
        $service = app(ErpNextInvoiceTransferService::class);
        $balances = app(AccountingBalances::class);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 503);
        $this->assertNull($balances->forInvoice($this->tenant, 1));
        $draft = $service->transfer($this->actor, $this->tenant, 1, 1);
        $this->assertSame(0, $balances->forInvoice($this->tenant, 1)['remaining_cents']);

        $this->remote['Sales Invoice'][$draft->remote_id]['docstatus'] = 1;
        $this->remote['Sales Invoice'][$draft->remote_id]['outstanding_amount'] = '15.01';
        $this->remote['Sales Invoice'][$draft->remote_id]['due_date'] = '2026-12-16';
        $service->refresh($this->actor, $this->tenant, 1);
        $open = $balances->forInvoice($this->tenant, 1);
        $this->assertSame('part_paid', $open['status']);
        $this->assertSame(1501, $open['remaining_cents']);
        $this->assertSame('2026-12-16', $open['due_on']);
        $this->assertNull($open['paid_cents']);
        $this->assertNull($balances->forInvoice(Tenant::findOrFail(2), 1));
        $this->remote['Sales Invoice'][$draft->remote_id]['outstanding_amount'] = '15.001';
        $service->refresh($this->actor, $this->tenant, 1);
        $this->assertNull($balances->forInvoice($this->tenant, 1)['remaining_cents']);

        $db->table('clubora.invoices')->where('id', 2)->update(['bexio_invoice_id' => 999]);
        $this->insert('bexio_balances', ['tenant_id' => 1, 'object_type' => 'invoice', 'object_id' => 2, 'remote_id' => '888',
            'remote_status' => '9', 'total_cents' => 6000, 'remaining_cents' => 0, 'paid_cents' => 6000, 'credit_cents' => 0,
            'overpaid_cents' => 0, 'observed_at' => '2026-11-16 12:00:00']);
        $this->assertNull($balances->forInvoice($this->tenant, 2)['remaining_cents']);
        $db->table('clubora.bexio_balances')->where('object_id', 2)->update(['remote_id' => '999']);
        $historical = $balances->forInvoice($this->tenant, 2);
        $this->assertSame('bexio', $historical['provider']);
        $this->assertSame(6000, $historical['paid_cents']);
    }

    public function test_managed_site_uses_onfuse_reference_and_structured_address_across_retries(): void
    {
        $this->useManagedSite();
        config(['clubunio-erpnext.qrr_enabled' => true]);
        $service = app(ErpNextInvoiceTransferService::class);
        DB::connection('clubunio')->statement('ALTER TABLE clubora.members ADD COLUMN billing_recipient_mode TEXT');
        DB::connection('clubunio')->table('clubora.members')->where('id', 1)->update(['billing_recipient_mode' => 'representative']);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 422);
        Http::assertNothingSent();
        $this->assertFalse($service::query($this->tenant)->where('invoice_id', 1)->exists());
        DB::connection('clubunio')->table('clubora.members')->where('id', 1)->update(['billing_recipient_mode' => 'self']);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 503);
        $address = $this->remote['Address']['Address-1'];
        $this->assertSame('Teststrasse', $address['address_line1']);
        $this->assertSame('1', $address['address_line2']);
        $draft = $this->remote['Sales Invoice']['Sales Invoice-1'];
        $expected = $draft['custom_clubunio_qrr'];
        $this->assertMatchesRegularExpression('/^\d{27}$/D', $expected);
        $this->assertSame($expected, $draft['esr_reference_code']);
        $this->assertArrayNotHasKey('esr_reference', $draft);
        $this->remote['Sales Invoice']['Sales Invoice-1']['esr_reference_code'] = 'unverified';
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 409);
        $this->assertSame('pending', $service::query($this->tenant)->where('invoice_id', 1)->value('state'));
        $this->remote['Sales Invoice']['Sales Invoice-1']['esr_reference_code'] = $expected;
        $this->assertSame('draft', $service->transfer($this->actor, $this->tenant, 1, 1)->state);

        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 2, 'issue'), 409);
        $this->reject(fn () => $service->act($this->actor, Tenant::findOrFail(2), 1, 1, 'issue'), 404);
        $this->remote['Sales Invoice']['Sales Invoice-1']['esr_reference_code'] = 'unverified';
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 1, 'issue'), 409);
        $this->assertSame(0, $this->remote['Sales Invoice']['Sales Invoice-1']['docstatus']);
        $this->remote['Sales Invoice']['Sales Invoice-1']['esr_reference_code'] = $expected;
        $this->loseIssueResponse = true;
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 1, 'issue'), 503);
        $this->assertSame('draft', $service::query($this->tenant)->where('invoice_id', 1)->value('state'));
        $this->assertSame('open', $service->act($this->actor, $this->tenant, 1, 1, 'issue')->state);
        $this->assertSame('open', $service->act($this->actor, $this->tenant, 1, 1, 'issue')->state);
        $this->remote['Sales Invoice']['Sales Invoice-1']['outstanding_amount'] = 37.50;
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 1, 'cancel'), 409);
        $this->assertSame(1, $this->remote['Sales Invoice']['Sales Invoice-1']['docstatus']);
        $this->remote['Sales Invoice']['Sales Invoice-1']['outstanding_amount'] = 87.50;
        $this->assertSame('cancelled', $service->act($this->actor, $this->tenant, 1, 1, 'cancel')->state);
        $this->assertSame('cancelled', $service->act($this->actor, $this->tenant, 1, 1, 'cancel')->state);
        $this->assertSame(2, DB::connection('clubunio')->table('clubora.object_changes')->where('object_id', 1)->count());
    }

    public function test_scheduled_member_sync_records_one_active_company_and_skips_inactive_and_unmanaged_members(): void
    {
        $siteId = $this->useManagedSite();
        $db = DB::connection('clubunio');
        foreach (['status_id INTEGER', 'archived_at TEXT', 'exit_date TEXT'] as $column) {
            $db->statement('ALTER TABLE clubora.members ADD COLUMN '.$column);
        }
        $db->statement('CREATE TABLE clubora.member_statuses (id INTEGER PRIMARY KEY, ends_membership BOOLEAN)');
        $db->statement('CREATE TABLE clubora.erpnext_member_links (site_id TEXT, tenant_id INTEGER, member_id INTEGER, kind TEXT, remote_id TEXT, attempted_at TEXT, failed BOOLEAN, confirmed_at TEXT)');
        $this->insert('member_statuses', ['id' => 1, 'ends_membership' => true]);
        $db->table('clubora.members')->where('id', 1)->update(['status_id' => 1]);
        $this->insert('members', ['id' => 2, 'tenant_id' => 1, 'company' => 'Synthetic company']);
        $this->insert('members', ['id' => 3, 'tenant_id' => 1, 'first_name' => 'Archived', 'archived_at' => '2026-12-01']);
        $this->insert('members', ['id' => 4, 'tenant_id' => 2, 'first_name' => 'Other club']);

        $this->artisan('clubunio:erpnext-sync-members', ['--limit' => 1])->assertSuccessful();
        $link = $db->table('clubora.erpnext_member_links')->sole();
        $this->assertSame([$siteId, 1, 2, 'Customer', 'Customer-1'], [
            $link->site_id, $link->tenant_id, $link->member_id, $link->kind, $link->remote_id,
        ]);
        $this->assertSame('Synthetic company', $this->remote['Contact']['Contact-1']['first_name']);
        $requests = Http::recorded()->count();
        $this->artisan('clubunio:erpnext-sync-members')->assertSuccessful();
        Http::assertSentCount($requests);
    }

    public function test_mapped_article_and_inclusive_swiss_tax_are_verified_before_posting(): void
    {
        $this->useManagedSite();
        $this->loseFirstInvoiceResponse = false;
        $db = DB::connection('clubunio');
        $db->statement('ALTER TABLE clubora.erpnext_invoice_transfers ADD COLUMN fiscal_snapshot TEXT');
        $db->statement('ALTER TABLE clubora.invoice_lines ADD COLUMN tax_snapshot TEXT');
        $db->statement('ALTER TABLE clubora.invoice_lines ADD COLUMN bexio_product_id TEXT');
        $db->statement('ALTER TABLE clubora.invoice_lines ADD COLUMN erpnext_article_code TEXT');
        $db->table('clubora.invoices')->where('id', 1)->update(['tax_mode' => 'inclusive']);
        $db->table('clubora.invoice_lines')->where('id', 1)->update([
            'net_amount' => 108.10,
            'bexio_product_id' => '63',
            'tax_snapshot' => json_encode(['code' => 'T81', 'type' => 'sales_tax', 'rate_basis_points' => 810], JSON_THROW_ON_ERROR),
        ]);
        $service = app(ErpNextInvoiceTransferService::class);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 422);
        Http::assertNothingSent();
        $configuration = app(ErpNextConfiguration::class);
        $configuration->save($this->actor, $this->tenant, $configuration->connection($this->tenant) + [
            'output_tax_account' => 'VAT Output',
            'tax_mappings' => [[
                'source_code' => 'T81', 'type' => 'sales_tax', 'rate_basis_points' => 810,
                'template' => 'Swiss Standard', 'valid_from' => '2026-01-01', 'valid_until' => '2026-11-15',
            ]],
            'article_mappings' => [['source_id' => '63', 'item_code' => 'CLU-FIXTURE', 'income_account' => 'Sales']],
        ]);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 422);
        Http::assertNothingSent();
        $config = $configuration->connection($this->tenant);
        $config['tax_mappings'][0]['valid_until'] = '2099-12-31';
        $config['article_mappings'][] = ['item_code' => 'CLU-ERP-NATIVE', 'income_account' => 'Sales'];
        $configuration->save($this->actor, $this->tenant, $config);
        $db->table('clubora.invoice_lines')->where('id', 1)->update(['net_amount' => 108.11]);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 422);
        Http::assertNothingSent();
        $db->table('clubora.invoice_lines')->where('id', 1)->update(['net_amount' => 108.10]);
        $draft = $service->transfer($this->actor, $this->tenant, 1, 1);
        $this->assertSame('draft', $draft->state);
        $this->assertSame(810, json_decode($draft->fiscal_snapshot, true, flags: JSON_THROW_ON_ERROR)['tax_cents']);
        $doc = &$this->remote['Sales Invoice'][$draft->remote_id];
        $this->assertSame('CLU-FIXTURE', $doc['items'][0]['item_code']);
        $this->assertSame('Swiss Standard', $doc['items'][0]['item_tax_template']);
        $doc['items'][0]['item_tax_rate'] = '{"VAT Output":2.6}';
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 1, 'issue'), 409);
        $this->assertSame(0, $doc['docstatus']);
        $doc['items'][0]['item_tax_rate'] = '{"VAT Output":8.1}';
        $this->assertSame('open', $service->act($this->actor, $this->tenant, 1, 1, 'issue')->state);
        $this->assertSame('cancelled', $service->act($this->actor, $this->tenant, 1, 1, 'cancel')->state);

        $db->table('clubora.invoices')->where('id', 2)->update(['tax_mode' => 'inclusive']);
        $invoice = Invoice::findOrFail(2);
        $mapping = app(ErpNextInvoiceMapping::class);
        $config = $mapping->editorConfig($this->tenant);
        $taxKey = array_key_first($mapping->taxOptions($config, $invoice));
        $taxSnapshot = $mapping->editorTaxSnapshot($config, $invoice, $taxKey);
        $this->assertSame('erpnext', $taxSnapshot['provider']);
        $db->table('clubora.invoice_lines')->where('id', 2)->update([
            'net_amount' => 108.10, 'erpnext_article_code' => 'CLU-ERP-NATIVE',
            'tax_snapshot' => json_encode($taxSnapshot, JSON_THROW_ON_ERROR),
        ]);
        $nativeDraft = $service->transfer($this->actor, $this->tenant, 2, 1);
        $this->assertSame('draft', $nativeDraft->state);
        $this->assertSame('CLU-ERP-NATIVE', $this->remote['Sales Invoice'][$nativeDraft->remote_id]['items'][0]['item_code']);
    }

    public function test_company_invoice_uses_current_approved_representative_address_without_changing_debtor(): void
    {
        $this->useManagedSite();
        config(['clubunio-representatives.enabled' => true, 'clubunio-representatives.tenant_ids' => [1]]);
        $db = DB::connection('clubunio');
        foreach (['billing_recipient_mode TEXT', 'billing_representative_id INTEGER', 'archived_at TEXT'] as $column) {
            $db->statement('ALTER TABLE clubora.members ADD COLUMN '.$column);
        }
        $db->statement('ALTER TABLE clubora.erpnext_invoice_transfers ADD COLUMN recipient_hash TEXT');
        $db->statement('CREATE TABLE clubora.canonical_contacts (id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT, email TEXT)');
        $db->statement('CREATE TABLE clubora.representative_relation_types (id INTEGER PRIMARY KEY, tenant_id INTEGER, active BOOLEAN)');
        $db->statement('CREATE TABLE clubora.member_representatives (id INTEGER PRIMARY KEY, tenant_id INTEGER, member_id INTEGER, contact_id INTEGER, relation_type_id INTEGER, state TEXT, is_legal BOOLEAN, approved_by INTEGER, approved_at TEXT, valid_from TEXT, valid_until TEXT)');
        $db->statement('CREATE TABLE clubora.erpnext_representative_addresses (tenant_id INTEGER, member_id INTEGER, representative_id INTEGER, identity_hash TEXT, street TEXT, house_number TEXT, postal_code TEXT, city TEXT, updated_at TEXT, created_at TEXT)');
        $db->table('clubora.members')->where('id', 1)->update(['company' => 'ClubUnio Company',
            'billing_recipient_mode' => 'representative', 'billing_representative_id' => 8]);
        $this->insert('canonical_contacts', ['id' => 6, 'tenant_id' => 1, 'name' => 'Approved Representative', 'email' => 'rep@example.test']);
        $this->insert('representative_relation_types', ['id' => 2, 'tenant_id' => 1, 'active' => true]);
        $this->insert('member_representatives', ['id' => 8, 'tenant_id' => 1, 'member_id' => 1, 'contact_id' => 6,
            'relation_type_id' => 2, 'state' => 'approved', 'is_legal' => true, 'approved_by' => 1, 'approved_at' => '2026-11-01 12:00:00']);
        $service = app(ErpNextInvoiceTransferService::class);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 422);
        Http::assertNothingSent();
        $member = \App\ClubUnio\Models\Member::findOrFail(1);
        $identity = app(\App\ClubUnio\Services\MemberBillingRecipientService::class)->identity($member);
        $addresses = app(\App\ClubUnio\Services\ErpNextRepresentativeAddress::class);
        $data = ['street' => 'Postalweg', 'house_number' => '8', 'postal_code' => '8000', 'city' => 'Zürich'];
        $addresses->save($this->actor, $this->tenant, 1, $data + ['version' => $addresses->formVersion($member, $identity, null)]);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 1), 503);
        $confirmed = $service->transfer($this->actor, $this->tenant, 1, 1);
        $this->assertSame('ClubUnio Company', $this->remote['Customer']['Customer-1']['customer_name']);
        $this->assertSame('Company', $this->remote['Customer']['Customer-1']['customer_type']);
        $this->assertSame('Approved Representative', $this->remote['Address']['Address-1']['address_title']);
        $this->assertSame('Postalweg', $this->remote['Address']['Address-1']['address_line1']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $confirmed->recipient_hash);
        $db->table('clubora.member_representatives')->where('id', 8)->update(['state' => 'revoked']);
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 1, 'issue'), 422);
        $this->assertSame(0, $this->remote['Sales Invoice']['Sales Invoice-1']['docstatus']);
    }

    public function test_managed_invoice_pdf_requires_authorized_verified_posted_invoice_and_returns_private_document(): void
    {
        $siteId = $this->useManagedSite();
        config(['clubunio-erpnext.qrr_enabled' => true]);
        app()->setLocale('en');
        $invoice = Invoice::findOrFail(1);
        $pdf = app(InvoicePdfService::class);
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/documents/invoices/1/erpnext/pdf'));
        $this->assertSame('clubunio.workspace.invoices.pdf', $route->getName());
        $this->assertSame('local', $pdf->preferredSource($this->tenant, $invoice));
        $reference = app(ErpNextConfiguration::class)->reference($this->tenant, 'invoice', 1);
        $remoteId = 'ACC-SINV-2026-00001';
        $this->remote['Sales Invoice'][$remoteId] = ['name' => $remoteId, 'company' => 'Sandbox', 'custom_clubunio_reference' => $reference];
        $this->insert('erpnext_invoice_transfers', ['tenant_id' => 1, 'invoice_id' => 1, 'reference' => $reference,
            'origin' => ErpNextSites::origin($siteId), 'total_cents' => 8750, 'remote_id' => $remoteId, 'state' => 'draft']);
        $requests = Http::recorded()->count();
        $this->reject(fn () => $pdf->openErpNext($this->actor, $this->tenant, 1), 404);
        $this->reject(fn () => $pdf->openErpNext($this->actor, Tenant::findOrFail(2), 1), 404);
        Http::assertSentCount($requests);
        ErpNextInvoiceTransferService::query($this->tenant)->where('invoice_id', 1)->update(['state' => 'open']);
        $this->assertSame('erpnext', $pdf->preferredSource($this->tenant, $invoice));

        $preview = $pdf->openErpNext($this->actor, $this->tenant, 1);
        $this->assertSame('application/pdf', $preview->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline;', $preview->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.7 fixture', $preview->getContent());
        $download = $pdf->openErpNext($this->actor, $this->tenant, 1, true);
        $this->assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));

        ErpNextInvoiceTransferService::query($this->tenant)->where('invoice_id', 1)->update(['state' => 'credited']);
        $this->assertSame('erpnext', $pdf->preferredSource($this->tenant, $invoice));
        $this->assertSame('%PDF-1.7 fixture', $pdf->openErpNext($this->actor, $this->tenant, 1)->getContent());

        $this->badPdf = 'reference';
        $this->reject(fn () => $pdf->openErpNext($this->actor, $this->tenant, 1), 409);
        $this->badPdf = 'content';
        $this->reject(fn () => $pdf->openErpNext($this->actor, $this->tenant, 1), 502);
        $requests = Http::recorded()->count();
        DB::connection('clubunio')->table('clubora.invoices')->where('id', $invoice->id)->update(['bexio_invoice_id' => 577]);
        $this->assertSame('bexio', $pdf->preferredSource($this->tenant, $invoice->refresh()));
        $this->reject(fn () => $pdf->openErpNext($this->actor, $this->tenant, 1), 404);
        Http::assertSentCount($requests);
    }

    public function test_managed_credit_survives_lost_post_response_and_remains_distinct_from_payment(): void
    {
        $this->useManagedSite();
        $db = DB::connection('clubunio');
        $db->statement('ALTER TABLE clubora.erpnext_invoice_transfers ADD COLUMN credit_requested_on TEXT');
        $db->statement('ALTER TABLE clubora.erpnext_invoice_transfers ADD COLUMN credit_remote_id TEXT');
        $this->loseFirstInvoiceResponse = false;
        $service = app(ErpNextInvoiceTransferService::class);
        $service->transfer($this->actor, $this->tenant, 1, 1);
        $service->act($this->actor, $this->tenant, 1, 1, 'issue');
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 2), 409);

        $this->loseCreditResponse = true;
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 1), 503);
        $query = $service::query($this->tenant)->where('invoice_id', 1);
        $this->assertSame('open', (clone $query)->value('state'));
        $this->assertNotNull((clone $query)->value('credit_requested_on'));
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 1, 'cancel'), 409);

        $this->travel(1)->days();
        $this->assertSame('credited', $service->credit($this->actor, $this->tenant, 1, 1)->state);
        $this->assertSame('Credit-1', $service->refresh($this->actor, $this->tenant, 1)->credit_remote_id);
        $this->assertSame('credited', $service->credit($this->actor, $this->tenant, 1, 1)->state);
        $this->assertCount(2, $this->remote['Sales Invoice']);
    }

    public function test_dev_invoice_delivery_and_overdue_reminder_capture_the_pdf_only_once_each(): void
    {
        $this->useManagedSite();
        $this->useNativeInvoiceId = true;
        config(['clubunio-accounting-balances.enabled' => true, 'clubunio-erpnext.qrr_enabled' => true]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00', 'Europe/Zurich'));
        app()->setLocale('en');
        $db = DB::connection('clubunio');
        foreach (['balance_observed_at TEXT', 'balance_state TEXT', 'balance_due_on TEXT', 'balance_remaining_cents INTEGER'] as $column) {
            $db->statement('ALTER TABLE clubora.erpnext_invoice_transfers ADD COLUMN '.$column);
        }
        foreach (['username TEXT', 'preferred_locale TEXT'] as $column) {
            $db->statement('ALTER TABLE clubora.accounts ADD COLUMN '.$column);
        }
        $db->statement('ALTER TABLE clubora.members ADD COLUMN email TEXT');
        $db->table('clubora.members')->where('id', 1)->update(['email' => 'synthetic@example.invalid']);
        $db->statement('CREATE TABLE clubora.erpnext_invoice_delivery_trials (
            tenant_id INTEGER, invoice_id INTEGER, attempt INTEGER, recipient_hash TEXT, pdf_sha256 TEXT, accepted_at TEXT,
            PRIMARY KEY (tenant_id, invoice_id, attempt)
        )');
        $this->loseFirstInvoiceResponse = false;
        $service = app(ErpNextInvoiceTransferService::class);
        $service->transfer($this->actor, $this->tenant, 1, 1);
        $posted = $service->act($this->actor, $this->tenant, 1, 1, 'issue');
        $this->remote['Sales Invoice'][$posted->remote_id]['due_date'] = '2026-12-14';
        $trial = app(ErpNextInvoiceDeliveryTrial::class);
        $this->reject(fn () => $trial->deliver($this->actor, $this->tenant, 1, 1, true), 409);
        $trial->deliver($this->actor, $this->tenant, 1, 1, false);
        $trial->deliver($this->actor, $this->tenant, 1, 1, false);
        $trial->deliver($this->actor, $this->tenant, 1, 1, true);
        $rows = $db->table('clubora.erpnext_invoice_delivery_trials');
        $this->assertSame([0], $rows->orderBy('attempt')->pluck('attempt')->all());

        $this->travel(8)->days();
        $trial->deliver($this->actor, $this->tenant, 1, 1, true);
        $trial->deliver($this->actor, $this->tenant, 1, 1, true);
        $this->assertSame([0, 1], $rows->orderBy('attempt')->pluck('attempt')->all());
        $this->assertSame(hash('sha256', '%PDF-1.7 fixture'), $rows->where('attempt', 1)->value('pdf_sha256'));
        Http::assertSentCount(Http::recorded(fn (Request $request) => !str_contains($request->url(), 'invoice_print.invoice_pdf'))->count() + 2);
    }

    public function test_dev_smtp_sink_accepts_invoice_and_reminder_and_blocks_ambiguous_retry(): void
    {
        $this->prepareManagedCreditColumns();
        $this->useNativeInvoiceId = true;
        config([
            'clubunio-erpnext.qrr_enabled' => true,
            'clubunio-erpnext.smtp_sink_enabled' => true,
            'clubunio-integrations.test_mail_enabled' => true,
            'clubunio-message-delivery.enabled' => false,
        ]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00', 'Europe/Zurich'));
        app()->setLocale('en');
        $db = DB::connection('clubunio');
        foreach (['username TEXT', 'preferred_locale TEXT'] as $column) {
            $db->statement('ALTER TABLE clubora.accounts ADD COLUMN '.$column);
        }
        $db->statement('ALTER TABLE clubora.members ADD COLUMN email TEXT');
        $db->table('clubora.members')->where('id', 1)->update(['email' => ErpNextInvoiceSmtpSink::RECIPIENT]);
        $db->table('clubora.accounts')->where('id', 1)->update([
            'username' => ErpNextInvoiceSmtpSink::RECIPIENT, 'preferred_locale' => 'en',
        ]);
        $db->statement('CREATE TABLE clubora.erpnext_invoice_smtp_attempts (
            tenant_id INTEGER, invoice_id INTEGER, attempt INTEGER, message_id TEXT UNIQUE, recipient_hash TEXT,
            pdf_sha256 TEXT, state TEXT, accepted_at TEXT, PRIMARY KEY (tenant_id, invoice_id, attempt)
        )');
        $service = app(ErpNextInvoiceTransferService::class);
        $service->transfer($this->actor, $this->tenant, 1, 1);
        $posted = $service->act($this->actor, $this->tenant, 1, 1, 'issue');
        $this->remote['Sales Invoice'][$posted->remote_id]['due_date'] = '2026-12-14';
        $trial = app(ErpNextInvoiceDeliveryTrial::class);
        $send = fn (bool $reminder) => $trial->deliverSmtp($this->actor, $this->tenant, 1, 1, $reminder);
        $attempts = $db->table('clubora.erpnext_invoice_smtp_attempts');
        $this->reject(fn () => $send(false), 423);
        $this->assertSame(0, $attempts->count());
        config(['clubunio-message-delivery.enabled' => true]);
        $wrongRecipient = (new \Symfony\Component\Mime\Email)->from(ErpNextInvoiceSmtpSink::SENDER)->to('other@example.invalid');
        $event = new \Illuminate\Mail\Events\MessageSending($wrongRecipient, ['mailer' => ErpNextInvoiceSmtpSink::MAILER]);
        $this->assertFalse(app(\App\ClubUnio\Services\MessageDeliveryGate::class)->handle($event));

        $message = $this->smtpCapture(fn () => $send(false));
        $first = (clone $attempts)->where('attempt', 0)->sole();
        $this->assertSame('accepted', $first->state);
        $this->assertNotNull($first->accepted_at);
        $this->assertSame(hash('sha256', '%PDF-1.7 fixture'), $first->pdf_sha256);
        $this->assertStringContainsString($first->message_id.'@erpnext-smtp.example.invalid', $message);
        $this->assertStringContainsString('Content-Type: application/pdf', $message);
        $send(false);
        $send(true);
        $this->assertSame(1, $attempts->count());

        $credit = $service->credit($this->actor, $this->tenant, 1, 1, 1900);
        $this->assertSame('part_credited', $credit->state);
        $this->assertFalse($trial::canDeliverState((object) ['state' => 'open', 'credit_requested_on' => '2026-12-16']));
        $this->travel(8)->days();
        $reminder = $this->smtpCapture(fn () => $send(true));
        $this->assertStringContainsString('Subject: Payment reminder', $reminder);
        $this->assertSame(['accepted', 'accepted'], (clone $attempts)->orderBy('attempt')->pluck('state')->all());

        $this->travel(8)->days();
        $ambiguous = $this->smtpCapture(fn () => $this->reject(fn () => $send(true), 409), 'lose-final-reply');
        $last = (clone $attempts)->where('attempt', 2)->sole();
        $this->assertSame('uncertain', $last->state);
        $this->assertNull($last->accepted_at);
        $this->assertStringContainsString($last->message_id.'@erpnext-smtp.example.invalid', $ambiguous);
        $this->reject(fn () => $send(true), 409);
        (clone $attempts)->where('attempt', 2)->update(['state' => 'sending']);
        $this->reject(fn () => $send(true), 409);
        $this->assertSame(3, $attempts->count());
    }

    private function smtpCapture(callable $send, string $mode = 'accept'): string
    {
        $process = new \Symfony\Component\Process\Process([
            PHP_BINARY, base_path('tests/Fixtures/erpnext-invoice-smtp-sink.php'), $mode,
        ], timeout: 20);
        $process->start();
        try {
            $this->assertTrue($process->waitUntil(fn ($type, $output): bool => $type === 'out' && str_contains($output, PHP_EOL)));
            $started = json_decode(strtok($process->getOutput(), PHP_EOL), true, flags: JSON_THROW_ON_ERROR);
            config(['clubunio-erpnext.smtp_sink_port' => $started['port']]);
            $send();
            $this->assertSame(0, $process->wait(), $process->getErrorOutput());
            $messages = preg_split('/\R/', trim($process->getOutput()));
            $this->assertCount(2, $messages);
            $captured = json_decode($messages[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('RCPT TO:<'.ErpNextInvoiceSmtpSink::RECIPIENT.'>', $captured['recipient']);

            return $captured['message'];
        } finally {
            $process->stop();
        }
    }

    public function test_managed_partial_credit_keeps_the_open_receivable_and_durable_amount(): void
    {
        $this->prepareManagedCreditColumns();
        $service = app(ErpNextInvoiceTransferService::class);
        $service->transfer($this->actor, $this->tenant, 1, 1);
        $service->act($this->actor, $this->tenant, 1, 1, 'issue');
        $this->loseCreditResponse = true;
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 1, 1900), 503);
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 1, 1901), 409);
        $row = $service->credit($this->actor, $this->tenant, 1, 1, 1900);
        $this->assertSame('part_credited', $row->state);
        $this->assertSame(1900, (int) $row->credit_amount_cents);
        $this->assertSame(6850, (int) $row->balance_remaining_cents);
        $this->assertSame(1900, app(\App\ClubUnio\Services\AccountingBalances::class)->forInvoice($this->tenant, 1)['credit_cents']);
    }

    public function test_managed_credit_after_full_settlement_is_recorded_as_customer_credit(): void
    {
        $this->prepareManagedCreditColumns();
        $service = app(ErpNextInvoiceTransferService::class);
        $service->transfer($this->actor, $this->tenant, 1, 1);
        $posted = $service->act($this->actor, $this->tenant, 1, 1, 'issue');
        $this->remote['Sales Invoice'][$posted->remote_id]['outstanding_amount'] = 0;
        $row = $service->credit($this->actor, $this->tenant, 1, 1, 1900);
        $this->assertSame('credited', $row->state);
        $this->assertSame('customer', $row->credit_settlement_mode);
        $this->assertSame(0, (int) $row->balance_remaining_cents);
        $this->assertNull(app(\App\ClubUnio\Services\AccountingBalances::class)->forInvoice($this->tenant, 1)['paid_cents']);
    }

    public function test_managed_mixed_credit_replays_the_original_quote_and_confirms_the_excess(): void
    {
        $this->prepareManagedCreditColumns();
        $service = app(ErpNextInvoiceTransferService::class);
        $service->transfer($this->actor, $this->tenant, 1, 1);
        $posted = $service->act($this->actor, $this->tenant, 1, 1, 'issue');
        $this->remote['Sales Invoice'][$posted->remote_id]['outstanding_amount'] = 47.50;
        $this->loseCreditResponse = true;
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 1, 6000), 503);
        $this->assertSame('paid', $service->refresh($this->actor, $this->tenant, 1)->state);
        $row = $service->credit($this->actor, $this->tenant, 1, 1, 6000);
        $this->assertSame('mixed', $row->credit_settlement_mode);
        $this->assertSame('credited', $row->state);
        $this->assertSame(4750, (int) $row->credit_original_open_cents);
        $this->assertSame(str_repeat('a', 64), $row->credit_receipt_sha256);
        $this->assertSame('Credit-1', $row->credit_remote_id);
        $this->assertSame(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), 'finance.credit_quote'))->count());
    }

    public function test_managed_mixed_credit_does_not_confirm_a_conflicting_receipt(): void
    {
        $this->prepareManagedCreditColumns();
        $service = app(ErpNextInvoiceTransferService::class);
        $service->transfer($this->actor, $this->tenant, 1, 1);
        $posted = $service->act($this->actor, $this->tenant, 1, 1, 'issue');
        $this->remote['Sales Invoice'][$posted->remote_id]['outstanding_amount'] = 47.50;
        $this->changeCreditReceipt = true;
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 1, 1900), 409);
        $row = ErpNextInvoiceTransferService::query($this->tenant)->where('invoice_id', 1)->first();
        $this->assertNull($row->credit_remote_id);
        $this->assertSame('part_paid', $row->state);
        $this->assertCount(1, $this->remote['Sales Invoice']);
    }

    private function prepareManagedCreditColumns(): void
    {
        $this->useManagedSite();
        config(['clubunio-accounting-balances.enabled' => true]);
        $this->loseFirstInvoiceResponse = false;
        DB::connection('clubunio')->statement('CREATE TABLE clubora.bexio_balances (tenant_id INTEGER, object_type TEXT, object_id INTEGER)');
        foreach ([
            'credit_requested_on TEXT', 'credit_remote_id TEXT', 'credit_amount_cents INTEGER', 'credit_settlement_mode TEXT',
            'credit_original_open_cents INTEGER', 'credit_receipt_sha256 TEXT',
            'balance_observed_at TEXT', 'balance_state TEXT', 'balance_due_on TEXT', 'balance_remaining_cents INTEGER',
        ] as $column) {
            DB::connection('clubunio')->statement('ALTER TABLE clubora.erpnext_invoice_transfers ADD COLUMN '.$column);
        }
    }

    public function test_assistant_confirms_a_managed_draft_proposal_and_rejects_a_changed_recipient(): void
    {
        $this->useManagedSite();
        $this->loseFirstInvoiceResponse = false;
        $tools = app(\App\ClubUnio\Assistant\AssistantActionTools::class);
        $proposal = $tools->prepare($this->actor, $this->tenant, 'prepare_erpnext_transfer', ['id' => 1]);
        Http::assertNothingSent();

        $member = DB::connection('clubunio')->table('clubora.members')->where('id', 1);
        $member->update(['street' => 'New Test Lane']);
        $this->reject(fn () => $tools->execute($this->actor, $this->tenant, 'prepare_erpnext_transfer', $proposal['arguments']), 409);
        Http::assertNothingSent();

        $proposal = $tools->prepare($this->actor, $this->tenant, 'prepare_erpnext_transfer', ['id' => 1]);
        $result = $tools->execute($this->actor, $this->tenant, 'prepare_erpnext_transfer', $proposal['arguments']);
        $this->assertSame('draft', $result['state']);
        $address = array_values($this->remote['Address'])[0];
        $this->assertSame('New Test Lane', $address['address_line1']);
        $read = app(\App\ClubUnio\Assistant\AssistantReadTools::class)
            ->execute($this->actor, $this->tenant, 'read_invoice_erpnext_check', ['invoice_id' => 1]);
        $this->assertSame(8750, $read['rows'][0]['total_cents']);
        $this->assertSame('draft', $read['rows'][0]['state']);
        $this->assertCount(1, $this->remote['Sales Invoice']);
    }

    public function test_sponsor_run_uses_the_confirmed_site_and_explicit_catalog_without_duplicate_drafts(): void
    {
        $site = $this->useManagedSite();
        config(['clubunio-erpnext.qrr_enabled' => true]);
        $db = DB::connection('clubunio');
        $db->statement("CREATE TABLE clubora.sponsor_run_invoices (
            id INTEGER PRIMARY KEY, tenant_id INTEGER, pledge_id INTEGER, event_id INTEGER, reference TEXT,
            connection_hash TEXT, configuration_hash TEXT, erp_site_id TEXT, snapshot_encrypted TEXT, total_cents INTEGER,
            created_by INTEGER, erp_remote_id TEXT, erp_remaining_cents INTEGER, state TEXT DEFAULT 'prepared',
            revision INTEGER DEFAULT 1, last_operation TEXT, updated_at TEXT, UNIQUE (tenant_id, pledge_id)
        )");
        $db->statement('CREATE TABLE clubora.sponsor_run_billing_audit (tenant_id INTEGER, invoice_id INTEGER, actor_id INTEGER, action TEXT, state TEXT)');
        $source = ['event_id' => 9, 'event_title' => 'Synthetic run', 'total_cents' => 2500, 'final_laps' => 7,
            'recipient' => ['type' => 'company', 'company' => 'Sponsor AG', 'first_name' => 'Synthetic', 'last_name' => 'Sponsor',
                'street' => 'Testweg', 'house_number' => '2', 'postal_code' => '4000', 'city' => 'Basel', 'country' => 'CH']];
        $this->mock(\App\ClubUnio\Services\SponsorRunService::class, function ($mock) use ($source) {
            $mock->shouldReceive('billingSource')->withArgs(fn ($actor, $tenant, $pledge) =>
                (int) $actor->id === 1 && (int) $tenant->id === 1 && $pledge === 11)->andReturn($source);
        });
        $erp = new class extends \App\ClubUnio\Services\ErpNextClient
        {
            public array $documents = [];
            public bool $loseDraft = true;

            public function get(array $config, string $type, string $id): array
            {
                return $this->documents[$type][$id];
            }

            public function sponsorMapping(array $config, array $data): array
            {
                return ['company' => 'Sandbox', 'item_code' => 'SPONSOR', 'income_account' => 'Sponsor income'];
            }

            public function find(array $config, string $type, string $reference): ?array
            {
                return collect($this->documents[$type] ?? [])->firstWhere('custom_clubunio_reference', $reference);
            }

            public function create(array $config, string $type, array $data): array
            {
                $document = $data + ['name' => match ($type) {
                    'Sales Invoice' => 'SINV-SPONSOR-00001', 'Customer' => 'CUST-SPONSOR', default => 'ADR-SPONSOR',
                }, 'grand_total' => 25, 'outstanding_amount' => 0];
                $this->documents[$type][$document['name']] = $document;
                if ($type === 'Sales Invoice' && $this->loseDraft) {
                    $this->loseDraft = false;
                    abort(503);
                }

                return $document;
            }

            public function sponsorInvoiceAction(array $config, array $data): array
            {
                $document = &$this->documents['Sales Invoice'][$data['document']];
                $document['docstatus'] = $data['operation'] === 'issue' ? 1 : 2;
                $document['outstanding_amount'] = $document['docstatus'] === 1 ? 25 : 0;

                return ['document' => $document['name'], 'reference' => $document['custom_clubunio_reference'], 'docstatus' => $document['docstatus']];
            }
        };
        $billing = new \App\ClubUnio\Services\SponsorRunErpNextBilling(app(ErpNextConfiguration::class), $erp);
        $billing->saveMapping($this->actor, $this->tenant, ['item_code' => 'SPONSOR', 'income_account' => 'Sponsor income']);
        $id = $billing->prepare($this->actor, $this->tenant, 11);
        $this->assertSame($id, $billing->prepare($this->actor, $this->tenant, 11));
        $this->reject(fn () => $billing->execute($this->actor, $this->tenant, $id, 1, 'create-draft'), 503);
        $billing->execute($this->actor, $this->tenant, $id, 1, 'create-draft');
        $this->reject(fn () => $billing->execute($this->actor, $this->tenant, $id, 1, 'issue'), 409);
        $billing->execute($this->actor, $this->tenant, $id, 2, 'issue');
        $invoice = $db->table('clubora.sponsor_run_invoices')->where('id', $id)->first();
        $this->assertSame($site, $invoice->erp_site_id);
        $this->assertSame(2500, (int) $invoice->erp_remaining_cents);
        $this->assertSame('issued', $invoice->state);
        $this->assertCount(1, $erp->documents['Sales Invoice']);
        $this->assertSame('Sponsor income', $erp->documents['Sales Invoice'][$invoice->erp_remote_id]['items'][0]['income_account']);
    }

    private function useManagedSite(): string
    {
        $siteId = '68475511-24fd-450e-8318-48892a5052de';
        $origin = ErpNextSites::origin($siteId);
        config(['app.url' => 'https://dev.clubunio.ch', 'clubunio-erpnext-sites.enabled' => true]);
        DB::connection('clubunio')->statement('CREATE TABLE clubora.erpnext_sites (id TEXT PRIMARY KEY, tenant_id INTEGER, origin TEXT, company TEXT, state TEXT)');
        DB::connection('clubunio')->statement('CREATE TABLE clubora.erpnext_expense_transfers (tenant_id INTEGER)');
        $this->insert('erpnext_sites', ['id' => $siteId, 'tenant_id' => 1, 'origin' => $origin, 'company' => 'Sandbox', 'state' => 'active']);
        $config = app(ErpNextConfiguration::class);
        $config->save($this->actor, $this->tenant, $config->connection($this->tenant));
        Http::fake([$origin.'/*' => $this->handleRemote(...)]);

        return $siteId;
    }

    private function handleRemote(Request $request)
    {
        $this->assertTrue($request->hasHeader('Authorization', 'token fixture-key:fixture-secret'));
        if ($this->remoteUnavailable) {
            return Http::response([], 503);
        }
        $segments = explode('/', trim(parse_url($request->url(), PHP_URL_PATH), '/'));
        if ($segments === ['api', 'method', 'clubunio_accounting.invoice_print.invoice_pdf']) {
            $this->assertSame('POST', $request->method());
            $data = $request->data();
            $doc = $this->remote['Sales Invoice'][$data['document']];
            $this->assertSame($doc['custom_clubunio_reference'], $data['reference']);
            $this->assertSame($doc['company'], $data['company']);
            $this->assertSame(8750, $data['total_cents']);
            $this->assertSame('en', $data['language']);
            $this->assertSame(ErpNextQrReference::fromInvoiceReference($data['reference']), $data['qr_reference']);

            return Http::response(['message' => [
                'document' => $doc['name'],
                'reference' => $this->badPdf === 'reference' ? 'unrelated' : $data['reference'],
                'content' => base64_encode($this->badPdf === 'content' ? '<html>failure</html>' : '%PDF-1.7 fixture'),
            ]]);
        }
        if ($segments === ['api', 'method', 'clubunio_accounting.finance.invoice_action']) {
            $data = $request->data();
            $doc = &$this->remote['Sales Invoice'][$data['document']];
            $this->assertSame($doc['custom_clubunio_reference'], $data['reference']);
            $this->assertSame($doc['company'], $data['company']);
            $this->assertSame((int) round($doc['grand_total'] * 100), $data['total_cents']);
            if ($doc['taxes']) {
                $this->assertSame(810, $data['fiscal']['tax_cents']);
                $this->assertSame('VAT Output', $data['fiscal']['tax_account']);
            }
            $doc['docstatus'] = $data['operation'] === 'issue' ? 1 : 2;
            $doc['outstanding_amount'] = $doc['docstatus'] === 1 ? $doc['grand_total'] : 0;
            if ($this->loseIssueResponse) {
                $this->loseIssueResponse = false;

                return Http::response([], 504);
            }

            return Http::response(['message' => ['document' => $doc['name'], 'reference' => $data['reference'], 'docstatus' => $doc['docstatus']]]);
        }
        if ($segments === ['api', 'method', 'clubunio_accounting.finance.credit_quote']) {
            $data = $request->data();
            $doc = $this->remote['Sales Invoice'][$data['document']];
            $this->assertSame($doc['custom_clubunio_reference'], $data['reference']);
            $this->assertSame($doc['company'], $data['company']);

            return Http::response(['message' => ['document' => $doc['name'], 'reference' => $data['reference'],
                'original_open_cents' => (int) round($doc['outstanding_amount'] * 100), 'receipt_sha256' => str_repeat('a', 64)]]);
        }
        if ($segments === ['api', 'method', 'clubunio_accounting.finance.credit_note']) {
            $data = $request->data();
            $doc = &$this->remote['Sales Invoice'][$data['document']];
            $this->assertSame($doc['custom_clubunio_reference'], $data['reference']);
            $this->assertSame($doc['company'], $data['company']);
            $amount = $data['credit_cents'] ?? $data['total_cents'];
            $mode = $data['settlement_mode'] ?? 'invoice';
            $open = $mode === 'mixed' ? $data['original_open_cents'] : ($mode === 'customer' ? 0 : $data['total_cents']);
            if ($mode === 'mixed' && $this->changeCreditReceipt) {
                return Http::response([], 417);
            }
            $applied = min($open, $amount);
            $remaining = $open - $applied;
            $credit = $this->remote['Sales Invoice']['Credit-1'] ??= [
                'name' => 'Credit-1', 'docstatus' => 1, 'is_return' => 1, 'return_against' => $doc['name'],
                'custom_clubunio_reference' => $data['credit_reference'], 'posting_date' => $data['posting_date'],
                'currency' => 'CHF', 'company' => $data['company'], 'grand_total' => -$amount / 100,
                'update_outstanding_for_self' => $mode === 'invoice' ? 0 : 1,
                'outstanding_amount' => -($amount - $applied) / 100,
            ];
            $this->assertSame($credit['posting_date'], $data['posting_date']);
            $doc['outstanding_amount'] = $remaining / 100;
            if ($this->loseCreditResponse) {
                $this->loseCreditResponse = false;

                return Http::response([], 504);
            }

            return Http::response(['message' => ['document' => $credit['name'], 'reference' => $data['credit_reference'],
                'original_document' => $doc['name'], 'docstatus' => 1, 'total_cents' => $amount, 'outstanding_cents' => $remaining]
                + (isset($data['credit_cents'])
                    ? ['settlement_mode' => $mode, 'customer_credit_cents' => $amount - $applied] : [])
                + ($mode === 'mixed' ? ['original_open_cents' => $open, 'applied_cents' => $applied,
                    'receipt_sha256' => $data['receipt_sha256']] : [])]);
        }
        $type = rawurldecode($segments[2]);
        if (isset($segments[3])) {
            return Http::response(['data' => $this->remote[$type][rawurldecode($segments[3])]]);
        }
        if ($request->method() === 'GET') {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $reference = json_decode($query['filters'], true)[0][2];
            $matches = array_filter($this->remote[$type] ?? [], fn ($row) => $row['custom_clubunio_reference'] === $reference);

            return Http::response(['data' => array_values($matches)]);
        }
        $prefix = $type === 'Sales Invoice' && $this->useNativeInvoiceId ? 'ACC-SINV' : $type;
        $name = $prefix.'-'.(count($this->remote[$type] ?? []) + 1);
        $doc = $request->data() + ['name' => $name, 'total_taxes_and_charges' => 0];
        if ($type === 'Sales Invoice') {
            $this->assertSame(0, $doc['docstatus']);
            $this->assertSame('CHF', $doc['currency']);
            $this->assertSame('Address-1', $doc['customer_address']);
            if ($doc['taxes']) {
                $this->assertSame('108.10', $doc['items'][0]['rate']);
                $this->assertSame('VAT Output', $doc['taxes'][0]['account_head']);
                $doc['items'][0]['item_tax_rate'] = '{"VAT Output":8.1}';
                $doc['grand_total'] = 108.10;
                $doc['total_taxes_and_charges'] = 8.10;
            } else {
                $this->assertSame('87.50', $doc['items'][0]['rate']);
                $doc['grand_total'] = 87.50;
            }
        }
        $this->remote[$type][$name] = $doc;
        if ($type === 'Sales Invoice' && $this->loseFirstInvoiceResponse) {
            $this->loseFirstInvoiceResponse = false;

            return Http::response([], 504);
        }

        return Http::response(['data' => $doc], 201);
    }

    private function insert(string $table, array $row): void
    {
        DB::connection('clubunio')->table('clubora.'.$table)->insert($row);
    }

    private function reject(callable $operation, int $status): void
    {
        try {
            $operation();
            $this->fail('Unexpectedly succeeded');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        } catch (ModelNotFoundException) {
            $this->assertSame($status, 404);
        }
    }
}
