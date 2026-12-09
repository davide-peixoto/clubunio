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

final class SandboxPaymentReconcilerTest extends TestCase
{
    private array $scope = ['tenant_id' => 10, 'connection_id' => 2, 'mode' => 'sandbox'];
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-payment-sandbox.enabled' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY);CREATE TABLE clubora.invoices(id INTEGER PRIMARY KEY);CREATE TABLE clubora.integration_connections(id INTEGER PRIMARY KEY,tenant_id INTEGER,provider TEXT,mode TEXT,status TEXT,credentials TEXT,settings TEXT);CREATE TABLE clubora.integration_payment_attempts(id INTEGER PRIMARY KEY);INSERT INTO clubora.tenants VALUES(10);INSERT INTO clubora.integration_connections(id,tenant_id,provider,mode,status) VALUES(2,10,'stripe','sandbox','ready');");
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
        (require database_path('clubunio/2026_12_07_030000_sandbox_checkouts.php'))->up();
    }
    protected function tearDown(): void { DB::purge('clubunio'); parent::tearDown(); }

    private function fixture(string $provider = 'stripe', ?string $capture = null): array
    {
        $credentials = $provider === 'stripe' ? ['api_key' => 'sk_test_fixture123456', 'account_id' => 'acct_fixture123']
            : ['customer_id' => '123456', 'terminal_id' => '12345678', 'authorization' => 'Basic '.base64_encode('API_123456_123:fixture-password')];
        $connection = IntegrationConnection::findOrFail(2);
        $connection->credentials = $credentials;
        DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 2)->update(['provider' => $provider, 'credentials' => $connection->getAttributes()['credentials']]);
        $store = app(PaymentIdentityStore::class);
        $account = $store->bindAccount($this->scope, $provider === 'stripe' ? 'acct_fixture123' : '123456:12345678');
        $tx = $store->reserveTransaction($this->scope, $account['id'], ['reference' => 'invoice-1', 'amount_minor' => 1250, 'currency' => 'CHF']);
        $tx = $store->bindExternalIds($this->scope, $tx['id'], $provider === 'stripe' ? 'cs_test_fixture123' : 'token-fixture', $capture ? 'transaction-fixture' : null);
        DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->insert(['tenant_id' => 10, 'connection_id' => 2, 'account_id' => $account['id'], 'payment_transaction_id' => $tx['id'], 'purpose' => 'invoice', 'client_request_id' => 'request-1', 'reference' => 'invoice-1', 'amount_minor' => 1250, 'currency' => 'CHF', 'binding_encrypted' => 'fixture', 'callback_token_encrypted' => 'fixture', 'callback_token_hash' => str_repeat('a', 64), 'callback_expires_at' => now()->addHour(), 'creation_request_id' => 'initialize-fixture', 'state' => 'pending', 'capture_state' => $capture, 'capture_request_id' => $capture ? 'capture-durable' : null, 'active_key' => str_repeat('b', 64), 'created_at' => now(), 'updated_at' => now()]);
        $event = app(PaymentEventInbox::class)->enqueue($this->scope, $account['id'], app(SandboxPaymentEventEnvelope::class)->callback($provider, $account['id'], $tx['id'], 'notification'));
        return [$account, $tx, $event];
    }

    private function stripe(bool $paid = true, bool $mismatch = false): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($paid, $mismatch) {
            $this->assertSame(0, DB::connection('clubunio')->transactionLevel(), 'HTTP executed under lock');
            if (str_contains($request->url(), '/account')) return Http::response(['id' => 'acct_fixture123']);
            if (str_contains($request->url(), '/balance')) return Http::response(['livemode' => false]);
            return Http::response(['id' => 'cs_test_fixture123', 'object' => 'checkout.session', 'livemode' => false, 'client_reference_id' => 'invoice-1', 'amount_total' => $mismatch ? 1251 : 1250, 'currency' => 'chf', 'payment_status' => $paid ? 'paid' : 'unpaid', 'status' => $paid ? 'complete' : 'open', 'payment_intent' => $paid ? ['id' => 'pi_fixture', 'livemode' => false, 'status' => 'succeeded', 'amount' => 1250, 'amount_received' => 1250, 'currency' => 'chf', 'metadata' => ['reference' => 'invoice-1']] : null]);
        });
    }

    public function test_paid_is_projected_from_fresh_read_and_active_checkout_is_retained(): void
    {
        [$account, $tx] = $this->fixture(); $this->stripe();
        $result = app(SandboxPaymentReconciler::class)->processOne($this->scope, $account['id']);
        $this->assertSame('processed', $result['status']);
        $this->assertSame('paid', app(PaymentIdentityStore::class)->transaction($this->scope, $tx['id'])['state']);
        $this->assertSame(str_repeat('b', 64), DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->value('active_key'));
    }

    public function test_pending_read_without_payment_id_is_valid_and_mismatch_never_marks_paid(): void
    {
        [$account, $tx, $event] = $this->fixture(); $this->stripe(false);
        $worker = app(SandboxPaymentReconciler::class);
        $this->assertSame('retry', $worker->processOne($this->scope, $account['id'])['status']);
        app(PaymentEventInbox::class)->replay($this->scope, $event['id']); $this->stripe(true, true);
        $this->assertSame('review', $worker->processOne($this->scope, $account['id'])['status']);
        $this->assertSame('pending', app(PaymentIdentityStore::class)->transaction($this->scope, $tx['id'])['state']);
    }

    public function test_saferpay_uncertain_capture_recovers_via_inquire_without_second_capture(): void
    {
        [$account, $tx] = $this->fixture('saferpay', 'uncertain');
        Http::fake(function ($request) {
            $this->assertSame(0, DB::connection('clubunio')->transactionLevel());
            if ($request->method() === 'GET') return Http::response(['TerminalId' => '12345678', 'Type' => 'ECOM', 'PaymentMethods' => [['Currencies' => ['CHF']]]]);
            $this->assertStringEndsWith('/Inquire', $request->url());
            return Http::response(['ResponseHeader' => ['RequestId' => $request['RequestHeader']['RequestId'], 'SpecVersion' => '1.55'], 'Transaction' => ['Id' => 'transaction-fixture', 'Type' => 'PAYMENT', 'OrderId' => 'invoice-1', 'Amount' => ['Value' => '1250', 'CurrencyCode' => 'CHF'], 'Status' => 'CAPTURED']]);
        });
        $this->assertSame('processed', app(SandboxPaymentReconciler::class)->processOne($this->scope, $account['id'])['status']);
        $this->assertSame('paid', app(PaymentIdentityStore::class)->transaction($this->scope, $tx['id'])['state']);
        $this->assertSame('completed', DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->value('capture_state'));
        Http::assertSentCount(2);
    }

    public function test_saferpay_capture_intent_survives_timeout_and_is_never_resent(): void
    {
        [$account, $tx, $event] = $this->fixture('saferpay');
        $captureCalls = 0;
        Http::fake(function ($request) use (&$captureCalls) {
            $this->assertSame(0, DB::connection('clubunio')->transactionLevel());
            if ($request->method() === 'GET') return Http::response(['TerminalId' => '12345678', 'Type' => 'ECOM', 'PaymentMethods' => [['Currencies' => ['CHF']]]]);
            if (str_ends_with($request->url(), '/Capture')) {
                $captureCalls++;
                $ledger = DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->first();
                $this->assertSame('requested', $ledger->capture_state);
                $this->assertSame($ledger->capture_request_id, $request['RequestHeader']['RequestId']);
                throw new \Illuminate\Http\Client\ConnectionException('simulated timeout');
            }
            return Http::response(['ResponseHeader' => ['RequestId' => $request['RequestHeader']['RequestId'], 'SpecVersion' => '1.55'], 'Transaction' => ['Id' => 'transaction-fixture', 'Type' => 'PAYMENT', 'OrderId' => 'invoice-1', 'Amount' => ['Value' => '1250', 'CurrencyCode' => 'CHF'], 'Status' => 'AUTHORIZED']]);
        });
        $worker = app(SandboxPaymentReconciler::class);
        $this->assertSame('review', $worker->processOne($this->scope, $account['id'])['status']);
        $this->assertSame('uncertain', DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->value('capture_state'));
        app(PaymentEventInbox::class)->enqueue($this->scope, $account['id'], app(SandboxPaymentEventEnvelope::class)->callback('saferpay', $account['id'], $tx['id'], 'notification'));
        $this->assertSame('review', $worker->processOne($this->scope, $account['id'])['status']);
        $this->assertSame(1, $captureCalls);
        $this->assertSame('pending', app(PaymentIdentityStore::class)->transaction($this->scope, $tx['id'])['state']);
    }

    public function test_pending_provider_read_is_retried_after_delay_without_new_callback(): void
    {
        [$account, $tx] = $this->fixture();
        $this->stripe(false);
        $worker = app(SandboxPaymentReconciler::class);
        $this->assertSame('retry', $worker->processOne($this->scope, $account['id'])['status']);
        $this->assertSame('idle', $worker->processOne($this->scope, $account['id'])['status']);
        $this->travel(61)->seconds();
        $this->stripe(true);
        $this->assertSame('processed', $worker->processOne($this->scope, $account['id'])['status']);
        $this->assertSame('paid', app(PaymentIdentityStore::class)->transaction($this->scope, $tx['id'])['state']);
        $this->travelBack();
    }

    public function test_saferpay_pending_without_transaction_id_waits_for_new_signal_instead_of_polling_assert(): void
    {
        [$account] = $this->fixture('saferpay');
        Http::fake(function ($request) {
            if ($request->method() === 'GET') return Http::response(['TerminalId' => '12345678', 'Type' => 'ECOM', 'PaymentMethods' => [['Currencies' => ['CHF']]]]);
            $this->assertStringEndsWith('/Assert', $request->url());
            return Http::response(['Behavior' => 'DO_NOT_RETRY', 'ErrorName' => 'TRANSACTION_NOT_STARTED'], 402);
        });
        $worker = app(SandboxPaymentReconciler::class);
        $this->assertSame('processed', $worker->processOne($this->scope, $account['id'])['status']);
        $this->travel(61)->seconds();
        $this->assertSame('idle', $worker->processOne($this->scope, $account['id'])['status']);
        Http::assertSentCount(2);
        $this->travelBack();
    }
}
