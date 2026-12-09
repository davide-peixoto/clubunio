<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\InvoicePaymentService;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Integrations\Payments\RoutedPaymentAttempts;
use App\ClubUnio\Models\BexioBalance;
use App\ClubUnio\Models\Invoice;
use App\ClubUnio\Services\InvoiceTaxService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class SandboxCheckoutFlowTest extends TestCase
{
    private int $totalCents = 12345;
    private function invoice(string $code = 'O'): Invoice
    {
        $invoice = new Invoice;
        $statusId = $code === '16' ? 2 : 1;
        DB::connection('clubunio')->table('clubora.invoices')->where('id', 7)->update(['status_id' => $statusId]);
        $invoice->forceFill(['id' => 7, 'tenant_id' => 10, 'active' => true, 'revision' => 2, 'status_id' => $statusId,
            'invoice_category_id' => 1, 'workflow_status_id' => null, 'bexio_invoice_id' => null, 'member_id' => null, 'season_id' => null]);
        $status = new class extends Model {};
        $status->forceFill(['tenant_id' => 10, 'code' => $code]);
        $invoice->setRelation('status', $status)->setRelation('bexioBalance', null)->setRelation('workflowStatus', null);

        return $invoice;
    }

    private function connection(): IntegrationConnection
    {
        $row = new IntegrationConnection;
        $row->forceFill(['id' => 3, 'tenant_id' => 10, 'provider' => 'stripe', 'mode' => 'simulation', 'status' => 'ready', 'revision' => 1, 'updated_by' => 1]);

        return $row;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-payment-sandbox.enabled' => true, 'app.url' => 'https://dev.clubunio.ch', 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner');
INSERT INTO clubora.tenants VALUES(10,'One');
INSERT INTO clubora.platform_admins VALUES(1,1);
CREATE TABLE clubora.invoice_categories(id integer PRIMARY KEY,tenant_id integer,active boolean,code text);
INSERT INTO clubora.invoice_categories VALUES(1,10,1,'other');
CREATE TABLE clubora.invoice_statuses(id integer PRIMARY KEY,tenant_id integer,code text);
INSERT INTO clubora.invoice_statuses VALUES(1,10,'O'),(2,10,'16');
CREATE TABLE clubora.invoices(id integer PRIMARY KEY,tenant_id integer,active boolean,revision integer,status_id integer,invoice_category_id integer,workflow_status_id integer,bexio_invoice_id integer,member_id integer,season_id integer);
INSERT INTO clubora.invoices VALUES(7,10,1,2,1,1,NULL,NULL,NULL,NULL);
CREATE TABLE clubora.invoice_lines(id integer PRIMARY KEY,tenant_id integer,invoice_id integer,active boolean,contribution boolean);
INSERT INTO clubora.invoice_lines VALUES(1,10,7,1,0);
CREATE TABLE clubora.bexio_balances(id integer PRIMARY KEY,tenant_id integer,object_id integer,object_type text,remote_id text,remaining_cents integer,total_cents integer,observed_at text);
SQL);
        foreach (['2026_12_06_010000_integration_platform.php', '2026_12_06_010010_integration_payment_attempts.php',
            '2026_12_07_010000_payment_event_foundation.php', '2026_12_07_030000_sandbox_checkouts.php', '2026_12_07_020000_payment_routing.php', '2026_12_07_020010_payment_attempt_routes.php'] as $migration) {
            (require database_path('clubunio/'.$migration))->up();
        }
        $this->mock(InvoiceTaxService::class)->shouldReceive('summary')->andReturnUsing(fn () => ['total_cents' => $this->totalCents]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function enableGeneral(int $connectionId = 3): void
    {
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->insert([
            'tenant_id' => 10, 'mode' => 'simulation', 'purpose' => 'general_invoice', 'online_mode' => 'enabled',
            'connection_id' => $connectionId, 'capabilities' => '["payment.checkout.create"]', 'revision' => 1, 'updated_by' => 1,
        ]);
    }

    private function sandbox(): void
    {
        $connection = $this->connection();
        $connection->mode = 'sandbox';
        $connection->credentials = ['api_key' => 'sk_test_fixture123456', 'account_id' => 'acct_fixture123', 'webhook_secret' => 'whsec_fixture'];
        DB::connection('clubunio')->table('clubora.integration_connections')->insert($connection->getAttributes());
        app(\App\ClubUnio\Integrations\Payments\PaymentIdentityStore::class)->bindAccount(['tenant_id' => 10, 'connection_id' => 3, 'mode' => 'sandbox'], 'acct_fixture123');
        $this->enableGeneral();
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->update(['mode' => 'sandbox']);
    }

    private function provider(?callable $duringCreate = null): void
    {
        Http::fake(function ($request) use ($duringCreate) {
            $this->assertSame(0, DB::connection('clubunio')->transactionLevel());
            if (str_ends_with($request->url(), '/account')) return Http::response(['id' => 'acct_fixture123']);
            if (str_ends_with($request->url(), '/balance')) return Http::response(['livemode' => false]);
            if ($duringCreate) $duringCreate($request);
            return Http::response(['id' => 'cs_test_fixture123', 'object' => 'checkout.session', 'livemode' => false,
                'client_reference_id' => $request['client_reference_id'], 'amount_total' => 12345, 'currency' => 'chf', 'payment_status' => 'unpaid', 'status' => 'open', 'payment_intent' => null, 'url' => 'https://checkout.stripe.com/c/pay/cs_test_fixture123']);
        });
    }

    public function test_double_tap_and_reentrant_request_create_one_provider_checkout(): void
    {
        $this->sandbox();
        $service = app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class);
        $nested = null;
        $this->provider(function () use ($service, &$nested) { $nested = $service->create($this->invoice(), '22222222-2222-4222-8222-222222222222'); });
        $one = $service->create($this->invoice(), '11111111-1111-4111-8111-111111111111');
        $two = $service->create($this->invoice(), '33333333-3333-4333-8333-333333333333');
        $this->assertSame($one['attempt_id'], $two['attempt_id']);
        $this->assertSame($one['attempt_id'], $nested['attempt_id']);
        $this->assertNull($nested['checkout_url']);
        $this->assertSame('pending', $one['status']);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->count());
        Http::assertSentCount(3);
    }

    public function test_uncertain_create_is_reviewed_and_not_retried(): void
    {
        $this->sandbox();
        $calls = 0;
        $this->provider(function () use (&$calls) { $calls++; throw new \Illuminate\Http\Client\ConnectionException('simulated timeout'); });
        $service = app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class);
        $one = $service->create($this->invoice(), '11111111-1111-4111-8111-111111111111');
        $two = $service->create($this->invoice(), '22222222-2222-4222-8222-222222222222');
        $this->assertSame('review', $one['status']);
        $this->assertSame($one['attempt_id'], $two['attempt_id']);
        $this->assertSame(1, $calls);
    }

    public function test_policy_change_during_http_prevents_binding_old_provider_result(): void
    {
        $this->sandbox();
        $this->provider(fn () => DB::connection('clubunio')->table('clubora.integration_payment_policies')->update(['revision' => 2]));
        $result = app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class)->create($this->invoice(), '11111111-1111-4111-8111-111111111111');
        $this->assertSame('review', $result['status']);
        $this->assertNull(DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('external_checkout_id'));
        $this->assertNull($result['checkout_url']);
    }

    public function test_gate_off_during_http_fences_success_and_error_recovery(): void
    {
        $this->sandbox();
        $this->provider(fn () => config(['clubunio-payment-sandbox.enabled' => false]));
        app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class)->create($this->invoice(), '11111111-1111-4111-8111-111111111111');
        $this->assertSame('creating', DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->value('state'));
        $this->assertNull(DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('external_checkout_id'));
    }

    public static function changedBindings(): array { return [['invoice_revision'], ['amount'], ['connection_revision'], ['invoice_status']]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('changedBindings')]
    public function test_fresh_invoice_and_connection_changes_reject_create_result(string $change): void
    {
        $this->sandbox();
        $this->provider(function () use ($change) {
            match ($change) {
                'invoice_revision' => DB::connection('clubunio')->table('clubora.invoices')->update(['revision' => 3]),
                'amount' => $this->totalCents = 12000,
                'connection_revision' => DB::connection('clubunio')->table('clubora.integration_connections')->update(['revision' => 2]),
                'invoice_status' => DB::connection('clubunio')->table('clubora.invoices')->update(['status_id' => 2]),
            };
        });
        $result = app(\App\ClubUnio\Integrations\Payments\Sandbox\SandboxCheckoutService::class)->create($this->invoice(), '11111111-1111-4111-8111-111111111111');
        $this->assertSame('review', $result['status']);
        $this->assertNull($result['checkout_url']);
        $this->assertNull(DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('external_checkout_id'));
    }
}
