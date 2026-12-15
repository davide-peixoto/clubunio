<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AccountingProvider;
use App\ClubUnio\Services\ErpNextConfiguration;
use App\ClubUnio\Services\ErpNextExpenseTransferService;
use App\ClubUnio\Services\TenantDocumentStorage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class ErpNextExpenseTransferTest extends TestCase
{
    private Account $actor;

    private Tenant $tenant;

    private array $remote = [];

    private bool $dropResponse = true;

    private bool $dropIssueResponse = false;

    private bool $dropCreditResponse = false;

    private array $receipts = [];

    private bool $loseSecondReceiptResponse = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('In-memory SQLite required');
        }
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
            'tenants' => 'id INTEGER PRIMARY KEY, active BOOLEAN, slug TEXT, accounting_provider TEXT, updated_at TEXT',
            'accounts' => 'id INTEGER PRIMARY KEY, active BOOLEAN, api_only BOOLEAN',
            'tenant_accounts' => 'tenant_id INTEGER, account_id INTEGER, role TEXT',
            'tenant_settings' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, area TEXT, key TEXT, label TEXT, enabled BOOLEAN, value_type TEXT, is_secret BOOLEAN, encrypted_value TEXT, created_at TEXT, updated_at TEXT',
            'setting_changes' => 'tenant_id INTEGER, setting_id INTEGER, actor_id INTEGER',
            'members' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, first_name TEXT, last_name TEXT, company TEXT, street TEXT, email TEXT',
            'expense_statuses' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, code TEXT, active BOOLEAN',
            'expense_types' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, name TEXT, active BOOLEAN DEFAULT TRUE, receipt_required BOOLEAN DEFAULT FALSE',
            'expenses' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, member_id INTEGER, status_id INTEGER, revision INTEGER, active BOOLEAN, payment_released_on TEXT, paid_on TEXT, legacy_id INTEGER, bexio_bill_id TEXT',
            'expense_lines' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, expense_id INTEGER, expense_type_id INTEGER, amount NUMERIC, active BOOLEAN, storage_reference TEXT, filename TEXT',
            'document_uploads' => 'tenant_id INTEGER, kind TEXT, object_id INTEGER, state TEXT',
            'erpnext_expense_transfers' => "tenant_id INTEGER, expense_id INTEGER PRIMARY KEY, source_revision INTEGER, reference TEXT UNIQUE, origin TEXT, total_cents INTEGER, remote_id TEXT, state TEXT DEFAULT 'pending', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT",
            'erpnext_invoice_transfers' => 'tenant_id INTEGER, state TEXT',
            'bexio_sandbox_dispatches' => 'tenant_id INTEGER, expense_id INTEGER, kind TEXT',
            'object_changes' => 'tenant_id INTEGER, actor_id INTEGER, object_type TEXT, object_id INTEGER, before_value TEXT, after_value TEXT',
        ] as $table => $columns) {
            $db->statement('CREATE TABLE clubora.'.$table.' ('.$columns.')');
        }
        foreach ([1, 2] as $id) {
            $this->table('tenants')->insert(['id' => $id, 'active' => true, 'slug' => 'club-'.$id, 'accounting_provider' => 'erpnext']);
            $this->table('tenant_accounts')->insert(['account_id' => 1, 'tenant_id' => $id, 'role' => 'admin']);
        }
        $this->table('accounts')->insert(['id' => 1, 'active' => true, 'api_only' => false]);
        $this->table('members')->insert(['id' => 1, 'tenant_id' => 1, 'first_name' => 'Synthetic', 'last_name' => 'Member',
            'email' => 'private@example.test']);
        $this->table('expense_statuses')->insert([
            ['id' => 1, 'tenant_id' => 1, 'code' => 'Z', 'active' => true],
            ['id' => 2, 'tenant_id' => 1, 'code' => 'F', 'active' => true],
        ]);
        $this->table('expense_types')->insert(['id' => 1, 'tenant_id' => 1, 'name' => 'Transport']);
        $this->table('expenses')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 1, 'status_id' => 1,
            'revision' => 3, 'active' => true, 'payment_released_on' => '2026-11-16']);
        foreach ([1, 2] as $id) {
            $this->table('expense_lines')->insert(['id' => $id, 'tenant_id' => 1, 'expense_id' => 1,
                'expense_type_id' => 1, 'amount' => 10.115, 'active' => true, 'storage_reference' => 'private-receipt']);
        }
        $this->actor = Account::findOrFail(1);
        $this->tenant = Tenant::findOrFail(1);
        app(ErpNextConfiguration::class)->save($this->actor, $this->tenant, [
            'company' => 'Sandbox', 'company_address' => 'Sandbox-Billing', 'territory' => 'Switzerland',
            'customer_group' => 'Individual', 'item_code' => 'DUES', 'income_account' => 'Membership',
            'supplier_group' => 'Services', 'expense_item_code' => 'EXPENSE', 'expense_account' => 'Reimbursements',
            'due_days' => 30, 'api_key' => 'fixture-key', 'api_secret' => 'fixture-secret',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://erp.example.test/*' => $this->handleRemote(...)]);
    }

    public function test_approved_expense_creates_one_unpaid_draft_and_refreshes_read_only(): void
    {
        $service = app(ErpNextExpenseTransferService::class);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 3), 503);
        $this->assertSame('pending', $service::query($this->tenant)->value('state'));
        try {
            app(AccountingProvider::class)->choose($this->actor, $this->tenant, 'bexio', 'erpnext');
            $this->fail('An unconfirmed payable must block a provider change.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('provider', $e->errors());
        }
        $draft = $service->transfer($this->actor, $this->tenant, 1, 3);
        $this->assertSame('draft', $draft->state);
        $this->assertSame(2023, (int) $draft->total_cents);
        $this->assertCount(1, $this->remote['Supplier']);
        $this->assertCount(1, $this->remote['Purchase Invoice']);
        $this->assertSame($draft->remote_id, $service->transfer($this->actor, $this->tenant, 1, 3)->remote_id);
        $this->remote['Purchase Invoice'][$draft->remote_id]['docstatus'] = 1;
        foreach ([['20.23', 'open'], ['5.00', 'part_paid'], ['0.00', 'paid']] as [$outstanding, $state]) {
            $this->remote['Purchase Invoice'][$draft->remote_id]['outstanding_amount'] = $outstanding;
            $this->assertSame($state, $service->refresh($this->actor, $this->tenant, 1)->state);
        }
        $this->assertNull($this->table('expenses')->where('id', 1)->value('paid_on'));
        $this->assertSame(1, (int) $this->table('expenses')->where('id', 1)->value('status_id'));
        $this->assertCount(2, Http::recorded(fn (Request $request) => $request->method() === 'POST'));
    }

    public function test_rejects_wrong_tenant_wrong_provider_unapproved_and_already_linked_before_http(): void
    {
        $service = app(ErpNextExpenseTransferService::class);
        $this->reject(fn () => $service->transfer($this->actor, Tenant::findOrFail(2), 1, 3), 404);
        $this->table('expenses')->where('id', 1)->update(['status_id' => 2]);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 3), 409);
        $this->table('expenses')->where('id', 1)->update(['status_id' => 1, 'bexio_bill_id' => 'existing-bill']);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 3), 409);
        $this->table('expenses')->where('id', 1)->update(['bexio_bill_id' => null]);
        $this->table('tenants')->where('id', 1)->update(['accounting_provider' => 'bexio']);
        $this->reject(fn () => $service->transfer($this->actor, $this->tenant, 1, 3), 409);
        Http::assertNothingSent();
    }

    public function test_managed_expense_posting_recovers_lost_response_and_guards_cancellation(): void
    {
        $this->useManagedSite();

        $service = app(ErpNextExpenseTransferService::class);
        $this->dropResponse = false;
        $draft = $service->transfer($this->actor, $this->tenant, 1, 3);
        $this->assertSame('draft', $draft->state);
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 2, 'issue'), 409);
        $this->reject(fn () => $service->act($this->actor, Tenant::findOrFail(2), 1, 3, 'issue'), 404);

        $this->dropIssueResponse = true;
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 3, 'issue'), 503);
        $this->assertSame('draft', $service::query($this->tenant)->value('state'));
        $this->assertSame('open', $service->act($this->actor, $this->tenant, 1, 3, 'issue')->state);
        $this->assertSame('open', $service->act($this->actor, $this->tenant, 1, 3, 'issue')->state);

        $this->remote['Purchase Invoice'][$draft->remote_id]['outstanding_amount'] = '19.23';
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 3, 'cancel'), 409);
        $this->remote['Purchase Invoice'][$draft->remote_id]['outstanding_amount'] = '20.23';
        $this->assertSame('cancelled', $service->act($this->actor, $this->tenant, 1, 3, 'cancel')->state);
        $this->assertSame('cancelled', $service->act($this->actor, $this->tenant, 1, 3, 'cancel')->state);
        $this->assertCount(2, Http::recorded(fn (Request $request) => str_ends_with($request->url(), 'finance.expense_action')));
        $this->assertSame(2, $this->table('object_changes')->where('object_type', 'expenses')->count());
        $this->assertNull($this->table('expenses')->where('id', 1)->value('paid_on'));
    }

    public function test_private_receipt_upload_validates_ownership_and_resumes_after_timeout(): void
    {
        $this->useManagedSite();
        $service = app(ErpNextExpenseTransferService::class);
        $this->dropResponse = false;
        $service->transfer($this->actor, $this->tenant, 1, 3);
        $profile = '68475511-24fd-450e-8318-48892a5052de';
        $refs = [1 => "clubunio/storage/$profile/expenses/1/1/$profile.pdf", 2 => "clubunio/storage/$profile/expenses/1/2/$profile.pdf"];
        $this->table('expense_lines')->where('id', 1)->update(['storage_reference' => str_replace('expenses/1/', 'expenses/2/', $refs[1])]);
        $this->reject(fn () => $service->attachReceipts($this->actor, $this->tenant, 1, 3), 422);
        foreach ($refs as $id => $reference) {
            $this->table('expense_lines')->where('id', $id)->update(['storage_reference' => $reference]);
        }
        $this->table('document_uploads')->insert(['tenant_id' => 1, 'kind' => 'expense', 'object_id' => 1, 'state' => 'pending']);
        $this->reject(fn () => $service->attachReceipts($this->actor, $this->tenant, 1, 3), 422);
        $this->table('document_uploads')->where('object_id', 1)->update(['state' => 'committed']);
        $this->reject(fn () => $service->attachReceipts($this->actor, $this->tenant, 1, 2), 409);
        $this->assertSame([], $this->receipts);

        $this->partialMock(TenantDocumentStorage::class, function ($mock) use ($refs): void {
            foreach ($refs as $id => $reference) {
                $mock->shouldReceive('readExpense')->withArgs(fn ($tenant, $name) => $tenant->id === 1 && $name === $reference)
                    ->twice()->andReturn("%PDF-1.4\nReceipt $id");
            }
        });
        $this->loseSecondReceiptResponse = true;
        $this->reject(fn () => $service->attachReceipts($this->actor, $this->tenant, 1, 3), 503);
        $this->assertCount(2, $this->receipts);
        $this->assertSame(0, $this->table('object_changes')->count());
        $before = $this->receipts;
        $this->assertSame(2, $service->attachReceipts($this->actor, $this->tenant, 1, 3));
        $this->assertSame($before, $this->receipts);
        $this->assertSame(1, $this->table('object_changes')->where('object_type', 'expenses')->count());
        $this->assertSame('draft', $service::query($this->tenant)->value('state'));
        foreach ($refs as $id => $reference) {
            $this->assertSame($reference, $this->table('expense_lines')->where('id', $id)->value('storage_reference'));
        }
    }

    public function test_full_supplier_credit_recovers_after_timeout_without_marking_expense_paid(): void
    {
        $this->useManagedSite();
        config(['clubunio-accounting-balances.enabled' => true]);
        $db = DB::connection('clubunio');
        foreach (['credit_requested_on TEXT', 'credit_remote_id TEXT', 'balance_observed_at TEXT', 'balance_state TEXT',
            'balance_due_on TEXT', 'balance_remaining_cents INTEGER'] as $column) {
            $db->statement('ALTER TABLE clubora.erpnext_expense_transfers ADD COLUMN '.$column);
        }
        $this->dropResponse = false;
        $service = app(ErpNextExpenseTransferService::class);
        $draft = $service->transfer($this->actor, $this->tenant, 1, 3);
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 3), 409);
        $service->act($this->actor, $this->tenant, 1, 3, 'issue');
        $this->reject(fn () => $service->credit($this->actor, Tenant::findOrFail(2), 1, 3), 404);
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 2), 409);
        $invoice = &$this->remote['Purchase Invoice'][$draft->remote_id];
        $invoice['outstanding_amount'] = '10.23';
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 3), 409);
        $this->assertNull($service::query($this->tenant)->value('credit_requested_on'));
        $invoice['outstanding_amount'] = '20.23';
        $this->dropCreditResponse = true;
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 3), 503);
        $requestedOn = $service::query($this->tenant)->value('credit_requested_on');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/D', $requestedOn);
        $this->assertSame('open', $service::query($this->tenant)->value('state'));
        $this->assertCount(2, $this->remote['Purchase Invoice']);
        $this->reject(fn () => $service->refresh($this->actor, $this->tenant, 1), 409);
        $this->reject(fn () => $service->act($this->actor, $this->tenant, 1, 3, 'cancel'), 409);

        $this->remote['Purchase Invoice']['Debit-Note-1']['supplier'] = 'Wrong supplier';
        $this->reject(fn () => $service->credit($this->actor, $this->tenant, 1, 3), 409);
        $this->assertNull($service::query($this->tenant)->value('credit_remote_id'));
        $this->remote['Purchase Invoice']['Debit-Note-1']['supplier'] = 'Supplier-1';
        $confirmed = $service->credit($this->actor, $this->tenant, 1, 3);
        $this->assertSame('credited', $confirmed->state);
        $this->assertSame('credited', $confirmed->balance_state);
        $this->assertSame(0, $confirmed->balance_remaining_cents);
        $this->assertSame('Debit-Note-1', $confirmed->credit_remote_id);
        $this->assertSame($requestedOn, $confirmed->credit_requested_on);
        $this->assertSame('credited', $service->credit($this->actor, $this->tenant, 1, 3)->state);
        $this->assertSame('credited', $service->refresh($this->actor, $this->tenant, 1)->state);
        $this->assertCount(2, $this->remote['Purchase Invoice']);
        $this->assertSame(2, $this->table('object_changes')->where('object_type', 'expenses')->count());
        $this->assertNull($this->table('expenses')->where('id', 1)->value('paid_on'));
    }

    private function useManagedSite(): void
    {
        $site = '68475511-24fd-450e-8318-48892a5052de';
        $origin = ErpNextSites::origin($site);
        config(['app.url' => 'https://dev.clubunio.ch', 'clubunio-erpnext-sites.enabled' => true]);
        $db = DB::connection('clubunio');
        $db->statement('CREATE TABLE clubora.erpnext_sites (id TEXT PRIMARY KEY, tenant_id INTEGER, origin TEXT, company TEXT, state TEXT)');
        $db->statement('CREATE TABLE clubora.erpnext_member_links (site_id TEXT, tenant_id INTEGER, member_id INTEGER, kind TEXT, remote_id TEXT, attempted_at TEXT, failed BOOLEAN, confirmed_at TEXT)');
        $this->table('erpnext_sites')->insert(['id' => $site, 'tenant_id' => 1, 'origin' => $origin, 'company' => 'Sandbox', 'state' => 'active']);
        $config = app(ErpNextConfiguration::class);
        $config->save($this->actor, $this->tenant, $config->connection($this->tenant));
        Http::fake([$origin.'/*' => $this->handleRemote(...)]);
    }

    private function handleRemote(Request $request)
    {
        $parts = explode('/', trim(parse_url($request->url(), PHP_URL_PATH), '/'));
        if ($parts === ['api', 'method', 'clubunio_accounting.expense_attachments.attach']) {
            $this->assertSame('POST', $request->method());
            $this->assertTrue($request->hasHeader('Authorization', 'token fixture-key:fixture-secret'));
            $data = array_column($request->data(), 'contents', 'name');
            $digest = hash('sha256', $data['receipt']);
            $this->assertSame($digest, $data['digest']);
            $this->assertSame('Purchase Invoice-1', $data['document']);
            $this->assertSame('clubunio:test:1:expense:1', $data['reference']);
            $this->assertTrue($request->hasFile('receipt', $data['receipt']));
            $this->assertStringNotContainsString('clubunio/storage/', $request->body());
            $this->receipts[$digest] ??= $data['receipt'];
            if ($this->loseSecondReceiptResponse && count($this->receipts) === 2) {
                $this->loseSecondReceiptResponse = false;

                return Http::response([], 504);
            }

            return Http::response(['message' => ['document' => $data['document'], 'reference' => $data['reference'], 'sha256' => $digest, 'private' => true]]);
        }
        if ($parts === ['api', 'method', 'clubunio_accounting.finance.expense_action']) {
            $this->assertSame('POST', $request->method());
            $data = $request->data();
            $document = &$this->remote['Purchase Invoice'][$data['document']];
            $this->assertSame($document['company'], $data['company']);
            $this->assertSame($document['custom_clubunio_reference'], $data['reference']);
            $this->assertSame(2023, $data['total_cents']);
            $this->assertSame('Reimbursements', $data['expense_account']);
            $this->assertSame($this->remote['Supplier']['Supplier-1']['custom_clubunio_reference'], $data['supplier_reference']);
            $document['docstatus'] = $data['operation'] === 'issue' ? 1 : 2;
            $document['outstanding_amount'] = $document['docstatus'] === 1 ? '20.23' : '0.00';
            if ($this->dropIssueResponse) {
                $this->dropIssueResponse = false;

                return Http::response([], 504);
            }

            return Http::response(['message' => ['document' => $document['name'], 'reference' => $data['reference'], 'docstatus' => $document['docstatus']]]);
        }
        if ($parts === ['api', 'method', 'clubunio_accounting.expense_credit.credit_expense']) {
            $data = $request->data();
            $document = &$this->remote['Purchase Invoice'][$data['document']];
            $this->assertSame('POST', $request->method());
            $this->assertTrue($request->hasHeader('Authorization', 'token fixture-key:fixture-secret'));
            $this->assertSame('clubunio:test:1:expense-credit:1', $data['credit_reference']);
            $this->assertSame($document['company'], $data['company']);
            $this->assertSame($document['custom_clubunio_reference'], $data['reference']);
            $this->assertSame('clubunio:test:1:supplier:1', $data['supplier_reference']);
            $this->assertSame('Reimbursements', $data['expense_account']);
            $this->assertSame(2023, $data['total_cents']);
            $document['outstanding_amount'] = '0.00';
            $document['status'] = 'Debit Note Issued';
            $note = $this->remote['Purchase Invoice']['Debit-Note-1'] ??= [
                'name' => 'Debit-Note-1', 'custom_clubunio_reference' => $data['credit_reference'], 'bill_no' => $data['credit_reference'],
                'company' => $data['company'], 'supplier' => $document['supplier'], 'currency' => 'CHF',
                'return_against' => $document['name'], 'credit_to' => $document['credit_to'], 'is_return' => 1,
                'posting_date' => $data['posting_date'], 'docstatus' => 1, 'grand_total' => -20.23,
                'total_taxes_and_charges' => '0.00', 'outstanding_amount' => '0.00',
            ];
            $this->assertSame($note['posting_date'], $data['posting_date']);
            if ($this->dropCreditResponse) {
                $this->dropCreditResponse = false;

                return Http::response([], 504);
            }

            return Http::response(['message' => ['document' => $note['name'], 'reference' => $data['credit_reference'],
                'original_document' => $document['name'], 'docstatus' => 1, 'total_cents' => 2023, 'outstanding_cents' => 0]]);
        }
        $type = rawurldecode($parts[2]);
        $this->assertContains($type, ['Supplier', 'Purchase Invoice']);
        if (isset($parts[3])) {
            return Http::response(['data' => $this->remote[$type][rawurldecode($parts[3])]]);
        }
        if ($request->method() === 'GET') {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $reference = json_decode($query['filters'], true)[0][2];
            $matching = array_filter($this->remote[$type] ?? [], fn ($row) => $row['custom_clubunio_reference'] === $reference);

            return Http::response(['data' => array_values($matching)]);
        }
        $this->assertSame('POST', $request->method());
        $data = $request->data();
        $this->assertStringNotContainsString('private-receipt', $request->body());
        $this->assertStringNotContainsString('private@example.test', $request->body());
        $name = $type.'-1';
        if ($type === 'Purchase Invoice') {
            $this->assertSame(0, $data['docstatus']);
            $this->assertSame(0, $data['is_paid']);
            $this->assertSame(0, $data['update_stock']);
            $this->assertSame('CHF', $data['currency']);
            $this->assertSame('Supplier-1', $data['supplier']);
            $this->assertSame(['10.12', '10.11'], array_column($data['items'], 'rate'));
            $this->assertSame([], $data['taxes']);
            $data['grand_total'] = 20.23;
            $data['credit_to'] = 'Payables';
        }
        $this->remote[$type][$name] = $data + ['name' => $name];
        if ($type === 'Purchase Invoice' && $this->dropResponse) {
            $this->dropResponse = false;

            return Http::response([], 504);
        }

        return Http::response(['data' => $this->remote[$type][$name]], 201);
    }

    private function table(string $table)
    {
        return DB::connection('clubunio')->table('clubora.'.$table);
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
