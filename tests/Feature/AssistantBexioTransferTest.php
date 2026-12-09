<?php

namespace Tests\Feature;

use App\ClubUnio\Assistant\AssistantBexioEnvironment;
use App\ClubUnio\Assistant\AssistantBexioTransfer;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\AdmissionContributionService;
use App\ClubUnio\Services\BexioBillingRecipientService;
use App\ClubUnio\Services\BexioCatalogService;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioDispatchTrialService;
use App\ClubUnio\Services\BexioSandboxClient;
use App\ClubUnio\Services\InvoiceTaxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use Tests\Unit\BexioInvoiceVerificationTest;

class AssistantBexioTransferTest extends TestCase
{
    private string $file;

    private array $expected;

    private array $remote;

    private array $contact;

    private AssistantBexioTransfer $service;

    private Account $actor;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->file = tempnam(sys_get_temp_dir(), 'bexio-ledger-');
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement('ATTACH DATABASE ? AS clubora', [$this->file]);
        foreach ([
            'tenants' => 'id INTEGER PRIMARY KEY',
            'invoices' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, member_id INTEGER, active BOOLEAN, legacy_id INTEGER, revision INTEGER, bexio_invoice_id TEXT, updated_at TEXT',
            'invoice_lines' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, invoice_id INTEGER, active BOOLEAN',
            'members' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER',
            'object_changes' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, actor_id INTEGER, object_type TEXT, object_id INTEGER, after_value TEXT',
            'assistant_bexio_transfers' => 'id INTEGER PRIMARY KEY AUTOINCREMENT, tenant_id INTEGER, invoice_id INTEGER, actor_id INTEGER, fingerprint TEXT, connection_hash TEXT, expected_encrypted TEXT, state TEXT, remote_id TEXT, linked_fingerprint TEXT, mismatch_codes TEXT, checked_at TEXT, UNIQUE(tenant_id,invoice_id)',
            'bexio_sandbox_dispatches' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, kind TEXT, invoice_id INTEGER',
            'erpnext_invoice_transfers' => 'id INTEGER PRIMARY KEY, tenant_id INTEGER, invoice_id INTEGER',
        ] as $table => $columns) {
            $db->statement('CREATE TABLE clubora.'.$table.' ('.$columns.')');
        }
        $db->table('clubora.invoices')->insert(['id' => 1, 'tenant_id' => 1, 'member_id' => 1, 'active' => true, 'revision' => 1]);
        $db->table('clubora.members')->insert(['id' => 1, 'tenant_id' => 1]);
        $db->table('clubora.tenants')->insert(['id' => 1]);
        $this->actor = (new Account)->forceFill(['id' => 1]);
        $this->tenant = (new Tenant)->forceFill(['id' => 1]);
        [$this->expected, $this->remote, $this->contact] = BexioInvoiceVerificationTest::fixture();
        $this->mock(BexioBillingRecipientService::class)->shouldReceive('version')->andReturn('fixed-recipient');
        $this->mock(BexioConnectionService::class)->shouldReceive('connection')->andReturn(['fingerprint' => 'fixture', 'connected_at' => 'fixture'])->getMock()
            ->shouldReceive('accessToken')->andReturn('synthetic-token');
        $this->mock(AdmissionContributionService::class)->shouldReceive('assertInvoice')->andReturnNull();
        $this->mock(BexioCatalogService::class)->shouldReceive('verifyRemoteArticles')->andReturnNull();
        $this->mock(InvoiceTaxService::class)->shouldReceive('verifyProvider')->andReturnNull();
        $this->mock(BexioDispatchTrialService::class)->shouldReceive('invoiceSnapshot')->andReturn(['fingerprint' => 'domain']);
        $this->service = $this->partialMock(AssistantBexioTransfer::class);
        $this->service->shouldReceive('authorize')->andReturnNull();
        $local = (new \ReflectionMethod(AssistantBexioTransfer::class, 'local'))->invoke($this->service, Invoice::find(1));
        $this->expected += ['local_fingerprint' => $local, 'domain_fingerprint' => 'domain', 'connection_hash' => hash('sha256', "fixture\0fixture")];
        $this->service->shouldReceive('prepare')->andReturnUsing(function () {
            abort_if(DB::connection('clubunio')->table('clubora.assistant_bexio_transfers')->exists(), 409);

            return ['fingerprint' => str_repeat('a', 64), 'expected' => $this->expected];
        });
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        DB::disconnect('clubunio');
        if (is_file($this->file)) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    private function provider(string $outcome): void
    {
        $client = $this->mock(BexioSandboxClient::class);
        $client->shouldReceive('verify')->andReturnNull();
        $client->shouldReceive('get')->andReturnUsing(function ($token, $path) {
            if ($path === '/2.0/contact/40') {
                return $this->contact;
            }
            if ($path === '/2.0/kb_invoice/123') {
                return $this->remote;
            }
            if ($path === '/2.0/kb_invoice') {
                return [['id' => 123, 'api_reference' => $this->expected['payload']['api_reference']]];
            }
            throw new \LogicException('Unexpected read');
        });
        $client->shouldReceive('send')->once()->andReturnUsing(function () use ($outcome) {
            // A separate connection sees the claim even while the sender holds its later transaction.
            $observer = new \PDO('sqlite:'.$this->file);
            self::assertSame('running', $observer->query('SELECT state FROM assistant_bexio_transfers')->fetchColumn());

            return ['state' => $outcome, 'id' => $outcome === 'accepted' ? '123' : null];
        });
    }

