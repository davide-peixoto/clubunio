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

final class SandboxPublicEndpointTest extends TestCase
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

    private function publicFixture(): string
    {
        $this->fixture();
        $nonce = str_repeat('d', 64);
        DB::connection('clubunio')->table('clubora.invoices')->insert(['id' => 7]);
        DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->update(['invoice_id' => 7,
            'callback_token_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($nonce), 'callback_token_hash' => hash('sha256', $nonce)]);
        return '/payments/sandbox/attempts/1/'.$nonce;
    }

    public function test_return_is_localized_public_hint_with_app_link_and_never_status_proof(): void
    {
        $base = $this->publicFixture();
        foreach (['de', 'en'] as $locale) {
            $response = $this->get($base.'/return?lang='.$locale.'&status=paid')->assertOk()
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Frame-Options', 'DENY');
            $response->assertSee('lang="'.$locale.'"', false)->assertSee('clubunio-payments://return?', false)
                ->assertSee(trans('payment_sandbox.return_message', [], $locale));
        }
        $this->assertSame('pending', DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->value('state'));
        $this->assertSame('pending', DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('state'));
        Http::assertNothingSent();
    }

    public function test_public_notify_requires_nonce_and_expiry_but_no_session_or_csrf(): void
    {
        $base = $this->publicFixture();
        $this->postJson($base.'/notify', ['status' => 'paid'])->assertStatus(202)->assertHeaderMissing('Set-Cookie');
        $this->postJson(str_replace(str_repeat('d', 64), str_repeat('e', 64), $base).'/notify')->assertNotFound();
        DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->update(['callback_expires_at' => now()->subSecond()]);
        config(['app.debug' => true]);
        $this->get($base.'/return')->assertNotFound()->assertExactJson(['error' => 'invalid_callback'])->assertDontSee(str_repeat('d', 64));
        $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($base.'/notify', 'POST'));
        // Filament's global mailbox only runs when a session already exists.
        $this->assertSame([
            'throttle:60,1',
            \Filament\Notifications\Http\Middleware\InitializeNotificationMailbox::class,
        ], $route->gatherMiddleware());
        $this->assertFalse(request()->hasSession());
        $this->assertSame('pending', DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('state'));
    }

    public function test_public_stripe_signature_is_checked_for_original_and_duplicate_delivery(): void
    {
        $this->publicFixture();
        $connection = IntegrationConnection::findOrFail(2);
        $credentials = $connection->credentials;
        $credentials['webhook_secret'] = 'whsec_public_fixture';
        $connection->credentials = $credentials;
        DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 2)->update(['credentials' => $connection->getAttributes()['credentials']]);
        $body = json_encode(['id' => 'evt_public', 'object' => 'event', 'livemode' => false, 'type' => 'checkout.session.completed', 'data' => ['object' => ['object' => 'checkout.session', 'id' => 'cs_test_fixture123', 'livemode' => false]]]);
        $signature = 't='.time().',v1='.hash_hmac('sha256', time().'.'.$body, 'whsec_public_fixture');
        $send = fn ($sig) => $this->call('POST', '/payments/sandbox/stripe/2', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $sig], $body);
        $send($signature)->assertStatus(202);
        $send($signature)->assertStatus(202);
        $send('invalid')->assertStatus(400);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_events')->where('event_key', 'evt_public')->count());
        Http::assertNothingSent();
    }
}
