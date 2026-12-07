<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Payments\PaymentEventFixtures;
use App\ClubUnio\Integrations\Payments\PaymentEventInbox;
use App\ClubUnio\Integrations\Payments\PaymentEventIngress;
use App\ClubUnio\Integrations\Payments\PaymentEventProcessor;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

final class PaymentProviderEventsTest extends TestCase
{
    private PaymentIdentityStore $identities;

    private PaymentEventFixtures $fixtures;

    private array $scope = ['tenant_id' => 1, 'connection_id' => 1, 'mode' => 'simulation'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2030-01-01T12:00:00Z'));
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.tenants(id integer primary key);
CREATE TABLE clubora.integration_connections(id integer primary key,tenant_id integer,provider text,mode text,status text);
CREATE TABLE clubora.integration_payment_attempts(id integer primary key);
INSERT INTO clubora.tenants VALUES(1),(2);
INSERT INTO clubora.integration_connections VALUES(1,1,'stripe','simulation','ready'),(2,1,'payrexx','simulation','ready'),(3,2,'stripe','simulation','ready');
SQL);
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
        $this->identities = app(PaymentIdentityStore::class);
        $this->fixtures = new PaymentEventFixtures;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function mapping(string $provider = 'stripe'): array
    {
        $scope = ['tenant_id' => 1, 'connection_id' => $provider === 'stripe' ? 1 : 2, 'mode' => 'simulation'];
        $account = $this->identities->bindAccount($scope, $this->fixtures->externalAccount($provider, $scope));
        $transaction = $this->identities->registerTransaction($scope, $account['id'], ['reference' => 'cu-'.$provider,
            'external_checkout_id' => 'cs_test_'.$provider, 'external_payment_id' => $provider === 'stripe' ? 'pi_test_stripe' : '1234',
            'amount_minor' => 1000, 'currency' => 'CHF', 'origin' => 'development_fixture']);

        return [$scope, $account, $transaction];
    }

    private function deliver(array $scope, array $account, array $transaction, string $state = 'paid', string $deliveryId = 'one'): array
    {
        $event = $this->fixtures->signedEvent($account['provider'], $account, $transaction, $state, 'synthetic-secret', now()->timestamp, $deliveryId);

        return app(PaymentEventIngress::class)->receive($scope, $account['id'], $event['raw_body'], $event['signature'], 'synthetic-secret', now()->timestamp);
    }

    private function snapshot(array $scope, array $transaction, string $state): void
    {
        $this->identities->setFixtureSnapshot($scope, $transaction['id'], $this->fixtures->snapshot($transaction['provider'], $transaction, $state));
    }

