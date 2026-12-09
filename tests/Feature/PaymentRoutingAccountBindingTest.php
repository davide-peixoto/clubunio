<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PaymentRoutingAccountBindingTest extends TestCase
{
    private IntegrationConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'One'),(20,'Two');
SQL);
        foreach (['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts', '2026_12_07_020000_payment_routing'] as $migration) {
            (require database_path('clubunio/'.$migration.'.php'))->up();
        }
        $actor = Account::findOrFail(1);
        $this->connection = app(IntegrationConnections::class)->save($actor, 10, ['provider' => 'stripe', 'mode' => 'simulation',
            'status' => 'ready', 'revision' => 0, 'reason' => 'Synthetic account binding setup']);
        app(PaymentRouting::class)->save($actor, 10, ['purpose' => 'general_invoice', 'online_mode' => 'enabled',
            'connection_id' => $this->connection->id, 'revision' => 0, 'reason' => 'Synthetic invoice payment rule']);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function installFoundation(): void
    {
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
    }

    private function bind(string $external): array
    {
        return app(PaymentIdentityStore::class)->bindAccount(['tenant_id' => 10, 'connection_id' => (int) $this->connection->id,
            'mode' => 'simulation'], $external);
    }

    private function decision(): array
    {
        return app(PaymentRouting::class)->resolve(10, 'general_invoice');
    }

    private function assertBindingRejected(array $binding): void
    {
        $called = false;
        try {
            app(PaymentRouting::class)->withBinding($binding, function () use (&$called) { $called = true; });
            $this->fail('Changed merchant account was accepted');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame(409, $error->getStatusCode());
        }
        $this->assertFalse($called);
        Http::assertNothingSent();
    }

    public function test_offline_connection_without_configured_accounts_retains_explicit_null_account_binding(): void
    {
        $before = $this->decision();
        $this->assertTrue($before['allowed']);
        $this->assertNull($before['binding']['account_id']);
        $this->assertNull($before['binding']['external_account_id']);
        $this->installFoundation();
        $after = $this->decision();
        $this->assertSame($before['binding'], $after['binding']);
        $this->assertTrue(app(PaymentRouting::class)->withBinding($after['binding'], fn () => true));
    }

    public function test_configured_account_is_frozen_in_the_binding_and_other_tenant_accounts_do_not_affect_it(): void
    {
        $this->installFoundation();
        $account = $this->bind('acct_synthetic_original');
        $foreign = app(IntegrationConnections::class)->save(Account::findOrFail(1), 20, ['provider' => 'stripe', 'mode' => 'simulation',
            'status' => 'ready', 'revision' => 0, 'reason' => 'Synthetic foreign account setup']);
        app(PaymentIdentityStore::class)->bindAccount(['tenant_id' => 20, 'connection_id' => (int) $foreign->id, 'mode' => 'simulation'], 'acct_synthetic_foreign');
        $decision = $this->decision();
        $this->assertTrue($decision['allowed']);
        $this->assertSame($account['id'], $decision['binding']['account_id']);
        $this->assertSame('acct_synthetic_original', $decision['binding']['external_account_id']);
        $this->assertTrue(app(PaymentRouting::class)->withBinding($decision['binding'], fn () => true));
        Http::assertNothingSent();
    }

    public function test_first_account_configuration_and_account_replacement_invalidate_previously_resolved_binding(): void
    {
        $this->installFoundation();
        $unbound = $this->decision()['binding'];
        $original = $this->bind('acct_synthetic_original');
        $this->assertBindingRejected($unbound);
        $bound = $this->decision()['binding'];
        DB::connection('clubunio')->table('clubora.integration_payment_accounts')->where('id', $original['id'])->update(['status' => 'disabled']);
        $replacement = $this->bind('acct_synthetic_replacement');
        $this->assertSame($this->connection->revision, $this->connection->fresh()->revision);
        $this->assertSame($replacement['id'], $this->decision()['binding']['account_id']);
        $this->assertBindingRejected($bound);
    }

    public function test_ambiguous_or_disabled_accounts_block_checkout_without_switching_providers(): void
    {
        $this->installFoundation();
        $first = $this->bind('acct_synthetic_original');
        $this->bind('acct_synthetic_duplicate');
        $this->assertSame('account_unavailable', $this->decision()['reason']);
        DB::connection('clubunio')->table('clubora.integration_payment_accounts')->update(['status' => 'disabled']);
        $this->assertSame('account_unavailable', $this->decision()['reason']);
        DB::connection('clubunio')->table('clubora.integration_payment_accounts')->where('id', $first['id'])->update(['status' => 'ready']);
        $this->assertTrue($this->decision()['allowed']);
    }

    public function test_provider_mismatch_in_account_data_is_rejected(): void
    {
        $this->installFoundation();
        $account = $this->bind('acct_synthetic_original');
        DB::connection('clubunio')->table('clubora.integration_payment_accounts')->where('id', $account['id'])->update(['provider' => 'payrexx']);
        $this->assertSame('account_unavailable', $this->decision()['reason']);
        $this->assertFalse($this->decision()['allowed']);
        Http::assertNothingSent();
    }
}
