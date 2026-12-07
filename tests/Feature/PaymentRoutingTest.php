<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Models\Account;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PaymentRoutingTest extends TestCase
{
    private Account $actor;
    private PaymentRouting $routing;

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
INSERT INTO clubora.accounts VALUES(1,1,0,'Owner'),(2,1,0,'Club admin');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'One'),(20,'Two');
SQL);
        foreach (['2026_12_06_010000_integration_platform.php', '2026_12_06_010010_integration_payment_attempts.php', '2026_12_07_020000_payment_routing.php'] as $migration) {
            (require database_path('clubunio/'.$migration))->up();
        }
        $this->actor = Account::findOrFail(1);
        $this->routing = app(PaymentRouting::class);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function connection(string $provider = 'stripe', int $tenant = 10): IntegrationConnection
    {
        return app(IntegrationConnections::class)->save($this->actor, $tenant, ['provider' => $provider,
            'mode' => 'simulation', 'status' => 'ready', 'revision' => 0, 'reason' => 'Synthetic connection setup']);
    }

    private function policy(string $purpose, string $mode, ?int $connectionId = null, int $revision = 0, int $tenant = 10, array $extra = []): array
    {
        return $this->routing->save($this->actor, $tenant, $extra + ['purpose' => $purpose, 'online_mode' => $mode,
            'connection_id' => $connectionId, 'revision' => $revision, 'reason' => 'Synthetic purpose configuration']);
    }

    private function assertAborts(int $status, callable $action): void
    {
        try { $action(); $this->fail('Expected request to be rejected'); }
        catch (HttpExceptionInterface $e) { $this->assertSame($status, $e->getStatusCode()); }
    }

    public function test_ready_connections_never_enable_unconfigured_purposes(): void
    {
        $this->connection();
        foreach (['membership_fee', 'general_invoice', 'sponsor_run'] as $purpose) {
            $decision = $this->routing->resolve(10, $purpose);
            $this->assertFalse($decision['allowed']);
            $this->assertSame('not_configured', $decision['reason']);
            $this->assertNull($decision['connection']);
        }
        $this->assertSame('unknown_purpose', $this->routing->resolve(10, 'arbitrary_source')['reason']);
        Http::assertNothingSent();
    }

    public function test_independent_online_modes_and_providers_preserve_tenant_isolation(): void
    {
        $stripe = $this->connection();
        $payrexx = $this->connection('payrexx');
        $this->policy('membership_fee', 'disabled');
        $this->policy('general_invoice', 'enabled', $stripe->id);
        $this->policy('sponsor_run', 'enabled', $payrexx->id);
        $this->assertSame('disabled', $this->routing->resolve(10, 'membership_fee')['reason']);
        $this->assertSame($stripe->id, $this->routing->resolve(10, 'general_invoice')['connection']->id);
        $this->assertSame($payrexx->id, $this->routing->resolve(10, 'sponsor_run')['connection']->id);
        $this->assertFalse($this->routing->resolve(20, 'sponsor_run')['allowed']);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
    }

    public function test_only_explicit_inheritance_uses_default_and_disabled_always_wins(): void
    {
        $connection = $this->connection();
        $this->policy('default', 'enabled', $connection->id);
        $this->assertFalse($this->routing->resolve(10, 'sponsor_run')['allowed']);
        $this->policy('general_invoice', 'inherit');
        $this->policy('membership_fee', 'disabled');
        $decision = $this->routing->resolve(10, 'general_invoice');
        $this->assertTrue($decision['allowed']);
        $this->assertNotNull($decision['binding']['default_policy_id']);
        $this->assertSame('disabled', $this->routing->resolve(10, 'membership_fee')['reason']);
        $this->policy('default', 'disabled', null, 1);
        $this->assertSame('disabled', $this->routing->resolve(10, 'general_invoice')['reason']);
    }

    public function test_missing_default_does_not_fall_back_to_ready_connection(): void
    {
        $this->connection();
        $this->policy('sponsor_run', 'inherit');
        $this->assertSame('not_configured', $this->routing->resolve(10, 'sponsor_run')['reason']);
    }

    public function test_foreign_disabled_and_noncheckout_connections_cannot_be_selected(): void
    {
        $foreign = $this->connection('stripe', 20);
        $this->assertAborts(422, fn () => $this->policy('sponsor_run', 'enabled', $foreign->id));
        $incoming = $this->connection('raisenow');
        $this->assertAborts(422, fn () => $this->policy('sponsor_run', 'enabled', $incoming->id));
        $stripe = $this->connection();
        $stripe->forceFill(['status' => 'disabled'])->save();
        $this->assertAborts(422, fn () => $this->policy('sponsor_run', 'enabled', $stripe->id));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_policies')->count());
    }

    public function test_disabled_and_inherited_policies_reject_hidden_connection_selection(): void
    {
        $connection = $this->connection();
        foreach (['disabled', 'inherit'] as $mode) {
            $this->assertAborts(422, fn () => $this->policy('sponsor_run', $mode, $connection->id));
        }
        $this->assertAborts(422, fn () => $this->policy('sponsor_run', 'enabled'));
        $this->assertAborts(422, fn () => $this->policy('default', 'inherit'));
    }

    public function test_capabilities_and_currency_fail_closed_even_for_ready_checkout_provider(): void
    {
        $connection = $this->connection();
        $this->policy('sponsor_run', 'enabled', $connection->id);
        foreach (['payment.authorize', 'payment.capture', 'payment.tokenize', 'payment.charge', 'invented'] as $capability) {
            $this->assertFalse($this->routing->resolve(10, 'sponsor_run', $capability)['allowed']);
        }
        $this->assertSame('unsupported_currency', $this->routing->resolve(10, 'sponsor_run', 'payment.checkout.create', 'EUR')['reason']);
        $this->assertAborts(422, fn () => $this->policy('sponsor_run', 'enabled', $connection->id, 1, 10, ['capabilities' => ['payment.tokenize']]));
    }

    public function test_policy_updates_require_revision_and_fresh_platform_permissions(): void
    {
        $connection = $this->connection();
        $this->policy('sponsor_run', 'enabled', $connection->id);
        $this->assertAborts(409, fn () => $this->policy('sponsor_run', 'disabled'));
        $this->assertAborts(403, fn () => $this->routing->save(Account::findOrFail(2), 10, ['purpose' => 'membership_fee', 'online_mode' => 'disabled', 'revision' => 0, 'reason' => 'Synthetic denied request']));
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => false]);
        $this->assertAborts(403, fn () => $this->policy('membership_fee', 'disabled'));
        $audits = DB::connection('clubunio')->table('clubora.platform_changes')->where('action', 'integration.payment_routing.configure')->get();
        $this->assertCount(1, $audits);
        $this->assertSame('sponsor_run', json_decode($audits[0]->details, true)['purpose']);
    }

    public function test_binding_fences_policy_provider_and_connection_revision_changes(): void
    {
        $stripe = $this->connection();
        $payrexx = $this->connection('payrexx');
        $this->policy('sponsor_run', 'enabled', $stripe->id);
        $binding = $this->routing->resolve(10, 'sponsor_run')['binding'];
        $this->assertSame('stripe', $this->routing->withBinding($binding, fn ($d) => $d['connection']->provider));
        $this->assertSame('stripe', $this->routing->withBinding(array_reverse($binding, true), fn ($d) => $d['connection']->provider));
        $this->assertAborts(409, fn () => $this->routing->withBinding(array_replace($binding, ['policy_revision' => '1']), fn () => $this->fail('String revision accepted')));
        $this->policy('sponsor_run', 'enabled', $payrexx->id, 1);
        $this->assertAborts(409, fn () => $this->routing->withBinding($binding, fn () => $this->fail('Stale provider was executed')));
        $newBinding = $this->routing->resolve(10, 'sponsor_run')['binding'];
        $payrexx->forceFill(['revision' => 2])->save();
        $this->assertAborts(409, fn () => $this->routing->withBinding($newBinding, fn () => $this->fail('Stale connection was executed')));
    }

    public function test_inherited_binding_fences_default_change_and_global_switch(): void
    {
        $connection = $this->connection();
        $this->policy('default', 'enabled', $connection->id);
        $this->policy('general_invoice', 'inherit');
        $binding = $this->routing->resolve(10, 'general_invoice')['binding'];
        $this->policy('default', 'disabled', null, 1);
        $this->assertAborts(409, fn () => $this->routing->withBinding($binding, fn () => $this->fail('Disabled default executed')));
        $this->policy('default', 'enabled', $connection->id, 2);
        $binding = $this->routing->resolve(10, 'general_invoice')['binding'];
        config(['clubunio-integration-platform.enabled' => false]);
        $this->assertSame('unavailable', $this->routing->resolve(10, 'general_invoice')['reason']);
        $this->assertAborts(409, fn () => $this->routing->withBinding($binding, fn () => $this->fail('Global switch bypassed')));
    }

    public function test_configuration_excludes_secrets_and_shows_absent_policies(): void
    {
        $connection = $this->connection();
        $connection->forceFill(['credentials' => ['token' => 'private-fixture-secret'], 'settings' => ['private' => 'hidden-setting']])->save();
        $this->policy('sponsor_run', 'enabled', $connection->id);
        $configuration = $this->routing->configuration(10);
        $this->assertSame($this->routing->purposes(), array_keys($configuration['policies']));
        $this->assertSame('disabled', $configuration['policies']['membership_fee']['online_mode']);
        $this->assertSame(0, $configuration['policies']['membership_fee']['revision']);
        $this->assertSame('stripe', $configuration['policies']['sponsor_run']['preview']['provider']);
        $this->assertStringNotContainsString('private-fixture-secret', json_encode($configuration));
        $this->assertStringNotContainsString('hidden-setting', json_encode($configuration));
    }

    public function test_database_foreign_key_blocks_cross_tenant_policy_even_outside_service(): void
    {
        $connection = $this->connection('stripe', 20);
        $this->expectException(QueryException::class);
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->insert([
            'tenant_id' => 10, 'mode' => 'simulation', 'purpose' => 'sponsor_run', 'online_mode' => 'enabled',
            'connection_id' => $connection->id, 'capabilities' => '["payment.checkout.create"]', 'revision' => 1, 'updated_by' => 1,
        ]);
    }

    public function test_migration_rollback_restores_prior_tables_without_deleting_connections(): void
    {
        $connection = $this->connection();
        $migration = require database_path('clubunio/2026_12_07_020000_payment_routing.php');
        $migration->down();
        $this->assertFalse($this->routing->installed());
        $this->assertSame($connection->id, IntegrationConnection::sole()->id);
        $migration->up();
        $this->assertTrue($this->routing->installed());
        $this->assertFalse($this->routing->resolve(10, 'sponsor_run')['allowed']);
    }

    public function test_populated_policy_history_is_preserved_on_schema_rollback(): void
    {
        $this->policy('membership_fee', 'disabled');
        try {
            (require database_path('clubunio/2026_12_07_020000_payment_routing.php'))->down();
            $this->fail('Populated policy history was dropped');
        } catch (\RuntimeException $e) {
            $this->assertSame('payment_policy_history_not_empty', $e->getMessage());
        }
        $this->assertSame('disabled', $this->routing->resolve(10, 'membership_fee')['reason']);
    }
}