    public function test_verified_receipt_is_encrypted_idempotent_and_projects_only_current_snapshot(): void
    {
        foreach (['stripe', 'payrexx'] as $provider) {
            [$scope, $account, $transaction] = $this->mapping($provider);
            $this->snapshot($scope, $transaction, 'pending');
            $one = $this->deliver($scope, $account, $transaction, 'paid');
            $two = $this->deliver($scope, $account, $transaction, 'paid');
            $this->assertSame($one['event_id'], $two['event_id']);
            $worker = app(PaymentEventProcessor::class);
            $worker->processOne($scope, $account['id'], $one['event_id']);
            $this->assertSame('pending', $this->identities->transaction($scope, $transaction['id'])['state']);
            $this->snapshot($scope, $transaction, 'paid');
            $next = $this->deliver($scope, $account, $transaction, 'paid', 'two');
            $worker->processOne($scope, $account['id'], $next['event_id']);
            $this->assertSame('paid', $this->identities->transaction($scope, $transaction['id'])['state']);
            $row = DB::connection('clubunio')->table('clubora.integration_payment_events')->where('id', $one['event_id'])->first();
            $this->assertStringNotContainsString('checkout.session', $row->envelope);
            $this->assertStringNotContainsString('synthetic-secret', $row->envelope);
        }
        Http::assertNothingSent();
        $this->assertFalse(DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.invoices'));
    }

    public function test_signature_is_verified_again_even_for_duplicate_delivery(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $this->deliver($scope, $account, $transaction);
        $event = $this->fixtures->signedEvent('stripe', $account, $transaction, 'paid', 'synthetic-secret', now()->timestamp);
        $this->expectException(InvalidArgumentException::class);
        app(PaymentEventIngress::class)->receive($scope, $account['id'], $event['raw_body'].' ', $event['signature'], 'synthetic-secret', now()->timestamp);
    }

    public function test_same_stripe_event_id_with_changed_financial_meaning_conflicts(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $this->deliver($scope, $account, $transaction);
        $transaction['amount_minor']++;
        $this->expectException(LogicException::class);
        $this->deliver($scope, $account, $transaction);
    }

    public function test_out_of_order_notifications_cannot_roll_paid_back_to_pending(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $this->snapshot($scope, $transaction, 'paid');
        $one = $this->deliver($scope, $account, $transaction, 'paid');
        app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $one['event_id']);
        $old = $this->deliver($scope, $account, $transaction, 'pending', 'old');
        app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $old['event_id']);
        $this->assertSame('paid', $this->identities->transaction($scope, $transaction['id'])['state']);
        $this->snapshot($scope, $transaction, 'pending');
        $stale = $this->deliver($scope, $account, $transaction, 'pending', 'stale');
        app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $stale['event_id']);
        $this->assertSame('paid', $this->identities->transaction($scope, $transaction['id'])['state']);
    }

    public function test_missing_snapshot_retries_only_after_backoff_and_worker_does_not_recheck_old_signature(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $event = $this->deliver($scope, $account, $transaction);
        $worker = app(PaymentEventProcessor::class);
        $worker->processOne($scope, $account['id'], $event['event_id']);
        $this->assertSame('idle', $worker->processOne($scope, $account['id'], $event['event_id'])['status']);
        $this->snapshot($scope, $transaction, 'paid');
        Carbon::setTestNow(now()->addMinutes(10));
        $worker->processOne($scope, $account['id'], $event['event_id']);
        $this->assertSame('paid', $this->identities->transaction($scope, $transaction['id'])['state']);
    }

    public function test_unmapped_object_and_wrong_snapshot_are_reviewed_without_invoice_lookup(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $forged = $transaction;
        $forged['external_checkout_id'] = 'cs_test_unknown';
        $event = $this->deliver($scope, $account, $forged);
        app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $event['event_id']);
        $row = DB::connection('clubunio')->table('clubora.integration_payment_events')->where('id', $event['event_id'])->first();
        $this->assertSame('review', $row->status);
        $this->assertSame('unmapped_provider_object', $row->last_error_code);
        $this->assertSame('pending', $this->identities->transaction($scope, $transaction['id'])['state']);
    }

    public function test_expired_lease_can_be_reclaimed_and_old_worker_cannot_apply_or_acknowledge(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $this->snapshot($scope, $transaction, 'paid');
        $event = $this->deliver($scope, $account, $transaction);
        $inbox = app(PaymentEventInbox::class);
        $lease = $inbox->claim($scope, $account['id'], $event['event_id']);
        Carbon::setTestNow(now()->addSeconds(61));
        app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $event['event_id']);
        $this->assertSame('paid', $this->identities->transaction($scope, $transaction['id'])['state']);
        $this->expectException(LogicException::class);
        $inbox->withLease($scope, $lease['id'], $lease['lease_token'], fn () => $this->fail('Expired owner acquired fence'));
    }

    public function test_crash_between_projection_and_ack_rolls_back_then_reclaims_lease(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $this->snapshot($scope, $transaction, 'paid');
        $event = $this->deliver($scope, $account, $transaction);
        $inbox = app(PaymentEventInbox::class);
        $lease = $inbox->claim($scope, $account['id'], $event['event_id']);
        try {
            $inbox->withLease($scope, $lease['id'], $lease['lease_token'], function () use ($scope, $transaction) {
                $this->identities->applySnapshot($scope, $transaction['id'], 1);
                throw new \RuntimeException('synthetic_worker_crash');
            });
            $this->fail('Crash not raised');
        } catch (\RuntimeException $error) {
            $this->assertSame('synthetic_worker_crash', $error->getMessage());
        }
        $this->assertSame('pending', $this->identities->transaction($scope, $transaction['id'])['state']);
        Carbon::setTestNow(now()->addSeconds(61));
        app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $event['event_id']);
        $this->assertSame('paid', $this->identities->transaction($scope, $transaction['id'])['state']);
    }

    public function test_missing_snapshot_retries_are_bounded_and_end_in_review(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        $event = $this->deliver($scope, $account, $transaction);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $event['event_id']);
            Carbon::setTestNow(now()->addSeconds(61));
        }
        $row = DB::connection('clubunio')->table('clubora.integration_payment_events')->where('id', $event['event_id'])->first();
        $this->assertSame('review', $row->status);
        $this->assertSame(5, $row->attempts);
        $this->assertSame('idle', app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $event['event_id'])['status']);
    }

    public function test_cross_scope_and_revoked_connection_fail_closed(): void
    {
        [$scope, $account, $transaction] = $this->mapping();
        try {
            $this->deliver(['tenant_id' => 2, 'connection_id' => 3, 'mode' => 'simulation'], $account, $transaction);
            $this->fail('Foreign account accepted');
        } catch (LogicException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $event = $this->deliver($scope, $account, $transaction);
        DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 1)->update(['status' => 'disabled']);
        $this->expectException(LogicException::class);
        app(PaymentEventProcessor::class)->processOne($scope, $account['id'], $event['event_id']);
    }

    public function test_partial_refund_event_reconciles_original_payment_using_original_amount_snapshot(): void
    {
        [$scope, $account, $transaction] = $this->mapping('payrexx');
        $worker = app(PaymentEventProcessor::class);
        $this->snapshot($scope, $transaction, 'paid');
        $paid = $this->deliver($scope, $account, $transaction, 'paid');
        $worker->processOne($scope, $account['id'], $paid['event_id']);
        $this->snapshot($scope, $transaction, 'partially_refunded');
        $partial = $this->deliver($scope, $account, $transaction, 'partially_refunded');
        $worker->processOne($scope, $account['id'], $partial['event_id']);
        $fresh = $this->identities->transaction($scope, $transaction['id']);
        $this->assertSame('partially_refunded', $fresh['state']);
        $this->assertSame(1000, $fresh['fixture_snapshot']['amount_minor']);
        $this->assertFalse(DB::connection('clubunio')->getSchemaBuilder()->hasTable('clubora.invoices'));
        Http::assertNothingSent();
    }

    public function test_payrexx_repeated_semantic_state_is_rechecked_after_dispute(): void
    {
        [$scope, $account, $transaction] = $this->mapping('payrexx');
        $worker = app(PaymentEventProcessor::class);
        $this->snapshot($scope, $transaction, 'paid');
        $confirmed = $this->deliver($scope, $account, $transaction, 'paid');
        $worker->processOne($scope, $account['id'], $confirmed['event_id']);
        $dispute = $this->deliver($scope, $account, $transaction, 'review');
        $worker->processOne($scope, $account['id'], $dispute['event_id']);
        $again = $this->deliver($scope, $account, $transaction, 'paid');
        $this->assertSame($confirmed['event_id'], $again['event_id']);
        $worker->processOne($scope, $account['id'], $again['event_id']);
        $this->assertSame('paid', $this->identities->transaction($scope, $transaction['id'])['state']);
    }
}