    public function test_durable_claim_precedes_post_and_full_readback_links_exact_invoice(): void
    {
        $this->provider('accepted');
        $result = $this->service->transfer($this->actor, $this->tenant, 1, str_repeat('a', 64));
        self::assertTrue($result['full_transfer_verified']);
        self::assertSame('123', (string) Invoice::find(1)->bexio_invoice_id);
        self::assertSame('verified', DB::connection('clubunio')->table('clubora.assistant_bexio_transfers')->value('state'));
        $this->expectException(HttpException::class);
        $this->service->transfer($this->actor, $this->tenant, 1, str_repeat('a', 64));
    }

    public function test_uncertain_creation_is_recovered_by_reading_without_another_post(): void
    {
        $this->provider('uncertain');
        self::assertFalse($this->service->transfer($this->actor, $this->tenant, 1, str_repeat('a', 64))['full_transfer_verified']);
        self::assertTrue($this->service->check($this->actor, $this->tenant, 1)['full_transfer_verified']);
        self::assertSame('123', (string) Invoice::find(1)->bexio_invoice_id);
    }

    public function test_mismatch_does_not_link_and_remote_identity_is_retained(): void
    {
        $this->provider('accepted');
        $this->remote['positions'][0]['text'] = 'Wrong service';
        self::assertFalse($this->service->transfer($this->actor, $this->tenant, 1, str_repeat('a', 64))['full_transfer_verified']);
        self::assertNull(Invoice::find(1)->bexio_invoice_id);
        self::assertSame('123', DB::connection('clubunio')->table('clubora.assistant_bexio_transfers')->value('remote_id'));
    }

    public function test_local_edit_invalidates_previous_full_verification(): void
    {
        $this->provider('accepted');
        self::assertTrue($this->service->transfer($this->actor, $this->tenant, 1, str_repeat('a', 64))['full_transfer_verified']);
        DB::connection('clubunio')->table('clubora.invoices')->where('id', 1)->update(['revision' => 3]);
        $result = $this->service->check($this->actor, $this->tenant, 1);
        self::assertFalse($result['full_transfer_verified']);
        self::assertSame('local_changed', $result['rows'][0]['state']);
    }

    public function test_prod_gate_denies_before_any_connection_or_provider_access(): void
    {
        config(['app.url' => 'https://clubunio.com']);
        self::assertFalse(app(AssistantBexioEnvironment::class)->enabled());
        $this->expectException(HttpException::class);
        app(AssistantBexioEnvironment::class)->authorize();
    }

    public function test_open_transfer_blocks_accounting_provider_switch(): void
    {
        DB::connection('clubunio')->table('clubora.assistant_bexio_transfers')->insert(['tenant_id' => 1, 'invoice_id' => 1, 'state' => 'uncertain']);
        $method = new \ReflectionMethod(\App\ClubUnio\Services\AccountingProvider::class, 'hasOpenTransfers');
        self::assertTrue($method->invoke(app(\App\ClubUnio\Services\AccountingProvider::class), $this->tenant, 'bexio'));
    }
}
