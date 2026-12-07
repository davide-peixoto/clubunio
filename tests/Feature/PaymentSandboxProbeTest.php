<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Integrations\Payments\PaymentEventInbox;
use App\ClubUnio\Integrations\Payments\Sandbox\SandboxPaymentEventEnvelope;
use App\ClubUnio\Integrations\Payments\Sandbox\SandboxPaymentReconciler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PaymentSandboxProbeTest extends TestCase
{
    private array $scope = ['tenant_id' => 19490, 'connection_id' => 2, 'mode' => 'sandbox'];
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-payment-sandbox.enabled' => true, 'clubunio-payment-sandbox.deployment' => 'dev', 'app.url' => 'https://dev.clubunio.ch', 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY,name TEXT,slug TEXT);CREATE TABLE clubora.accounts(id INTEGER PRIMARY KEY,active BOOLEAN,api_only BOOLEAN);CREATE TABLE clubora.platform_admins(account_id INTEGER PRIMARY KEY,active BOOLEAN);CREATE TABLE clubora.invoices(id INTEGER PRIMARY KEY);CREATE TABLE clubora.integration_connections(id INTEGER PRIMARY KEY,tenant_id INTEGER,provider TEXT,mode TEXT,status TEXT,credentials TEXT,settings TEXT);CREATE TABLE clubora.integration_payment_attempts(id INTEGER PRIMARY KEY);INSERT INTO clubora.tenants VALUES(19490,'FC Horizon – DEMO','fc-horizon-demo');INSERT INTO clubora.accounts VALUES(24114,1,0),(24115,1,0);INSERT INTO clubora.platform_admins VALUES(24114,1);INSERT INTO clubora.integration_connections(id,tenant_id,provider,mode,status) VALUES(2,19490,'stripe','sandbox','ready');");
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
        (require database_path('clubunio/2026_12_07_030000_sandbox_checkouts.php'))->up();
    }
    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    private function input(): array
    {
        return ['tenant_id' => 19490, 'actor_id' => 24114, 'provider' => 'stripe', 'case' => 'success', 'request_id' => '11111111-1111-4111-8111-111111111111'];
    }

    private function configure(): void
    {
        require_once base_path('tools/payment-sandbox-fixture.php');
        $connection = IntegrationConnection::findOrFail(2);
        $connection->credentials = ['api_key' => 'sk_test_fixture123456', 'account_id' => 'acct_fixture123'];
        DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 2)->update(['credentials' => $connection->getAttributes()['credentials']]);
        app(PaymentIdentityStore::class)->bindAccount($this->scope, 'acct_fixture123');
    }

    public function test_probe_is_idempotent_without_customer_invoice_and_http_runs_without_locks(): void
    {
        $this->configure();
        Http::fake(function ($request) {
            $this->assertSame(0, DB::connection('clubunio')->transactionLevel());
            if (str_ends_with($request->url(), '/account')) return Http::response(['id' => 'acct_fixture123']);
            if (str_ends_with($request->url(), '/balance')) return Http::response(['livemode' => false]);
            $this->assertSame(1000, $request['line_items'][0]['price_data']['unit_amount']);
            return Http::response(['id' => 'cs_test_fixture123', 'object' => 'checkout.session', 'livemode' => false,
                'client_reference_id' => $request['client_reference_id'], 'amount_total' => 1000, 'currency' => 'chf', 'payment_status' => 'unpaid', 'status' => 'open', 'payment_intent' => null, 'url' => 'https://checkout.stripe.com/c/pay/cs_test_fixture123']);
        });
        $one = \ClubUnioPaymentSandboxFixture::create($this->input());
        $two = \ClubUnioPaymentSandboxFixture::create(array_replace($this->input(), ['request_id' => '22222222-2222-4222-8222-222222222222']));
        $this->assertSame($one['attempt_id'], $two['attempt_id']);
        $this->assertSame('pending', $one['status']);
        $this->assertNotNull($one['checkout_url']);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.invoices')->count());
        $this->assertNull(DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->value('invoice_id'));
        Http::assertSentCount(3);
    }

    public function test_probe_rejects_other_tenant_or_nonplatform_actor_before_any_provider_call(): void
    {
        $this->configure();
        foreach ([['tenant_id' => 10], ['actor_id' => 24115], ['case' => 'unknown']] as $change) {
            try { \ClubUnioPaymentSandboxFixture::create(array_replace($this->input(), $change)); $this->fail('Probe boundary bypassed'); }
            catch (\LogicException|\Symfony\Component\HttpKernel\Exception\HttpException) { $this->assertTrue(true); }
        }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->count());
        Http::assertNothingSent();
    }

    public function test_demo_slug_is_required_even_for_the_pinned_tenant_id_and_name(): void
    {
        $this->configure();
        DB::connection('clubunio')->table('clubora.tenants')->update(['slug' => 'another-club']);
        try { \ClubUnioPaymentSandboxFixture::create($this->input()); $this->fail('Synthetic tenant slug bypassed'); }
        catch (\LogicException $error) { $this->assertSame('sandbox_probe_tenant_mismatch', $error->getMessage()); }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->count());
        Http::assertNothingSent();
    }

    public function test_timeout_is_durable_review_and_second_call_cannot_repeat_post(): void
    {
        $this->configure(); $posts = 0;
        Http::fake(function ($request) use (&$posts) {
            if (str_ends_with($request->url(), '/account')) return Http::response(['id' => 'acct_fixture123']);
            if (str_ends_with($request->url(), '/balance')) return Http::response(['livemode' => false]);
            $posts++;
            throw new \Illuminate\Http\Client\ConnectionException('simulated timeout');
        });
        $one = \ClubUnioPaymentSandboxFixture::create($this->input());
        $two = \ClubUnioPaymentSandboxFixture::create($this->input());
        $this->assertSame('review', $one['status']);
        $this->assertSame('review', $two['status']);
        $this->assertSame(1, $posts);
        $this->assertNull(DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('external_checkout_id'));
    }
}
