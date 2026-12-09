<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PaymentIdentityStoreTest extends TestCase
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

    public function test_mapping_scope_immutability_and_encrypted_snapshot_projection(): void
    {
        $store = app(PaymentIdentityStore::class);
        $account = $store->bindAccount($this->scope(), 'acct_one');
        $row = $store->registerTransaction($this->scope(), $account['id'], $this->mapping());
        $same = $store->registerTransaction($this->scope(), $account['id'], $this->mapping());
        $this->assertSame($row['id'], $same['id']);
        $mapped = $store->setFixtureSnapshot($this->scope(), $row['id'], $this->snapshot());
        $this->assertSame(1, $mapped['snapshot_revision']);
        $raw = DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('fixture_snapshot');
        $this->assertStringNotContainsString('cs_one', $raw);
        $this->assertSame('paid', $store->applySnapshot($this->scope(), $row['id'], 1)['state']);
        $this->assertSame(1, $store->applySnapshot($this->scope(), $row['id'], 1)['processed_snapshot_revision']);
        Http::assertNothingSent();
    }

    public function test_shared_merchant_and_cross_tenant_ids_fail_closed(): void
    {
        $store = app(PaymentIdentityStore::class);
        $account = $store->bindAccount($this->scope(), 'acct_one');
        foreach ([$this->scope(20, 3), $this->scope(10, 5)] as $scope) {
            try {
                $store->bindAccount($scope, 'acct_one');
                $this->fail('Merchant shared');
            } catch (\LogicException $e) {
                $this->assertSame('payment_account_binding_conflict', $e->getMessage());
            }
        }
        try {
            $store->account($this->scope(20, 3), $account['id']);
            $this->fail('Foreign account accepted');
        } catch (\LogicException $e) {
            $this->assertSame('payment_account_unavailable', $e->getMessage());
        }
        $this->assertNull($store->activeAccount($this->scope(20, 3)));
        $this->assertCount(0, $store->accountsForProcessing(10));
    }

    public function test_duplicate_external_identity_and_changed_amount_are_rejected_without_corrupting_first_mapping(): void
    {
        $store = app(PaymentIdentityStore::class);
        $account = $store->bindAccount($this->scope(), 'acct_one');
        $row = $store->registerTransaction($this->scope(), $account['id'], $this->mapping());
        foreach ([['reference' => 'cu-other'], ['amount_minor' => 2000]] as $extra) {
            try {
                $store->registerTransaction($this->scope(), $account['id'], $this->mapping($extra));
                $this->fail('Mapping overwritten');
            } catch (\LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(1000, $store->transaction($this->scope(), $row['id'])['amount_minor']);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_transactions')->count());
    }

    public function test_invoice_attempt_mapping_requires_exact_existing_financial_tuple(): void
    {
        DB::connection('clubunio')->table('clubora.integration_payment_attempts')->insert(['id' => 1, 'tenant_id' => 10, 'connection_id' => 2, 'invoice_id' => 900, 'reference' => 'cu-synthetic', 'amount_minor' => 1000, 'currency' => 'CHF', 'provider' => 'stripe']);
        $store = app(PaymentIdentityStore::class);
        $a = $store->bindAccount($this->scope(), 'acct_one');
        try {
            $store->registerTransaction($this->scope(), $a['id'], $this->mapping(['origin' => 'invoice_simulation', 'invoice_attempt_id' => 1, 'amount_minor' => 1001]));
            $this->fail('Wrong attempt amount');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        $row = $store->registerTransaction($this->scope(), $a['id'], $this->mapping(['origin' => 'invoice_simulation', 'invoice_attempt_id' => 1]));
        $this->assertSame(1, $row['invoice_attempt_id']);
    }

    public function test_snapshot_null_ids_pii_extra_keys_and_regressions_are_rejected(): void
    {
        $store = app(PaymentIdentityStore::class);
        $a = $store->bindAccount($this->scope(), 'acct_one');
        $row = $store->registerTransaction($this->scope(), $a['id'], $this->mapping());
        foreach ([array_replace($this->snapshot(), ['external_id' => null]), $this->snapshot() + ['email' => 'private@example.invalid']] as $snapshot) {
            try {
                $store->setFixtureSnapshot($this->scope(), $row['id'], $snapshot);
                $this->fail('Invalid snapshot accepted');
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
        $store->setFixtureSnapshot($this->scope(), $row['id'], $this->snapshot());
        $store->applySnapshot($this->scope(), $row['id'], 1);
        $store->setFixtureSnapshot($this->scope(), $row['id'], $this->snapshot('pending'));
        try {
            $store->applySnapshot($this->scope(), $row['id'], 2);
            $this->fail('Paid regressed');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->assertSame('paid', $store->transaction($this->scope(), $row['id'])['state']);
        $this->assertSame(1, $store->transaction($this->scope(), $row['id'])['processed_snapshot_revision']);
        $recovered = $store->setFixtureSnapshot($this->scope(), $row['id'], $this->snapshot('paid'));
        $this->assertSame(3, $recovered['snapshot_revision']);
        $this->assertSame('paid', $store->applySnapshot($this->scope(), $row['id'], 3)['state']);
        $this->assertSame(3, $store->transaction($this->scope(), $row['id'])['processed_snapshot_revision']);
    }

    public function test_revoked_connection_blocks_mutation_and_migration_down_preserves_legacy_tables(): void
    {
        $store = app(PaymentIdentityStore::class);
        $store->bindAccount($this->scope(), 'acct_one');
        DB::connection('clubunio')->table('clubora.integration_connections')->where('id', 2)->update(['status' => 'disabled']);
        try {
            $store->bindAccount($this->scope(), 'acct_other');
            $this->fail('Revocation ignored');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->down();
        $this->assertFalse($store->installed());
        $this->assertTrue(Schema::connection('clubunio')->hasTable('clubora.integration_payment_attempts'));
    }

    public function test_composite_database_scope_and_ambiguous_active_account_fail_closed(): void
    {
        $store = app(PaymentIdentityStore::class);
        $account = $store->bindAccount($this->scope(), 'acct_one');
        try {
            DB::connection('clubunio')->table('clubora.integration_payment_transactions')->insert(['account_id' => $account['id'], 'tenant_id' => 20, 'connection_id' => 3, 'provider' => 'stripe', 'mode' => 'simulation', 'reference' => 'foreign', 'external_checkout_id' => 'cs_foreign', 'amount_minor' => 1000, 'currency' => 'CHF', 'origin' => 'development_fixture']);
            $this->fail('Composite foreign key accepted another tenant');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
        $store->bindAccount($this->scope(), 'acct_two');
        try {
            $store->activeAccount($this->scope());
            $this->fail('Ambiguous account silently selected');
        } catch (\LogicException $error) {
            $this->assertSame('ambiguous_payment_account', $error->getMessage());
        }
    }
}
