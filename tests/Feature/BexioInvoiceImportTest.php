<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioFinancialActionService;
use App\ClubUnio\Services\BexioInvoiceActionService;
use App\ClubUnio\Services\BexioInvoiceImportClient;
use App\ClubUnio\Services\BexioInvoiceImportService;
use App\ClubUnio\Services\BexioInvoiceTransferService;
use App\ClubUnio\Services\BexioOidcClient;
use App\ClubUnio\Services\BexioReconciliationService;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\CreditNoteService;
use App\ClubUnio\Services\CustomerCreditService;
use App\ClubUnio\Services\ErpNextInvoiceTransferService;
use App\ClubUnio\Services\ImportedInvoiceReconciliationService;
use App\ClubUnio\Services\InvoiceAccessService;
use App\ClubUnio\Services\InvoicePdfService;
use App\ClubUnio\Services\InvoiceWorkflowService;
use App\ClubUnio\Services\MemberAccessService;
use App\ClubUnio\Services\ModulePermissionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BexioInvoiceImportTest extends TestCase
{
    private $db;

    private Tenant $tenant;

    private Account $actor;

    private string $hash;

    private array $invoices = [];

    private array $contacts = [];

    private array $missingContacts = [];

    private ?int $failure = null;

    private string $connectedAt = '2026-11-28T12:00:00Z';

    private bool $switchDuringRead = false;

    private string $currency = 'CHF';

    private ?\Closure $duringRead = null;

    private bool $listIdsOnly = false;

    private int $refreshStatus = 200;

    private string $configurationFingerprint = 'fixture-fingerprint';

    private ?\Closure $duringRefresh = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('clubunio');
        $this->db = DB::connection('clubunio');
        $this->db->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.tenants (id INTEGER PRIMARY KEY, name TEXT, accounting_provider TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE clubora.accounts (id INTEGER PRIMARY KEY, active INTEGER);
CREATE TABLE clubora.tenant_accounts (account_id INTEGER, tenant_id INTEGER, role TEXT);
CREATE TABLE clubora.members (id INTEGER PRIMARY KEY, tenant_id INTEGER, legacy_id INTEGER, member_number INTEGER, bexio_contact_id TEXT, archived_at TEXT);
CREATE TABLE clubora.invoices (id INTEGER PRIMARY KEY, tenant_id INTEGER, member_id INTEGER, status_id INTEGER, legacy_id INTEGER, season_id INTEGER, bexio_invoice_id TEXT, active INTEGER DEFAULT 1, tax_mode TEXT, cash_rounding INTEGER, rounding_cents INTEGER, revision INTEGER DEFAULT 1, workflow_status_id INTEGER, invoice_category_id INTEGER, created_at TEXT, updated_at TEXT);
CREATE TABLE clubora.seasons(id INTEGER PRIMARY KEY,tenant_id INTEGER,name TEXT,ends_on TEXT);
CREATE TABLE clubora.invoice_categories(id INTEGER PRIMARY KEY,tenant_id INTEGER,code TEXT,active INTEGER);
CREATE TABLE clubora.object_changes(id INTEGER PRIMARY KEY,tenant_id INTEGER,actor_id INTEGER,object_type TEXT,object_id INTEGER,after_value TEXT);
CREATE TABLE clubora.invoice_lines (id INTEGER PRIMARY KEY, tenant_id INTEGER, invoice_id INTEGER, description TEXT, legacy_id INTEGER, gross_amount NUMERIC, discount NUMERIC, net_amount NUMERIC, status_id INTEGER, active INTEGER, contribution INTEGER, created_at TEXT, updated_at TEXT);
CREATE TABLE clubora.invoice_statuses (id INTEGER PRIMARY KEY, tenant_id INTEGER, code TEXT, active INTEGER, position_code TEXT);
CREATE TABLE clubora.invoice_line_statuses (id INTEGER PRIMARY KEY, tenant_id INTEGER, code TEXT, active INTEGER);
CREATE TABLE clubora.invoice_workflow_statuses (id INTEGER PRIMARY KEY, tenant_id INTEGER, code TEXT, active INTEGER);
CREATE TABLE clubora.bexio_sandbox_dispatches (id INTEGER PRIMARY KEY, tenant_id INTEGER, kind TEXT, invoice_id INTEGER, remote_id TEXT, connection_hash TEXT);
CREATE TABLE clubora.bexio_balances (id INTEGER PRIMARY KEY, tenant_id INTEGER, object_type TEXT, object_id INTEGER, remote_id TEXT, remote_status TEXT, total_cents INTEGER, paid_cents INTEGER, credit_cents INTEGER, remaining_cents INTEGER, overpaid_cents INTEGER, observed_at TEXT, cash_received_cents INTEGER, cash_excess_cents INTEGER);
SQL);
        (require base_path('database/clubunio/2026_11_28_020000_bexio_invoice_import.php'))->up();
        $this->db->table('clubora.tenants')->insert([['id' => 1, 'name' => 'Synthetic', 'accounting_provider' => 'bexio'], ['id' => 2, 'name' => 'Other', 'accounting_provider' => 'bexio']]);
        $this->db->table('clubora.accounts')->insert(['id' => 1, 'active' => 1]);
        $this->db->table('clubora.tenant_accounts')->insert(['account_id' => 1, 'tenant_id' => 1, 'role' => 'admin']);
        foreach (['7', '8', '9', '16', '19', '31'] as $key => $code) {
            $this->db->table('clubora.invoice_statuses')->insert(['id' => $key + 1, 'tenant_id' => 1, 'code' => $code, 'active' => 1, 'position_code' => 'O']);
        }
        $this->db->table('clubora.invoice_line_statuses')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'O', 'active' => 1]);
        foreach (['draft', 'released', 'cancelled'] as $key => $code) {
            $this->db->table('clubora.invoice_workflow_statuses')->insert(['id' => $key + 1, 'tenant_id' => 1, 'code' => $code, 'active' => 1]);
        }
        $this->db->table('clubora.members')->insert(['id' => 101, 'tenant_id' => 1, 'legacy_id' => 42, 'member_number' => 42, 'bexio_contact_id' => '5']);
        $this->contacts[5] = ['id' => 5, 'nr' => '000042', 'email' => 'parent@example.invalid'];
        $this->tenant = Tenant::findOrFail(1);
        $this->actor = Account::findOrFail(1);
        $this->hash = hash('sha256', 'fixture-fingerprint'."\0".$this->connectedAt);
        $this->mock(BexioConnectionService::class, function ($m) {
            $m->makePartial();
            $m->shouldReceive('connection')->andReturnUsing(fn () => ['fingerprint' => 'fixture-fingerprint',
                'connected_at' => $this->connectedAt, 'access_token' => 'synthetic-token', 'expires_at' => time() + 3600]);
            $m->shouldReceive('configuration')->andReturn(['fingerprint' => 'fixture-fingerprint']);
            $m->shouldReceive('accessToken')->andReturn('synthetic-token');
        });
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if ($request->url() === BexioOidcClient::PROVIDER.'/protocol/openid-connect/userinfo') {
                return Http::response(['company_id' => 123]);
            }
            if ($request->url() === BexioOidcClient::TOKEN_ENDPOINT) {
                $this->assertSame(1, $this->db->transactionLevel(), 'Only shared OAuth refresh owns its credential transaction');
                $this->assertSame('POST', $request->method());
                $this->assertSame('refresh_token', $request['grant_type']);
                if ($this->duringRefresh) {
                    ($this->duringRefresh)();
                }

                return Http::response(['access_token' => 'refreshed-fixture-token', 'refresh_token' => 'rotated-fixture-refresh',
                    'token_type' => 'Bearer', 'expires_in' => 3600], $this->refreshStatus);
            }
            $this->assertSame(0, $this->db->transactionLevel(), 'Provider GET must never run in the import transaction');
            $this->assertSame('GET', $request->method());
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($this->duringRead) {
                ($this->duringRead)($path);
            }
            if ($this->switchDuringRead) {
                $this->connectedAt = '2026-11-28T15:00:00Z';
            }
            if ($path === '/2.0/kb_invoice') {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
                $this->assertSame('id_asc', $query['order_by']);

                $rows = array_values(array_slice($this->invoices, (int) $query['offset'], (int) $query['limit'], true));

                return Http::response($this->listIdsOnly ? array_map(fn ($row) => ['id' => $row['id']], $rows) : $rows);
            }
            if (preg_match('#^/2.0/kb_invoice/(\d+)(/pdf)?$#', $path, $match)) {
                if ((int) $match[1] === $this->failure) {
                    return Http::response(['private_provider_body' => 'must not be persisted'], 503);
                }

                return Http::response(isset($match[2]) ? ['content' => base64_encode('%PDF-1.7 synthetic')] : $this->invoices[(int) $match[1]]);
            }
            if (preg_match('#^/2.0/contact/(\d+)$#', $path, $match)) {
                if (in_array((int) $match[1], $this->missingContacts, true)) {
                    return Http::response(['private_provider_body' => 'missing contact'], 404);
                }

                return Http::response($this->contacts[(int) $match[1]]);
            }
            if ($path === '/3.0/currencies/1') {
                return Http::response(['id' => 1, 'name' => $this->currency]);
            }
            $this->fail('Unexpected provider URL: '.$path);
        });
        Mail::fake();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function remote(int $id, array $overrides = []): void
    {
        $this->invoices[$id] = $overrides + ['id' => $id, 'contact_id' => 5, 'currency_id' => 1, 'document_nr' => 'RE-'.$id,
            'total' => '100.000000', 'total_received_payments' => '0.000000', 'total_credit_vouchers' => '0.000000',
            'total_remaining_payments' => '100.000000', 'kb_item_status_id' => 8, 'is_valid_from' => '2020-01-01',
            'is_valid_to' => '2020-02-01', 'positions' => [['id' => 99, 'text' => 'Original source item', 'position_total' => '100.000000']]];
    }

    private function runImport(int $size = 50, int $pages = 2): array
    {
        return app(BexioInvoiceImportService::class)->run($this->actor, $this->tenant, $this->hash, $size, $pages);
    }

    public function test_signed_original_invoice_identity_imports_a_deleted_contact_without_fabricating_its_number(): void
    {
        $this->remote(10, ['contact_id' => 6, 'contact_address' => 'Synthetic original customer address']);
        $this->missingContacts = [6];
        $member = Member::findOrFail(101);
        $binding = ['version' => 1, 'active' => true, 'tenant_id' => 1, 'target_id' => 101,
            'connection_hash' => $this->hash, 'invoice_id' => '10', 'contact_id' => '6', 'currency_id' => '1',
            'currency_code' => 'CHF', 'member_sha256' => \App\ClubUnio\Services\BexioContactBindings::memberHash($member),
            'invoice_sha256' => \App\ClubUnio\Services\BexioContactBindings::invoiceHash($this->invoices[10])];
        $this->db->table('clubora.object_changes')->insert(['tenant_id' => 1, 'actor_id' => 1,
            'object_type' => 'members', 'object_id' => 101, 'after_value' => json_encode([
                'operation' => \App\ClubUnio\Services\BexioContactBindings::HISTORICAL_OPERATION,
                'invoice_binding' => \App\ClubUnio\Services\BexioContactBindings::seal($binding),
            ])]);
        $result = $this->runImport();
        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['attention']);
        $this->assertNull($result['error_code']);
        $metadata = $this->db->table('clubora.bexio_invoice_imports')->sole();
        $this->assertSame('mirrored', $metadata->state);
        $this->assertNull($metadata->contact_number);
        $this->assertSame('6', $metadata->contact_id);
        $this->assertSame(101, (int) Invoice::sole()->member_id);
        $this->assertSame(42, (int) $member->fresh()->member_number);
        $this->assertSame('5', $member->fresh()->bexio_contact_id);
        $this->assertStringStartsWith('%PDF-', app(BexioInvoiceImportService::class)->pdf($this->actor, $this->tenant, Invoice::sole()->id));
        $this->runImport();
        $this->assertSame(1, Invoice::count());
        $this->invoices[10]['contact_address'] = 'Different original recipient';
        $result = $this->runImport();
        $this->assertSame(1, $result['attention']);
        $this->assertSame(1, Invoice::count());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_missing_historical_contact_is_attention_and_other_invoices_continue(): void
    {
        $this->remote(10, ['contact_id' => 6]);
        $this->remote(11);
        $this->remote(12, ['contact_id' => 6]);
        $this->missingContacts = [6];
        $result = $this->runImport();
        $this->assertTrue($result['complete']);
        $this->assertNull($result['error_code']);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['attention']);
        $this->assertSame('11', (string) Invoice::sole()->bexio_invoice_id);
        $this->assertSame(2, $this->db->table('clubora.bexio_invoice_imports')->where('attention_code', 'source_contact_unavailable')->whereNull('invoice_id')->count());
        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), '/contact/6')));
        $this->runImport();
        $this->assertSame(1, Invoice::count());
        $this->assertSame(3, $this->db->table('clubora.bexio_invoice_imports')->count());
        $this->assertStringNotContainsString('private_provider_body', $this->db->table('clubora.bexio_invoice_import_runs')->latest('id')->value('summary'));
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_missing_contact_preserves_existing_provider_owned_invoice_and_recovers(): void
    {
        $this->remote(10);
        $this->runImport();
        $before = Invoice::sole()->getAttributes();
        $this->missingContacts = [5];
        $result = $this->runImport();
        $this->assertTrue($result['complete']);
        $this->assertSame(1, $result['attention']);
        $this->assertSame($before, Invoice::sole()->getAttributes());
        $metadata = $this->db->table('clubora.bexio_invoice_imports')->sole();
        $this->assertTrue((bool) $metadata->provider_owned);
        $this->assertSame((int) $before['id'], (int) $metadata->invoice_id);
        $this->assertSame(101, (int) $metadata->member_id);
        $this->missingContacts = [];
        $this->runImport();
        $this->assertSame('mirrored', $this->db->table('clubora.bexio_invoice_imports')->value('state'));
        $this->assertSame($before, Invoice::sole()->getAttributes());
    }

    public function test_historical_open_and_paid_invoices_use_stable_ids_and_never_notify(): void
    {
        $this->remote(10);
        $this->remote(11, ['kb_item_status_id' => 9, 'total_received_payments' => '100.000000', 'total_remaining_payments' => '0.000000']);
        $first = $this->runImport();
        $this->assertSame('completed', $first['state']);
        $this->assertSame(2, $first['imported']);
        $invoice = Invoice::where('bexio_invoice_id', '10')->firstOrFail();
        $this->assertSame(101, (int) $invoice->member_id);
        $this->assertSame(10000, (int) $this->db->table('clubora.bexio_balances')->where('object_id', $invoice->id)->value('remaining_cents'));
        $this->assertSame(1, (int) $invoice->revision);
        $this->runImport();
        $this->assertSame(2, Invoice::count());
        $this->assertSame(2, $this->db->table('clubora.invoice_lines')->count());
        $this->assertSame(1, (int) $invoice->fresh()->revision);
        $this->remote(10, ['kb_item_status_id' => 16, 'total_received_payments' => '25.000000', 'total_remaining_payments' => '75.000000']);
        $this->runImport();
        $this->assertSame(7500, (int) $this->db->table('clubora.bexio_balances')->where('object_id', $invoice->id)->value('remaining_cents'));
        $this->assertSame(2, (int) $invoice->fresh()->revision);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_bounded_pages_resume_and_failed_page_is_atomic(): void
    {
        foreach ([10, 11, 12] as $id) {
            $this->remote($id);
        }
        $first = $this->runImport(1, 1);
        $this->assertSame('pending', $first['state']);
        $this->assertSame(1, $first['cursor']);
        $this->failure = 12;
        $failed = $this->runImport(2, 1);
        $this->assertSame('attention', $failed['state']);
        $this->assertSame(1, $failed['cursor']);
        $this->assertSame(1, Invoice::count());
        $this->assertStringNotContainsString('private_provider_body', $this->db->table('clubora.bexio_invoice_import_runs')->where('id', $failed['run_id'])->value('summary'));
        $this->failure = null;
        $this->runImport(2, 2);
        $this->assertSame(3, Invoice::count());
        $this->assertSame(0, (int) $this->db->table('clubora.bexio_invoice_import_cursors')->value('offset'));
    }

    public function test_ambiguous_saved_contacts_and_number_ties_are_attention_not_email_matches(): void
    {
        $this->db->table('clubora.members')->insert(['id' => 102, 'tenant_id' => 1, 'legacy_id' => 77, 'bexio_contact_id' => '5']);
        $this->remote(10);
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame('member_ambiguous', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $this->assertSame(0, Invoice::count());
        $this->db->table('clubora.members')->where('id', 102)->update(['bexio_contact_id' => null, 'member_number' => 42]);
        $this->runImport();
        $this->assertSame(0, Invoice::count());
        $this->db->table('clubora.members')->where('id', 102)->delete();
        $this->contacts[5]['nr'] = '999';
        $this->runImport();
        $this->assertSame('contact_identity_conflict', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $this->assertNull($this->db->table('clubora.bexio_invoice_imports')->value('invoice_id'));
    }

    public function test_member_numbers_are_not_local_primary_keys_and_foreign_members_are_never_candidates(): void
    {
        $this->db->table('clubora.members')->where('id', 101)->update(['bexio_contact_id' => null]);
        $this->db->table('clubora.members')->insert(['id' => 42, 'tenant_id' => 2, 'legacy_id' => 42, 'bexio_contact_id' => '5']);
        $this->remote(10);
        $this->runImport();
        $this->assertSame(101, (int) Invoice::firstOrFail()->member_id);
        $this->contacts[5]['nr'] = '101';
        $this->runImport();
        $this->assertSame('member_unmatched', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $this->assertFalse(app(BexioInvoiceImportService::class)->providerOwned(Tenant::findOrFail(2), Invoice::firstOrFail()->id));
    }

    public function test_native_links_are_preserved_and_unverified_connections_are_attention(): void
    {
        $this->remote(10);
        $invoice = new Invoice;
        $invoice->forceFill(['tenant_id' => 1, 'member_id' => 101, 'bexio_invoice_id' => '10', 'revision' => 8])->save();
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame('native_connection_unverified', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $this->assertSame(1, Invoice::count());
        $this->assertSame(8, (int) $invoice->fresh()->revision);
        $this->db->table('clubora.bexio_sandbox_dispatches')->insert(['tenant_id' => 1, 'kind' => 'invoice', 'invoice_id' => $invoice->id, 'remote_id' => '10', 'connection_hash' => $this->hash]);
        $result = $this->runImport();
        $this->assertSame(1, $result['preserved']);
        $this->assertFalse(app(BexioInvoiceImportService::class)->providerOwned($this->tenant, $invoice->id));
        $this->assertSame(0, $this->db->table('clubora.invoice_lines')->count());
        $this->assertSame(10000, (int) $this->db->table('clubora.bexio_balances')->where('object_id', $invoice->id)->value('remaining_cents'));
        $this->remote(10, ['kb_item_status_id' => 16, 'total_received_payments' => '25.000000', 'total_remaining_payments' => '75.000000']);
        $this->runImport();
        $this->assertSame(7500, (int) $this->db->table('clubora.bexio_balances')->where('object_id', $invoice->id)->value('remaining_cents'));
        $this->assertSame(10, (int) $invoice->fresh()->revision);
        $this->assertSame(4, (int) $invoice->fresh()->status_id);
        $this->assertSame(2, (int) $invoice->fresh()->workflow_status_id);
        $this->assertSame(0, $this->db->table('clubora.invoice_lines')->count());
    }

    public function test_reconciliation_confirms_identity_classifies_and_preserves_local_accounting(): void
    {
        $this->remote(10, ['title' => 'Beitragsrechnung 2024', 'positions' => [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag Saison 2024/2025']]]);
        $this->db->table('clubora.invoice_categories')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'contribution', 'active' => 1]);
        $this->db->table('clubora.seasons')->insert(['id' => 1, 'tenant_id' => 1, 'name' => '2024/2025', 'ends_on' => '2025-06-30']);
        $invoice = new Invoice;
        $invoice->forceFill(['tenant_id' => 1, 'member_id' => 101, 'bexio_invoice_id' => '10', 'revision' => 8, 'rounding_cents' => 0])->save();
        $this->db->table('clubora.invoice_lines')->insert(['tenant_id' => 1, 'invoice_id' => $invoice->id, 'description' => 'Local unchanged', 'net_amount' => 100, 'gross_amount' => 100, 'active' => 1, 'contribution' => 0]);
        $this->runImport(); // Existing native link must first remain blocked.
        $this->assertSame('native_connection_unverified', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $capture = ['connection_hash' => $this->hash, 'source_sha256' => str_repeat('a', 64), 'records' => [['invoice' => $this->invoices[10], 'contact' => $this->contacts[5], 'contact_status' => 200, 'currency' => ['name' => 'CHF']]]];
        $service = app(ImportedInvoiceReconciliationService::class);
        $before = Http::recorded()->count();
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(1, $plan['summary']['bindings_confirmed']);
        $this->assertSame(1, $plan['summary']['category_assigned']);
        $this->assertSame(1, $plan['summary']['season_assigned']);
        $this->assertNull($invoice->fresh()->invoice_category_id, 'Preview must never write');
        $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
        $this->assertSame(0, $service->run($this->actor, $this->tenant, $capture)['summary']['changes']);
        $this->assertSame(1, (int) $invoice->fresh()->season_id);
        $this->assertSame(1, (int) $invoice->fresh()->invoice_category_id);
        $this->assertSame(1, (int) $this->db->table('clubora.invoice_lines')->value('contribution'));
        $this->assertSame('Local unchanged', $this->db->table('clubora.invoice_lines')->value('description'));
        $this->assertSame($before, Http::recorded()->count(), 'Reconciliation is entirely local');
        $this->assertSame(0, $this->db->table('clubora.bexio_sandbox_dispatches')->count());
        $this->db->table('clubora.bexio_balances')->update(['cash_received_cents' => 123, 'cash_excess_cents' => 23]);
        $this->remote(10, ['kb_item_status_id' => 9, 'total_received_payments' => '100.000000', 'total_remaining_payments' => '0.000000']);
        $this->assertSame(1, $this->runImport()['preserved'], 'Audited native binding survives later refresh');
        $this->assertSame(3, (int) $invoice->fresh()->status_id);
        $this->assertSame(1, (int) $invoice->fresh()->season_id);
        $this->assertSame(123, (int) $this->db->table('clubora.bexio_balances')->value('cash_received_cents'));
        $this->assertSame(23, (int) $this->db->table('clubora.bexio_balances')->value('cash_excess_cents'));
        $capture['records'][0]['contact']['id'] = 99;
        $this->assertSame(1, $service->run($this->actor, $this->tenant, $capture)['summary']['review_reasons']['source_contact_mismatch']);
    }

    public function test_cancelled_or_amount_divergent_mirrors_never_become_aggregate_dues(): void
    {
        $this->remote(10, ['title' => 'Beitragsrechnung 2024', 'positions' => [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag Saison 2024/2025']], 'kb_item_status_id' => 19, 'total_credit_vouchers' => '100.000000', 'total_remaining_payments' => '0.000000']);
        $this->runImport();
        $this->db->table('clubora.invoice_categories')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'contribution', 'active' => 1]);
        $this->db->table('clubora.seasons')->insert(['id' => 1, 'tenant_id' => 1, 'name' => '2024/2025', 'ends_on' => '2025-06-30']);
        $capture = ['connection_hash' => $this->hash, 'source_sha256' => str_repeat('c', 64), 'records' => [['invoice' => $this->invoices[10], 'contact' => $this->contacts[5], 'currency' => ['name' => 'CHF']]]];
        $service = app(ImportedInvoiceReconciliationService::class);
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(0, $plan['summary']['contribution_lines_assigned']);
        $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
        $this->assertSame(0, (int) $this->db->table('clubora.invoice_lines')->value('contribution'));
        $this->assertSame(3, (int) Invoice::firstOrFail()->workflow_status_id);
        $this->db->table('clubora.invoice_lines')->update(['net_amount' => 99]);
        $capture['records'][0]['invoice']['kb_item_status_id'] = 8;
        $capture['records'][0]['invoice']['total_credit_vouchers'] = '0.000000';
        $capture['records'][0]['invoice']['total_remaining_payments'] = '100.000000';
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(1, $plan['summary']['native_amount_differences']);
        $this->assertSame(0, $plan['summary']['contribution_lines_assigned']);
        $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
        $this->assertSame(99, (int) $this->db->table('clubora.invoice_lines')->value('net_amount'));
        $this->assertSame(0, $service->run($this->actor, $this->tenant, $capture)['summary']['changes']);
    }

    public function test_reconciliation_seal_is_independent_of_member_query_row_order(): void
    {
        $this->db->table('clubora.members')->insert(['id' => 202, 'tenant_id' => 1, 'legacy_id' => 43, 'member_number' => 43, 'bexio_contact_id' => '6']);
        $this->remote(10, ['title' => 'Beitragsrechnung 2024']);
        $this->runImport();
        $this->db->table('clubora.invoice_categories')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'contribution', 'active' => 1]);
        $capture = ['connection_hash' => $this->hash, 'source_sha256' => str_repeat('d', 64), 'records' => [['invoice' => $this->invoices[10], 'contact' => $this->contacts[5], 'currency' => ['name' => 'CHF']]]];
        $service = app(ImportedInvoiceReconciliationService::class);
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->db->statement('PRAGMA reverse_unordered_selects=ON');
        $reordered = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame($plan['summary'], $reordered['summary']);
        $this->assertSame($plan['plan_hash'], $reordered['plan_hash']);
        $result = $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
        $this->assertTrue($result['applied']);
        $this->assertSame(0, $service->run($this->actor, $this->tenant, $capture)['summary']['changes']);
    }

    public function test_classification_only_preserves_financial_provider_and_status_state(): void
    {
        $this->remote(10, ['title' => 'Rechnung Forfait', 'positions' => [['type' => 'KbPositionCustom', 'text' => 'Forfait Spiel vom 09.06.2023']]]);
        $this->runImport();
        $this->db->table('clubora.invoice_categories')->insert(['id' => 2, 'tenant_id' => 1, 'code' => 'fine', 'active' => 1]);
        $this->db->table('clubora.seasons')->insert(['id' => 1, 'tenant_id' => 1, 'name' => '2022/2023', 'ends_on' => '2023-06-30']);
        $this->db->table('clubora.invoices')->update(['status_id' => 1]);
        $beforeLine = (array) $this->db->table('clubora.invoice_lines')->sole();
        $beforeMeta = (array) $this->db->table('clubora.bexio_invoice_imports')->sole();
        $beforeBalance = (array) $this->db->table('clubora.bexio_balances')->sole();
        $capture = ['connection_hash' => $this->hash, 'source_sha256' => str_repeat('f', 64), 'classification_only' => true, 'source_kind' => 'persisted_bexio_metadata',
            'records' => [['invoice' => $this->invoices[10], 'contact' => $this->contacts[5], 'currency' => ['name' => 'CHF']]]];
        $this->connectedAt = '2026-12-01T12:00:00Z'; // Existing local records remain classifiable after a provider session rotates.
        $service = app(ImportedInvoiceReconciliationService::class);
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(1, $plan['summary']['category_assigned']);
        $this->assertSame(1, $plan['summary']['season_assigned']);
        foreach (['payment_status_updated', 'line_status_updated', 'balances_refreshed', 'metadata_refreshed'] as $f) {
            $this->assertSame(0, $plan['summary'][$f]);
        }
        $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
        $this->assertSame(1, (int) Invoice::firstOrFail()->status_id);
        $this->assertSame($beforeLine, (array) $this->db->table('clubora.invoice_lines')->sole());
        $this->assertSame($beforeMeta, (array) $this->db->table('clubora.bexio_invoice_imports')->sole());
        $this->assertSame($beforeBalance, (array) $this->db->table('clubora.bexio_balances')->sole());
        $this->assertSame(0, $service->run($this->actor, $this->tenant, $capture)['summary']['changes']);
        $this->db->table('clubora.bexio_invoice_imports')->update(['positions' => '[]']);
        $rejected = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(1, $rejected['summary']['review_reasons']['persisted_source_snapshot_changed']);
        $this->assertSame(0, $rejected['summary']['changes']);
    }

    public function test_pristine_pure_contribution_markers_are_opt_in_and_preserve_manual_edits(): void
    {
        $this->remote(10, ['title' => 'Beitragsrechnung 2024', 'positions' => [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag Saison 2024/2025']]]);
        $this->runImport();
        $this->db->table('clubora.seasons')->insert(['id' => 1, 'tenant_id' => 1, 'name' => '2024/2025', 'ends_on' => '2025-06-30']);
        $this->db->table('clubora.invoice_categories')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'contribution', 'active' => 1]);
        $this->db->table('clubora.invoice_lines')->update(['created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00']);
        $capture = ['connection_hash' => $this->hash, 'source_sha256' => str_repeat('d', 64), 'classification_only' => true, 'source_kind' => 'persisted_bexio_metadata',
            'records' => [['invoice' => $this->invoices[10], 'contact' => $this->contacts[5], 'currency' => ['name' => 'CHF']]]];
        $service = app(ImportedInvoiceReconciliationService::class);
        $this->assertSame(0, $service->run($this->actor, $this->tenant, $capture)['summary']['contribution_lines_assigned']);
        $capture['classify_contribution_lines'] = true;
        $before = (array) $this->db->table('clubora.invoice_lines')->sole();
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(1, $plan['summary']['contribution_lines_assigned']);
        $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
        $after = (array) $this->db->table('clubora.invoice_lines')->sole();
        $this->assertSame(1, (int) $after['contribution']);
        unset($before['contribution'],$before['updated_at'],$after['contribution'],$after['updated_at']);
        $this->assertSame($before, $after);
        $this->assertSame(0, $service->run($this->actor, $this->tenant, $capture)['summary']['changes']);
        $this->db->table('clubora.invoice_lines')->update(['contribution' => false, 'updated_at' => '2026-12-02 00:00:00']);
        $blocked = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(0, $blocked['summary']['changes']);
        $this->assertSame(1, $blocked['summary']['review_reasons']['local_contribution_edit_preserved']);
    }

    public function test_followup_corrects_only_original_imported_financial_values_and_is_repeatable(): void
    {
        $this->remote(10, ['title' => 'Beitragsrechnung 2024', 'total' => '164.000000', 'total_net' => '164.000000', 'total_gross' => '164.000000', 'total_taxes' => '0.0000', 'total_remaining_payments' => '164.000000',
            'positions' => [['type' => 'KbPositionArticle', 'text' => 'Mitgliedsbeitrag Saison 2024/2025', 'amount' => '1.000000', 'unit_price' => '410.000000', 'tax_value' => '0.00', 'discount_in_percent' => '60.0000', 'position_total' => '164.000000']]]);
        $this->runImport();
        $this->db->table('clubora.invoices')->update(['legacy_id' => 71]);
        $this->db->table('clubora.bexio_invoice_imports')->update(['provider_owned' => false, 'state' => 'preserved']);
        $line = $this->db->table('clubora.invoice_lines')->sole();
        $this->db->table('clubora.invoice_lines')->where('id', $line->id)->update(['gross_amount' => 410, 'discount' => 0, 'net_amount' => 410, 'legacy_id' => 51, 'created_at' => '2026-11-22 00:00:00', 'updated_at' => '2026-11-22 00:00:00']);
        $line = $this->db->table('clubora.invoice_lines')->sole();
        $baseline = [];
        $key = hash_hmac('sha256', 'svs-import-baseline-v1', app('encrypter')->getKey(), true);
        foreach (['gross_amount', 'discount', 'net_amount'] as $f) {
            $baseline[$f] = hash_hmac('sha256', json_encode($line->$f, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), $key);
        }
        $capture = ['connection_hash' => $this->hash, 'source_sha256' => str_repeat('e', 64), 'reconcile_original_amounts' => true, 'financial_baselines' => [$line->id => $baseline],
            'records' => [['invoice' => $this->invoices[10], 'contact' => $this->contacts[5], 'currency' => ['name' => 'CHF'], 'selection' => ['amount' => true]]]];
        $service = app(ImportedInvoiceReconciliationService::class);
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(1, $plan['summary']['amounts_corrected']);
        $this->assertSame(410, (int) $this->db->table('clubora.invoice_lines')->value('net_amount'), 'Preview must not change money');
        $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
        $line = $this->db->table('clubora.invoice_lines')->sole();
        $this->assertSame(410, (int) $line->gross_amount);
        $this->assertSame(246, (int) $line->discount);
        $this->assertSame(164, (int) $line->net_amount);
        $this->assertSame('imported_invoice_amount_followup_20261208', json_decode($this->db->table('clubora.object_changes')->value('after_value'), true)['operation']);
        $this->assertSame(0, $service->run($this->actor, $this->tenant, $capture)['summary']['changes']);
        $this->db->table('clubora.invoice_lines')->update(['net_amount' => 165]);
        $again = $service->run($this->actor, $this->tenant, $capture);
        $this->assertSame(0, $again['summary']['amounts_corrected']);
        $this->assertSame(1, $again['summary']['review_reasons']['local_financial_edit_or_missing_import_baseline']);
        $this->assertSame(165, (int) $this->db->table('clubora.invoice_lines')->value('net_amount'));
    }

    public function test_reconciliation_stale_plan_is_rejected_without_changes(): void
    {
        $this->remote(10, ['title' => 'Beitragsrechnung 2024']);
        $this->runImport();
        $this->db->table('clubora.invoice_categories')->insert(['id' => 1, 'tenant_id' => 1, 'code' => 'contribution', 'active' => 1]);
        $capture = ['connection_hash' => $this->hash, 'source_sha256' => str_repeat('b', 64), 'records' => [['invoice' => $this->invoices[10], 'contact' => $this->contacts[5], 'currency' => ['name' => 'CHF']]]];
        $service = app(ImportedInvoiceReconciliationService::class);
        $plan = $service->run($this->actor, $this->tenant, $capture);
        $this->db->table('clubora.invoices')->update(['invoice_category_id' => 99]);
        try {
            $service->run($this->actor, $this->tenant, $capture, 'separate', $plan['plan_hash']);
            $this->fail('Stale plan accepted');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame(99, (int) Invoice::firstOrFail()->invoice_category_id);
        $this->assertSame(0, $this->db->table('clubora.object_changes')->count());
    }

    public function test_connection_changes_roll_back_and_none_provider_makes_no_calls(): void
    {
        $this->remote(10);
        $this->switchDuringRead = true;
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame(0, $result['cursor']);
        $this->assertSame(0, Invoice::count());
        $this->switchDuringRead = false;
        $this->connectedAt = '2026-11-28T12:00:00Z';
        $this->db->table('clubora.tenants')->where('id', 1)->update(['accounting_provider' => 'none']);
        $count = count(Http::recorded());
        try {
            $this->runImport();
            $this->fail('Disabled provider imported');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertCount($count, Http::recorded());
    }

    public function test_invalid_financials_remain_visible_without_financial_postings(): void
    {
        $this->remote(10, ['total_received_payments' => '25.000001']);
        $this->assertSame('attention', $this->runImport()['state']);
        $this->assertSame('invalid_financials', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $this->assertSame(0, $this->db->table('clubora.bexio_balances')->count());
        $this->assertSame(0, Invoice::count());
    }

    public function test_provider_ownership_guards_edits_transfers_and_pdf_connection(): void
    {
        $this->remote(10);
        $this->runImport();
        $invoice = Invoice::firstOrFail();
        $this->db->table('clubora.invoices')->where('id', $invoice->id)->update(['bexio_invoice_id' => null]);
        foreach ([
            fn () => app(BexioInvoiceImportService::class)->assertWritable($this->tenant, $invoice->id),
            fn () => app(BexioInvoiceTransferService::class)->transfer($this->actor, $this->tenant, $invoice->id, 1),
            fn () => app(BexioInvoiceTransferService::class)->transferNow($this->actor, $this->tenant, $invoice->id, 1),
            fn () => app(ErpNextInvoiceTransferService::class)->transfer($this->actor, $this->tenant, $invoice->id, 1),
            fn () => app(BexioInvoiceActionService::class)->execute($this->actor, $this->tenant, $invoice->id, 'issue'),
            fn () => app(BexioInvoiceActionService::class)->executeNow($this->actor, $this->tenant, $invoice->id, 'cancel'),
            fn () => app(BexioFinancialActionService::class)->execute($this->actor, $this->tenant, 'invoice', $invoice->id, 'payment_full'),
            fn () => app(CreditNoteService::class)->create($this->actor, $this->tenant, $invoice->id, []),
            fn () => app(CreditNoteService::class)->createRefund($this->actor, $this->tenant, $invoice->id, []),
            fn () => app(CustomerCreditService::class)->allocate($this->actor, $this->tenant, 1, 1, $invoice->id),
            fn () => app(BexioReconciliationService::class)->document($this->actor, $this->tenant, 'invoice', $invoice->id),
            fn () => app(InvoiceWorkflowService::class)->change($this->actor, $this->tenant, $invoice->id, 1, 'header', []),
        ] as $action) {
            try {
                $action();
                $this->fail('Provider-owned invoice was writable');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->db->table('clubora.invoices')->where('id', $invoice->id)->update(['bexio_invoice_id' => '10']);
        $this->mock(InvoiceAccessService::class, fn ($m) => $m->shouldReceive('visible')->andReturnUsing(fn () => Invoice::where('tenant_id', 1)));
        $this->assertSame('%PDF-1.7 synthetic', app(BexioInvoiceImportService::class)->pdf($this->actor, $this->tenant, $invoice->id));
        $this->connectedAt = '2026-11-28T18:00:00Z';
        $count = count(Http::recorded());
        try {
            app(BexioInvoiceImportService::class)->pdf($this->actor, $this->tenant, $invoice->id);
            $this->fail('PDF used replacement connection');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertCount($count, Http::recorded());
    }

    public function test_client_rejects_invalid_ids_before_remote_access(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        app(BexioInvoiceImportClient::class)->invoice($this->tenant, $this->hash, '../contact');
    }

    public function test_pdf_open_uses_import_binding_without_relaxing_native_sandbox_guard(): void
    {
        $this->remote(10);
        $this->runImport();
        $invoice = Invoice::firstOrFail();
        $this->mock(BexioSandboxFixtureService::class, fn ($m) => $m->makePartial()->shouldReceive('guardPdf')->never());
        $response = app(InvoicePdfService::class)->open($this->actor, $this->tenant, $invoice->id, true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('%PDF-1.7 synthetic', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->db->table('clubora.bexio_invoice_imports')->update(['provider_owned' => false, 'state' => 'preserved']);
        $this->mock(BexioSandboxFixtureService::class, fn ($m) => $m->makePartial()->shouldReceive('guardPdf')->once()->andReturnNull());
        $native = app(InvoicePdfService::class)->open($this->actor, $this->tenant, $invoice->id, true, true);
        $this->assertSame(200, $native->getStatusCode());
    }

    public function test_pdf_member_mismatch_and_denied_invoice_visibility_never_call_provider(): void
    {
        $this->remote(10);
        $this->runImport();
        $invoice = Invoice::firstOrFail();
        $count = count(Http::recorded());
        $this->db->table('clubora.invoices')->where('id', $invoice->id)->update(['member_id' => 999]);
        try {
            app(BexioInvoiceImportService::class)->pdf($this->actor, $this->tenant, $invoice->id);
            $this->fail('Changed member opened source PDF');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->mock(InvoiceAccessService::class, fn ($m) => $m->shouldReceive('visible')->andReturnUsing(fn () => Invoice::whereRaw('1=0')));
        try {
            app(InvoicePdfService::class)->open($this->actor, $this->tenant, $invoice->id, true);
            $this->fail('Invisible invoice opened');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }
        $this->assertCount($count, Http::recorded());
    }

    public function test_new_connection_with_reused_remote_id_never_duplicates_or_rebinds_old_invoice(): void
    {
        $this->remote(10);
        $this->runImport();
        $invoice = Invoice::firstOrFail();
        $this->connectedAt = '2026-11-28T18:00:00Z';
        $this->hash = hash('sha256', 'fixture-fingerprint'."\0".$this->connectedAt);
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame(1, Invoice::count());
        $this->assertSame(2, $this->db->table('clubora.bexio_invoice_imports')->count());
        $this->assertSame('native_connection_unverified', $this->db->table('clubora.bexio_invoice_imports')->where('connection_hash', $this->hash)->value('attention_code'));
        $this->assertSame(1, (int) $invoice->fresh()->revision);
    }

    public function test_missing_mapping_and_unsupported_currency_are_retryable_attention(): void
    {
        $this->remote(10);
        $this->currency = 'EUR';
        $this->runImport();
        $this->assertSame('unsupported_currency', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $this->currency = 'CHF';
        $this->db->table('clubora.invoice_statuses')->update(['active' => false]);
        $this->runImport();
        $this->assertSame('status_mapping_missing', $this->db->table('clubora.bexio_invoice_imports')->value('attention_code'));
        $this->assertSame(0, Invoice::count());
        $this->db->table('clubora.invoice_statuses')->update(['active' => true]);
        $this->assertSame('completed', $this->runImport()['state']);
        $this->assertSame(1, Invoice::count());
    }

    public function test_revoked_admin_and_cross_tenant_imports_are_denied_before_http(): void
    {
        $this->remote(10);
        $this->db->table('clubora.tenant_accounts')->where('account_id', 1)->update(['role' => 'trainer']);
        foreach ([$this->tenant, Tenant::findOrFail(2)] as $tenant) {
            try {
                app(BexioInvoiceImportService::class)->run($this->actor, $tenant, $this->hash);
                $this->fail('Unauthorized import');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        Http::assertNothingSent();
        $this->assertSame(0, $this->db->table('clubora.bexio_invoice_import_runs')->count());
    }

    public function test_cursor_version_conflict_discards_fetched_page_even_if_offset_is_unchanged(): void
    {
        $this->remote(10);
        $this->db->table('clubora.bexio_invoice_import_cursors')->insert(['tenant_id' => 1,
            'connection_hash' => $this->hash, 'offset' => 0, 'version' => 1]);
        $this->duringRead = function ($path) {
            if ($path === '/3.0/currencies/1') {
                $this->db->table('clubora.bexio_invoice_import_cursors')->update(['version' => 3]);
            }
        };
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame(0, $result['pages']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(3, (int) $this->db->table('clubora.bexio_invoice_import_cursors')->value('version'));
    }

    public function test_actor_revocation_after_remote_reads_prevents_page_apply(): void
    {
        $this->remote(10);
        $this->duringRead = function ($path) {
            if ($path === '/3.0/currencies/1') {
                $this->db->table('clubora.tenant_accounts')->update(['role' => 'member']);
            }
        };
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->db->table('clubora.bexio_invoice_import_cursors')->count());
    }

    public function test_member_identifier_query_runs_once_per_page_inside_apply_not_per_invoice(): void
    {
        $this->remote(10);
        $this->remote(11);
        $this->db->enableQueryLog();
        $this->db->flushQueryLog();
        $this->assertSame(2, $this->runImport()['imported']);
        $queries = array_filter($this->db->getQueryLog(), fn ($q) => str_contains($q['query'], 'from "clubora"."members"'));
        $this->db->disableQueryLog();
        $this->assertCount(1, $queries);
    }

    public function test_elapsed_deadline_discards_incomplete_page_without_advancing_cursor(): void
    {
        $this->remote(10);
        $this->duringRead = function ($path) {
            if ($path === '/2.0/kb_invoice/10') {
                usleep(1_050_000);
            }
        };
        $result = app(BexioInvoiceImportService::class)->run($this->actor, $this->tenant, $this->hash, 10, 2, 1);
        $this->assertSame('attention', $result['state']);
        $this->assertSame(0, $result['cursor']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->db->table('clubora.bexio_invoice_import_cursors')->count());
        Http::assertSentCount(2);
    }

    public function test_parent_pdf_uses_native_member_visibility_without_backoffice_download_grant(): void
    {
        $this->remote(10);
        $this->runImport();
        $invoice = Invoice::firstOrFail();
        $this->db->statement('ALTER TABLE clubora.tenant_accounts ADD COLUMN portal_enabled INTEGER');
        $this->db->statement('CREATE TABLE clubora.account_member_links (account_id INTEGER, tenant_id INTEGER, member_id INTEGER, kind TEXT, state TEXT)');
        $this->db->table('clubora.accounts')->insert([['id' => 2, 'active' => 1], ['id' => 3, 'active' => 1]]);
        $this->db->table('clubora.tenant_accounts')->insert([
            ['account_id' => 2, 'tenant_id' => 1, 'role' => 'member', 'portal_enabled' => 1],
            ['account_id' => 3, 'tenant_id' => 1, 'role' => 'member', 'portal_enabled' => 1],
        ]);
        $this->db->table('clubora.account_member_links')->insert(['account_id' => 2, 'tenant_id' => 1,
            'member_id' => 101, 'kind' => 'parent', 'state' => 'approved']);
        // The member-access contract supplies the approved child scope; its age rules use PostgreSQL intervals.
        $this->mock(MemberAccessService::class, function ($m) {
            $m->shouldReceive('canEnter')->andReturnTrue();
            $m->shouldReceive('visibleMembers')->andReturnUsing(fn ($actor, $tenant) => Member::where('tenant_id', $tenant->id)
                ->whereIn('id', $this->db->table('clubora.account_member_links')->where('tenant_id', $tenant->id)
                    ->where('account_id', $actor->id)->where('kind', 'parent')->where('state', 'approved')->select('member_id')));
        });
        $parent = Account::findOrFail(2);
        $this->assertFalse(app(ModulePermissionService::class)->allows($parent, $this->tenant, 'invoices', 'download'));
        $this->assertSame('%PDF-1.7 synthetic', app(BexioInvoiceImportService::class)->pdf($parent, $this->tenant, $invoice->id));
        $this->assertSame(200, app(InvoicePdfService::class)->open($parent, $this->tenant, $invoice->id, true)->getStatusCode());
        $count = count(Http::recorded());
        try {
            app(BexioInvoiceImportService::class)->pdf(Account::findOrFail(3), $this->tenant, $invoice->id);
            $this->fail('Unlinked member opened child invoice');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }
        $this->assertCount($count, Http::recorded());
    }

    public function test_aggregate_page_size_failure_never_commits_partial_mirrors(): void
    {
        $this->listIdsOnly = true;
        foreach ([10, 11, 12] as $id) {
            $this->remote($id, ['positions' => [['text' => str_repeat('x', 5_500_000)]]]);
        }
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame(0, $result['cursor']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->db->table('clubora.bexio_invoice_import_cursors')->count());
    }

    public function test_enclosing_transaction_is_rejected_before_http(): void
    {
        $this->db->beginTransaction();
        try {
            $this->runImport();
            $this->fail('Import accepted an enclosing transaction');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        } finally {
            $this->db->rollBack();
        }
        Http::assertNothingSent();
    }

    public function test_native_preserved_invoice_attention_blocks_pdf_before_any_fallback_get(): void
    {
        $this->remote(10);
        $invoice = new Invoice;
        $invoice->forceFill(['tenant_id' => 1, 'member_id' => 101, 'bexio_invoice_id' => '10'])->save();
        $this->db->table('clubora.bexio_sandbox_dispatches')->insert(['tenant_id' => 1, 'kind' => 'invoice',
            'invoice_id' => $invoice->id, 'remote_id' => '10', 'connection_hash' => $this->hash]);
        $this->assertSame(1, $this->runImport()['preserved']);
        $this->contacts[5]['nr'] = '999';
        $this->assertSame('attention', $this->runImport()['state']);
        $this->assertFalse(app(BexioInvoiceImportService::class)->providerOwned($this->tenant, $invoice->id));
        $count = count(Http::recorded());
        $this->mock(BexioSandboxFixtureService::class, fn ($m) => $m->makePartial()->shouldReceive('guardPdf')->never());
        $response = app(InvoicePdfService::class)->open($this->actor, $this->tenant, $invoice->id, true);
        $this->assertSame(503, $response->getStatusCode());
        $this->assertCount($count, Http::recorded());
        $this->assertSame(1, Invoice::count());
    }

    private function useRealTokenRefresh(bool $expired): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->db->statement('CREATE TABLE clubora.tenant_settings (id INTEGER PRIMARY KEY, tenant_id INTEGER, area TEXT, key TEXT,
            encrypted_value TEXT, label TEXT, value_type TEXT, is_secret INTEGER, enabled INTEGER, created_at TEXT, updated_at TEXT)');
        $this->db->table('clubora.tenant_settings')->insert(['tenant_id' => 1, 'area' => 'bexio',
            'key' => BexioConnectionService::CONNECTION_KEY, 'encrypted_value' => Crypt::encryptString(json_encode([
                'fingerprint' => 'fixture-fingerprint', 'connected_at' => $this->connectedAt, 'connected_by' => 1,
                'access_token' => 'cached-fixture-token', 'refresh_token' => 'fixture-refresh', 'expires_at' => $expired ? 0 : time() + 3600,
            ], JSON_THROW_ON_ERROR))]);
        $service = \Mockery::mock(BexioConnectionService::class)->makePartial();
        $service->shouldReceive('configuration')->andReturnUsing(fn () => ['id' => 'fixture-client', 'secret' => 'fixture-client-secret',
            'fingerprint' => $this->configurationFingerprint]);
        $this->app->instance(BexioConnectionService::class, $service);
    }

    public function test_reauthorizing_same_company_preserves_pdf_and_rejects_other_company(): void
    {
        $this->remote(10);
        $this->useRealTokenRefresh(false);
        $this->assertSame('completed', $this->runImport()['state']);
        $invoice = Invoice::firstOrFail();
        $service = app(BexioConnectionService::class);
        $tokens = ['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'token_type' => 'Bearer', 'expires_in' => 3600];
        $service->connect($this->tenant, $tokens, $this->configurationFingerprint, $this->actor->id, 123);
        $this->assertSame($this->hash, $service->invoiceBinding($this->tenant));
        $this->assertNotSame($this->hash, app(BexioSandboxFixtureService::class)->connectionHash($this->tenant));
        $this->assertSame('%PDF-1.7 synthetic', app(BexioInvoiceImportService::class)->pdf($this->actor, $this->tenant, $invoice->id));

        $before = $service->connection($this->tenant);
        try {
            $service->connect($this->tenant, $tokens, $this->configurationFingerprint, $this->actor->id, 456);
            $this->fail('Expected a company mismatch');
        } catch (\App\ClubUnio\Services\BexioConnectionCheckFailed $error) {
            $this->assertSame('company_mismatch', $error->reason);
        }
        $this->assertSame($before, $service->connection($this->tenant));
    }

    public function test_valid_cached_token_uses_shared_service_without_oauth_http(): void
    {
        $this->remote(10);
        $this->useRealTokenRefresh(false);
        $this->assertSame('completed', $this->runImport()['state']);
        $invoice = Invoice::firstOrFail();
        $this->assertSame('%PDF-1.7 synthetic', app(BexioInvoiceImportService::class)->pdf($this->actor, $this->tenant, $invoice->id));
        Http::assertNotSent(fn ($request) => $request->url() === BexioOidcClient::TOKEN_ENDPOINT);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer cached-fixture-token'));
    }

    public function test_expired_tokens_refresh_for_import_and_pdf_without_holding_data_get_locks(): void
    {
        $this->remote(10);
        $this->useRealTokenRefresh(true);
        $this->assertSame('completed', $this->runImport()['state']);
        $service = app(BexioConnectionService::class);
        $connection = $service->connection($this->tenant);
        $this->assertSame('rotated-fixture-refresh', $connection['refresh_token']);
        $this->assertSame($this->hash, app(BexioSandboxFixtureService::class)->connectionHash($this->tenant));
        $connection['expires_at'] = 0;
        $this->db->table('clubora.tenant_settings')->update(['encrypted_value' => Crypt::encryptString(json_encode($connection, JSON_THROW_ON_ERROR))]);
        $this->assertSame('%PDF-1.7 synthetic', app(BexioInvoiceImportService::class)->pdf($this->actor, $this->tenant, Invoice::firstOrFail()->id));
        $this->assertCount(2, Http::recorded(fn ($request) => $request->url() === BexioOidcClient::TOKEN_ENDPOINT));
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer refreshed-fixture-token'));
    }

    public function test_failed_shared_refresh_persists_attention_without_data_get_or_cursor_advance(): void
    {
        $this->remote(10);
        $this->useRealTokenRefresh(true);
        $this->refreshStatus = 400;
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame(0, $result['cursor']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, $this->db->transactionLevel());
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => $request->method() === 'GET');
        $this->assertSame('fixture-refresh', app(BexioConnectionService::class)->connection($this->tenant)['refresh_token']);
    }

    public function test_configuration_changed_during_refresh_blocks_data_get(): void
    {
        $this->remote(10);
        $this->useRealTokenRefresh(true);
        $this->duringRefresh = function () {
            $this->configurationFingerprint = 'changed-fixture-configuration';
        };
        $this->assertSame('attention', $this->runImport()['state']);
        $this->assertSame(0, Invoice::count());
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => $request->method() === 'GET');
    }

    public function test_connection_hash_changed_by_token_preparation_blocks_data_get(): void
    {
        $this->remote(10);
        $this->mock(BexioConnectionService::class, function ($m) {
            $m->makePartial();
            $m->shouldReceive('connection')->andReturnUsing(fn () => ['fingerprint' => 'fixture-fingerprint', 'connected_at' => $this->connectedAt]);
            $m->shouldReceive('configuration')->andReturn(['fingerprint' => 'fixture-fingerprint']);
            $m->shouldReceive('accessToken')->once()->andReturnUsing(function () {
                $this->connectedAt = '2026-11-28T18:00:00Z';

                return 'synthetic-token';
            });
        });
        $result = $this->runImport();
        $this->assertSame('attention', $result['state']);
        $this->assertSame(0, $result['cursor']);
        Http::assertNothingSent();
    }

    public function test_profile_still_needs_explicit_download_permission_for_import_pdf(): void
    {
        $this->remote(10);
        $this->runImport();
        $this->db->unprepared(<<<'SQL'
ALTER TABLE clubora.tenant_accounts ADD COLUMN access_profile_id INTEGER;
CREATE TABLE clubora.account_roles (code TEXT, active INTEGER);
CREATE TABLE clubora.access_profiles (id INTEGER, tenant_id INTEGER, active INTEGER, permissions TEXT);
SQL);
        $this->db->table('clubora.accounts')->insert(['id' => 2, 'active' => 1]);
        $this->db->table('clubora.account_roles')->insert(['code' => 'profile', 'active' => 1]);
        $this->db->table('clubora.access_profiles')->insert(['id' => 1, 'tenant_id' => 1, 'active' => 1,
            'permissions' => json_encode(['invoices.view'])]);
        $this->db->table('clubora.tenant_accounts')->insert(['account_id' => 2, 'tenant_id' => 1,
            'role' => 'profile', 'access_profile_id' => 1]);
        $count = count(Http::recorded());
        try {
            app(BexioInvoiceImportService::class)->pdf(Account::findOrFail(2), $this->tenant, Invoice::firstOrFail()->id);
            $this->fail('Profile without download permission opened PDF');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertCount($count, Http::recorded());
    }

    public function test_list_metadata_is_one_bounded_owner_joined_query_without_http(): void
    {
        $this->remote(10);
        $this->remote(11);
        $this->runImport();
        $ids = Invoice::orderBy('id')->pluck('id')->all();
        $count = count(Http::recorded());
        $this->db->enableQueryLog();
        $this->db->flushQueryLog();
        $metadata = app(BexioInvoiceImportService::class)->listMetadata($this->tenant, $ids);
        $queries = array_filter($this->db->getQueryLog(), fn ($q) => str_contains($q['query'], 'from "clubora"."bexio_invoice_imports"'));
        $this->db->disableQueryLog();
        $this->assertCount(1, $queries);
        $this->assertSame($ids, $metadata->keys()->all());
        $this->assertSame('RE-10', $metadata[$ids[0]]->document_nr);
        $this->assertSame('2020-01-01', $metadata[$ids[0]]->issued_on);
        $this->assertFalse(property_exists($metadata[$ids[0]], 'positions'));
        $this->assertTrue(app(BexioInvoiceImportService::class)->listMetadata(Tenant::findOrFail(2), $ids)->isEmpty());
        $this->db->table('clubora.invoices')->where('id', $ids[0])->update(['member_id' => 999]);
        $this->db->table('clubora.bexio_invoice_imports')->where('invoice_id', $ids[1])->update(['state' => 'attention']);
        $this->assertTrue(app(BexioInvoiceImportService::class)->listMetadata($this->tenant, $ids)->isEmpty());
        $this->assertCount($count, Http::recorded());
    }

    public function test_list_metadata_hides_old_connections_and_ambiguous_current_rows(): void
    {
        $this->remote(10);
        $this->runImport();
        $id = Invoice::firstOrFail()->id;
        $count = count(Http::recorded());
        $this->connectedAt = '2026-11-28T18:00:00Z';
        $this->assertTrue(app(BexioInvoiceImportService::class)->listMetadata($this->tenant, [$id])->isEmpty());
        $this->connectedAt = '2026-11-28T12:00:00Z';
        $row = (array) $this->db->table('clubora.bexio_invoice_imports')->first();
        unset($row['id']);
        $row['remote_id'] = '99';
        $this->db->table('clubora.bexio_invoice_imports')->insert($row);
        $this->assertTrue(app(BexioInvoiceImportService::class)->listMetadata($this->tenant, [$id])->isEmpty());
        $this->assertCount($count, Http::recorded());
    }

    public function test_list_metadata_is_empty_before_migration_and_rejects_oversized_batches(): void
    {
        $this->db->getSchemaBuilder()->drop('clubora.bexio_invoice_imports');
        $this->assertTrue(app(BexioInvoiceImportService::class)->listMetadata($this->tenant, [1])->isEmpty());
        $this->assertTrue(app(BexioInvoiceImportService::class)->listMetadata($this->tenant, [])->isEmpty());
        Http::assertNothingSent();
        $this->expectException(HttpException::class);
        app(BexioInvoiceImportService::class)->listMetadata($this->tenant, range(1, 101));
    }
}
