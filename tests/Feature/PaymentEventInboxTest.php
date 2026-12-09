<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Payments\PaymentEventInbox;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PaymentEventInboxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true], 'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared("ATTACH DATABASE ':memory:' AS clubora; CREATE TABLE clubora.tenants(id INTEGER PRIMARY KEY);CREATE TABLE clubora.integration_connections(id INTEGER PRIMARY KEY,tenant_id INTEGER,provider TEXT,mode TEXT,status TEXT);CREATE TABLE clubora.integration_payment_attempts(id INTEGER PRIMARY KEY,tenant_id INTEGER,connection_id INTEGER,invoice_id INTEGER,reference TEXT,amount_minor INTEGER,currency TEXT,provider TEXT);INSERT INTO clubora.tenants VALUES(10),(20);INSERT INTO clubora.integration_connections VALUES(2,10,'stripe','simulation','ready'),(3,20,'stripe','simulation','ready'),(4,10,'payrexx','simulation','ready'),(5,10,'stripe','simulation','ready');");
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function scope(int $tenant = 10, int $connection = 2): array
    {
        return ['tenant_id' => $tenant, 'connection_id' => $connection, 'mode' => 'simulation'];
    }

    private function mapping(array $extra = []): array
    {
        return $extra + ['reference' => 'cu-synthetic', 'external_checkout_id' => 'cs_one', 'external_payment_id' => null, 'amount_minor' => 1000, 'currency' => 'CHF', 'origin' => 'development_fixture'];
    }

    private function snapshot(string $status = 'paid'): array
    {
        return ['external_id' => 'cs_one', 'reference' => 'cu-synthetic', 'amount_minor' => 1000, 'currency' => 'CHF', 'status' => $status];
    }

    private function envelope(string $provider = 'stripe', string $key = 'evt_one'): array
    {
        return ['provider' => $provider, 'event_key' => $key, 'event_type' => $provider === 'stripe' ? 'checkout.session.completed' : 'transaction.confirmed', 'object_kind' => 'checkout', 'object_id' => 'cs_one', 'semantic_hash' => str_repeat('a', 64)];
    }

    public function test_duplicate_receipts_keep_first_encrypted_content_and_conflicts_fail(): void
    {
        $store = app(PaymentIdentityStore::class);
        $inbox = app(PaymentEventInbox::class);
        $a = $store->bindAccount($this->scope(), 'acct_one');
        $first = $inbox->enqueue($this->scope(), $a['id'], $this->envelope());
        $second = $inbox->enqueue($this->scope(), $a['id'], $this->envelope());
        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(2, $second['delivery_count']);
        $this->assertTrue($second['duplicate']);
        $raw = DB::connection('clubunio')->table('clubora.integration_payment_events')->value('envelope');
        $this->assertStringNotContainsString('cs_one', $raw);
        try {
            $inbox->enqueue($this->scope(), $a['id'], array_replace($this->envelope(), ['semantic_hash' => str_repeat('b', 64)]));
            $this->fail('Conflicting event accepted');
        } catch (\LogicException $e) {
            $this->assertSame('payment_event_receipt_conflict', $e->getMessage());
        }
        $this->assertSame($raw, DB::connection('clubunio')->table('clubora.integration_payment_events')->value('envelope'));
    }

    public function test_atomic_claim_fences_stale_worker_and_recovers_expired_lease(): void
    {
        $store = app(PaymentIdentityStore::class);
        $inbox = app(PaymentEventInbox::class);
        $a = $store->bindAccount($this->scope(), 'acct_one');
        $e = $inbox->enqueue($this->scope(), $a['id'], $this->envelope());
        $first = $inbox->claim($this->scope(), $a['id']);
        $this->assertNull($inbox->claim($this->scope(), $a['id']));
        $this->travel(61)->seconds();
        $second = $inbox->claim($this->scope(), $a['id']);
        $this->assertNotSame($first['lease_token'], $second['lease_token']);
        try {
            $inbox->finish($this->scope(), $e['id'], $first['lease_token']);
            $this->fail('Stale worker acknowledged');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $this->assertSame('processed', $inbox->finish($this->scope(), $e['id'], $second['lease_token'])['status']);
        $this->travelBack();
    }

    public function test_worker_projection_and_finish_rollback_together_after_crash(): void
    {
        $store = app(PaymentIdentityStore::class);
        $inbox = app(PaymentEventInbox::class);
        $a = $store->bindAccount($this->scope(), 'acct_one');
        $tx = $store->registerTransaction($this->scope(), $a['id'], $this->mapping());
        $store->setFixtureSnapshot($this->scope(), $tx['id'], $this->snapshot());
        $event = $inbox->enqueue($this->scope(), $a['id'], $this->envelope());
        $claimed = $inbox->claim($this->scope(), $a['id']);
        try {
            $inbox->withLease($this->scope(), $event['id'], $claimed['lease_token'], function () use ($store, $tx) {
                $store->applySnapshot($this->scope(), $tx['id'], 1);
                throw new \RuntimeException('synthetic crash');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame('pending', $store->transaction($this->scope(), $tx['id'])['state']);
        $this->assertSame('processing', DB::connection('clubunio')->table('clubora.integration_payment_events')->value('status'));
    }

    public function test_retry_limit_delay_targeted_selection_and_revocation(): void
    {
        $store = app(PaymentIdentityStore::class);
        $inbox = app(PaymentEventInbox::class);
        $a = $store->bindAccount($this->scope(), 'acct_one');
        $e = $inbox->enqueue($this->scope(), $a['id'], $this->envelope());
        $this->assertNull($inbox->claim($this->scope(), $a['id'], $e['id'] + 1));
        foreach (range(1, 5) as $attempt) {
            $claim = $inbox->claim($this->scope(), $a['id'], $e['id']);
            $this->assertSame($attempt, $claim['attempts']);
            $result = $inbox->retry($this->scope(), $e['id'], $claim['lease_token'], 'source_unavailable', 1);
            $this->assertSame($attempt === 5 ? 'review' : 'retry', $result['status']);
            $this->travel(2)->seconds();
        }
        $this->assertNull($inbox->claim($this->scope(), $a['id']));
        $this->travelBack();
        DB::connection('clubunio')->table('clubora.integration_payment_accounts')->where('id', $a['id'])->update(['status' => 'disabled']);
        try {
            $inbox->enqueue($this->scope(), $a['id'], $this->envelope());
            $this->fail('Revoked account accepted');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
    }

    public function test_payrexx_completed_duplicates_recheck_and_inflight_duplicates_coalesce(): void
    {
        $scope = $this->scope(10, 4);
        $store = app(PaymentIdentityStore::class);
        $inbox = app(PaymentEventInbox::class);
        $a = $store->bindAccount($scope, 'merchant_one');
        $e = $inbox->enqueue($scope, $a['id'], $this->envelope('payrexx'));
        $first = $inbox->claim($scope, $a['id']);
        $duplicate = $inbox->enqueue($scope, $a['id'], $this->envelope('payrexx'));
        $this->assertTrue($duplicate['recheck_requested']);
        $this->assertSame('pending', $inbox->finish($scope, $e['id'], $first['lease_token'])['status']);
        $second = $inbox->claim($scope, $a['id']);
        $this->assertSame('processed', $inbox->finish($scope, $e['id'], $second['lease_token'])['status']);
        $again = $inbox->enqueue($scope, $a['id'], $this->envelope('payrexx'));
        $this->assertSame('pending', $again['status']);
        $this->assertSame(0, $again['attempts']);
        $this->assertSame($e['id'], $again['id']);
    }

    public function test_due_account_selection_skips_idle_accounts_and_review_replay_is_scoped(): void
    {
        $store = app(PaymentIdentityStore::class);
        $inbox = app(PaymentEventInbox::class);
        $idle = $store->bindAccount($this->scope(), 'acct_idle');
        $due = $store->bindAccount($this->scope(10, 5), 'acct_due');
        $e = $inbox->enqueue($this->scope(10, 5), $due['id'], $this->envelope());
        $selected = $store->accountsForProcessing(10, 1);
        $this->assertCount(1, $selected);
        $this->assertSame($due['id'], $selected[0]['id']);
        $claim = $inbox->claim($this->scope(10, 5), $due['id'], $e['id']);
        $inbox->review($this->scope(10, 5), $e['id'], $claim['lease_token'], 'unmapped_provider_object');
        $this->assertSame([], $store->accountsForProcessing(10, 1));
        try {
            $inbox->replay($this->scope(), $e['id']);
            $this->fail('Foreign replay accepted');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $replay = $inbox->replay($this->scope(10, 5), $e['id']);
        $this->assertSame('pending', $replay['status']);
        $this->assertSame('manual_replay', $replay['last_error_code']);
    }

    public function test_revocation_inside_fenced_callback_rolls_back_projection_and_ack(): void
    {
        $store = app(PaymentIdentityStore::class);
        $inbox = app(PaymentEventInbox::class);
        $a = $store->bindAccount($this->scope(), 'acct_one');
        $tx = $store->registerTransaction($this->scope(), $a['id'], $this->mapping());
        $store->setFixtureSnapshot($this->scope(), $tx['id'], $this->snapshot());
        $event = $inbox->enqueue($this->scope(), $a['id'], $this->envelope());
        $claimed = $inbox->claim($this->scope(), $a['id']);
        try {
            $inbox->withLease($this->scope(), $event['id'], $claimed['lease_token'], function () use ($store, $inbox, $tx, $event, $claimed) {
                $store->applySnapshot($this->scope(), $tx['id'], 1);
                DB::connection('clubunio')->table('clubora.integration_connections')->where('id',2)->update(['status' => 'disabled']);
                $inbox->finish($this->scope(),$event['id'],$claimed['lease_token']);
            });
            $this->fail('Revoked acknowledgement accepted');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $this->assertSame('pending',$store->transaction($this->scope(),$tx['id'])['state']);
        $this->assertSame('processing',DB::connection('clubunio')->table('clubora.integration_payment_events')->value('status'));
    }
}
