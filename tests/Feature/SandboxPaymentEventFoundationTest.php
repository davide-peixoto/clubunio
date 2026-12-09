<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Integrations\Payments\PaymentEventInbox;
use App\ClubUnio\Integrations\Payments\Sandbox\SandboxPaymentEventIngress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SandboxPaymentEventFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'clubunio-payment-sandbox.enabled' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora;CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY);CREATE TABLE clubora.integration_connections(id INTEGER PRIMARY KEY,tenant_id INTEGER,provider TEXT,mode TEXT,status TEXT,credentials TEXT,settings TEXT);CREATE TABLE clubora.integration_payment_attempts(id INTEGER PRIMARY KEY,tenant_id INTEGER,connection_id INTEGER,invoice_id INTEGER,reference TEXT,amount_minor INTEGER,currency TEXT,provider TEXT);INSERT INTO clubora.tenants VALUES(10);INSERT INTO clubora.integration_connections(id,tenant_id,provider,mode,status) VALUES(2,10,'stripe','sandbox','ready'),(3,10,'sumup','sandbox','ready'),(4,10,'saferpay','sandbox','ready'),(5,10,'stripe','simulation','ready');");
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
        $connection = IntegrationConnection::findOrFail(2);
        $connection->credentials = ['webhook_secret' => 'whsec_fixture'];
        DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 2)->update(['credentials' => $connection->getAttributes()['credentials']]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function scope(int $id = 2): array { return ['tenant_id' => 10, 'connection_id' => $id, 'mode' => 'sandbox']; }
    private function reserve(int $connection = 2, string $reference = 'invoice-1'): array
    {
        $store = app(PaymentIdentityStore::class);
        $account = $store->bindAccount($this->scope($connection), 'merchant-'.$connection);
        return [$account, $store->reserveTransaction($this->scope($connection), $account['id'], ['reference' => $reference, 'amount_minor' => 1250, 'currency' => 'CHF'])];
    }

    public function test_reserved_identity_is_frozen_and_only_provider_snapshot_can_project(): void
    {
        [$account, $tx] = $this->reserve();
        $store = app(PaymentIdentityStore::class);
        $this->assertNull($tx['external_checkout_id']);
        $bound = $store->bindExternalIds($this->scope(), $tx['id'], 'cs_test_fixture');
        $this->assertSame($bound['id'], $this->reserve()[1]['id']);
        foreach ([fn () => $store->bindExternalIds($this->scope(), $tx['id'], 'cs_test_changed'),
            fn () => $store->setFixtureSnapshot($this->scope(), $tx['id'], []),
            fn () => $store->transaction(['tenant_id' => 10, 'connection_id' => 5, 'mode' => 'simulation'], $tx['id'])] as $action) {
            try { $action(); $this->fail('Boundary bypassed'); } catch (\LogicException|\InvalidArgumentException) { $this->assertTrue(true); }
        }
        $snapshot = ['external_id' => 'cs_test_fixture', 'reference' => 'invoice-1', 'amount_minor' => 1250, 'currency' => 'CHF', 'status' => 'paid'];
        $saved = $store->setProviderSnapshot($this->scope(), $tx['id'], $snapshot);
        $this->assertNull($saved['fixture_snapshot']);
        $this->assertSame($snapshot['status'], $saved['provider_snapshot']['status']);
        $this->assertSame('paid', $store->applySnapshot($this->scope(), $tx['id'], $saved['snapshot_revision'])['state']);
        Http::assertNothingSent();
    }

    public function test_unsigned_callback_is_nonce_bound_durable_hint_and_coalesces_with_lease_fencing(): void
    {
        [$account, $tx] = $this->reserve(3);
        $scope = $this->scope(3);
        $ingress = app(SandboxPaymentEventIngress::class);
        $nonce = str_repeat('z', 64);
        $body = json_encode(['event_type' => 'CHECKOUT_STATUS_CHANGED', 'id' => 'checkout-123', 'status' => 'PAID', 'email' => 'private@example.test']);
        try { $ingress->callback($scope, $account['id'], $tx['id'], 'bad', $nonce, $body); $this->fail('Nonce bypassed'); }
        catch (\InvalidArgumentException $e) { $this->assertSame('invalid_sandbox_callback_nonce', $e->getMessage()); }
        $event = $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $inbox = app(PaymentEventInbox::class);
        $claim = $inbox->claim($scope, $account['id']);
        $this->assertSame('transaction', $claim['object_kind']);
        $this->assertStringNotContainsString('private', json_encode($claim));
        $this->assertSame('pending', app(PaymentIdentityStore::class)->transaction($scope, $tx['id'])['state']);
        $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $this->assertSame('pending', $inbox->finish($scope, $event['event_id'], $claim['lease_token'])['status']);
        $old = $inbox->claim($scope, $account['id']);
        $this->travel(61)->seconds();
        $new = $inbox->claim($scope, $account['id']);
        try { $inbox->finish($scope, $event['event_id'], $old['lease_token']); $this->fail('Stale lease accepted'); }
        catch (\LogicException) { $this->assertTrue(true); }
        $this->assertSame('processed', $inbox->finish($scope, $event['event_id'], $new['lease_token'])['status']);
        $this->assertSame('pending', $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body)['status']);
        $this->travelBack();
    }

    public function test_stripe_verifies_every_delivery_and_direct_account_is_endpoint_bound(): void
    {
        [$account] = $this->reserve();
        $ingress = app(SandboxPaymentEventIngress::class);
        $event = ['object' => 'event', 'id' => 'evt_fixture', 'livemode' => false, 'type' => 'checkout.session.completed',
            'data' => ['object' => ['object' => 'checkout.session', 'id' => 'cs_test_fixture', 'livemode' => false]]];
        $body = json_encode($event);
        $time = time();
        $sign = fn ($raw) => 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$raw, 'whsec_fixture');
        $receipt = $ingress->stripe($this->scope(), $account['id'], $body, $sign($body), $time);
        $this->assertFalse($receipt['duplicate']);
        $this->assertTrue($ingress->stripe($this->scope(), $account['id'], $body, $sign($body), $time)['duplicate']);
        try { $ingress->stripe($this->scope(), $account['id'], $body, 'bad', $time); $this->fail('Duplicate signature bypass'); }
        catch (\InvalidArgumentException) { $this->assertTrue(true); }
        $event['account'] = 'foreign-account';
        $body = json_encode($event);
        try { $ingress->stripe($this->scope(), $account['id'], $body, $sign($body), $time); $this->fail('Foreign Connect account accepted'); }
        catch (\InvalidArgumentException) { $this->assertTrue(true); }
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_events')->count());
    }

    public function test_unknown_callbacks_conflicting_receipts_and_disabled_sandbox_fail_closed(): void
    {
        [$account, $tx] = $this->reserve(4);
        $scope = $this->scope(4);
        $nonce = str_repeat('n', 64);
        $ingress = app(SandboxPaymentEventIngress::class);
        try { $ingress->callback($scope, $account['id'], 99999, $nonce, $nonce); $this->fail('Unknown transaction accepted'); }
        catch (\LogicException $e) { $this->assertSame('payment_transaction_unavailable', $e->getMessage()); }
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_events')->count());
        $event = $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce);
        $inbox = app(PaymentEventInbox::class);
        $claimed = $inbox->claim($scope, $account['id']);
        $conflict = $claimed['envelope'];
        $conflict['semantic_hash'] = str_repeat('a', 64);
        try { $inbox->enqueue($scope, $account['id'], $conflict); $this->fail('Conflicting receipt overwritten'); }
        catch (\LogicException $e) { $this->assertSame('payment_event_receipt_conflict', $e->getMessage()); }
        $this->assertSame($event['event_id'], $claimed['id']);
        config(['clubunio-payment-sandbox.enabled' => false]);
        try { app(PaymentIdentityStore::class)->transaction($scope, $tx['id']); $this->fail('Disabled sandbox entered'); }
        catch (\LogicException $e) { $this->assertSame('payment_foundation_unavailable', $e->getMessage()); }
    }

    public function test_verified_callback_during_last_retry_is_preserved_but_does_not_remove_retry_bound(): void
    {
        [$account, $tx] = $this->reserve(3);
        $scope = $this->scope(3);
        $nonce = str_repeat('r', 64);
        $body = json_encode(['event_type' => 'CHECKOUT_STATUS_CHANGED', 'id' => 'checkout-last-retry']);
        $ingress = app(SandboxPaymentEventIngress::class);
        $event = $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $inbox = app(PaymentEventInbox::class);
        for ($attempt = 1; $attempt < PaymentEventInbox::MAX_ATTEMPTS; $attempt++) {
            $claim = $inbox->claim($scope, $account['id']);
            $this->assertSame('retry', $inbox->retry($scope, $event['event_id'], $claim['lease_token'], 'sandbox_provider_pending')['status']);
            $this->travel(61)->seconds();
        }
        $last = $inbox->claim($scope, $account['id']);
        $this->assertSame(PaymentEventInbox::MAX_ATTEMPTS, $last['attempts']);
        $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $again = $inbox->retry($scope, $event['event_id'], $last['lease_token'], 'sandbox_provider_pending');
        $this->assertSame('pending', $again['status']);
        $this->assertSame(0, $again['attempts']);
        $this->assertFalse((bool) $again['recheck_requested']);
        // With no additional callback the new cycle still has its original bound.
        for ($attempt = 1; $attempt <= PaymentEventInbox::MAX_ATTEMPTS; $attempt++) {
            $claim = $inbox->claim($scope, $account['id']);
            $next = $inbox->retry($scope, $event['event_id'], $claim['lease_token'], 'sandbox_provider_pending');
            $this->assertSame($attempt === PaymentEventInbox::MAX_ATTEMPTS ? 'review' : 'retry', $next['status']);
            $this->travel(61)->seconds();
        }
        $this->assertNull($inbox->claim($scope, $account['id']));
        $this->travelBack();
    }

    public function test_last_attempt_crash_preserves_fresh_callback_and_fences_expired_worker(): void
    {
        [$account, $tx] = $this->reserve(3);
        $scope = $this->scope(3);
        $nonce = str_repeat('c', 64);
        $body = json_encode(['event_type' => 'CHECKOUT_STATUS_CHANGED', 'id' => 'checkout-crash']);
        $ingress = app(SandboxPaymentEventIngress::class);
        $event = $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $inbox = app(PaymentEventInbox::class);
        for ($attempt = 1; $attempt < PaymentEventInbox::MAX_ATTEMPTS; $attempt++) {
            $claim = $inbox->claim($scope, $account['id']);
            $inbox->retry($scope, $event['event_id'], $claim['lease_token'], 'sandbox_provider_pending');
            $this->travel(61)->seconds();
        }
        $crashed = $inbox->claim($scope, $account['id']);
        $this->assertSame(PaymentEventInbox::MAX_ATTEMPTS, $crashed['attempts']);
        $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $this->assertNull($inbox->claim($scope, $account['id']), 'Live lease was stolen');
        $this->travel(61)->seconds();
        $recovered = $inbox->claim($scope, $account['id']);
        $this->assertSame(1, $recovered['attempts']);
        $this->assertFalse((bool) $recovered['recheck_requested']);
        $this->assertNotSame($crashed['lease_token'], $recovered['lease_token']);
        try { $inbox->finish($scope, $event['event_id'], $crashed['lease_token']); $this->fail('Expired worker acknowledged fresh hint'); }
        catch (\LogicException) { $this->assertTrue(true); }
        $this->assertSame('processed', $inbox->finish($scope, $event['event_id'], $recovered['lease_token'])['status']);
        $this->travelBack();
    }

    public function test_early_callback_is_consumed_by_scheduled_read_and_cannot_extend_later_retry_budget(): void
    {
        [$account, $tx] = $this->reserve(3);
        $scope = $this->scope(3);
        $nonce = str_repeat('e', 64);
        $body = json_encode(['event_type' => 'CHECKOUT_STATUS_CHANGED', 'id' => 'checkout-early']);
        $ingress = app(SandboxPaymentEventIngress::class);
        $event = $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $inbox = app(PaymentEventInbox::class);
        for ($attempt = 1; $attempt <= PaymentEventInbox::MAX_ATTEMPTS; $attempt++) {
            $claim = $inbox->claim($scope, $account['id']);
            if ($attempt === 1) $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
            $next = $inbox->retry($scope, $event['event_id'], $claim['lease_token'], 'sandbox_provider_pending');
            $this->assertSame($attempt === PaymentEventInbox::MAX_ATTEMPTS ? 'review' : 'retry', $next['status']);
            $this->assertFalse((bool) $next['recheck_requested']);
            $this->travel(61)->seconds();
        }
        $this->assertNull($inbox->claim($scope, $account['id']));
        $this->travelBack();
    }

    public function test_security_mismatch_keeps_explicit_review_despite_concurrent_verified_hint(): void
    {
        [$account, $tx] = $this->reserve(3);
        $scope = $this->scope(3);
        $nonce = str_repeat('s', 64);
        $body = json_encode(['event_type' => 'CHECKOUT_STATUS_CHANGED', 'id' => 'checkout-security']);
        $ingress = app(SandboxPaymentEventIngress::class);
        $event = $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $inbox = app(PaymentEventInbox::class);
        $claim = $inbox->claim($scope, $account['id']);
        $ingress->callback($scope, $account['id'], $tx['id'], $nonce, $nonce, $body);
        $review = $inbox->review($scope, $event['event_id'], $claim['lease_token'], 'provider_state_mismatch');
        $this->assertSame('review', $review['status']);
        $this->assertSame('provider_state_mismatch', $review['last_error_code']);
        $this->assertNull($inbox->claim($scope, $account['id']));
    }
}
