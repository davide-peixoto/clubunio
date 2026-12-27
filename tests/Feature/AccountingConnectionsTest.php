<?php

namespace Tests\Feature;

use App\ClubUnio\Integrations\Accounting\AccountingConnections;
use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Models\{Account, Setting, Tenant};
use App\ClubUnio\Services\{BexioConnectionService, BexioOidcClient};
use Illuminate\Support\Facades\{Artisan, Crypt, DB, Http};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class AccountingConnectionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-integration-platform.enabled' => true, 'clubunio-accounting-framework.enabled' => false,
            'clubunio-support.enabled' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'clubunio-erpnext.enabled' => true, 'clubunio-erpnext.origin' => 'https://erp.example.test']);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer PRIMARY KEY,active boolean,api_only boolean,display_name text);
CREATE TABLE clubora.platform_admins(account_id integer PRIMARY KEY,active boolean);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY,name text,accounting_provider text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.platform_changes(id integer PRIMARY KEY,tenant_id integer,actor_id integer,action text,details text);
CREATE TABLE clubora.tenant_settings(id integer PRIMARY KEY,tenant_id integer,area text,key text,label text,value_type text,enabled boolean,is_secret boolean,encrypted_value text,created_at text,updated_at text,UNIQUE(tenant_id,area,key));
INSERT INTO clubora.accounts VALUES(1,1,0,'Platform owner'),(2,1,0,'Club admin');
INSERT INTO clubora.platform_admins VALUES(1,1);
INSERT INTO clubora.tenants VALUES(10,'One','bexio'),(20,'Two','bexio'),(30,'No accounting','none');
ALTER TABLE clubora.tenants ADD COLUMN erp_module_enabled boolean NOT NULL DEFAULT false;
UPDATE clubora.tenants SET erp_module_enabled=true WHERE id=10;
INSERT INTO clubora.tenant_accounts VALUES(10,1,'admin'),(10,2,'admin');
SQL);
        (require database_path('clubunio/2026_12_06_010000_integration_platform.php'))->up();
    }

    protected function tearDown(): void { DB::purge('clubunio');parent::tearDown(); }
    private function service(): AccountingConnections { return app(AccountingConnections::class); }
    private function actor(): Account { return Account::findOrFail(1); }
    private function tenant(int $id = 10): Tenant { return Tenant::findOrFail($id); }
    private function putSetting(int $tenant, string $area, string $key, string $value): Setting
    {
        $row = Setting::where('tenant_id', $tenant)->where('area', $area)->where('key', $key)->first() ?? new Setting;
        $row->forceFill(['tenant_id' => $tenant, 'area' => $area, 'key' => $key, 'label' => $key,
            'enabled' => true, 'is_secret' => true, 'value_type' => 'string', 'encrypted_value' => Crypt::encryptString($value)])->save();
        return $row;
    }
    private function bexio(int $tenant = 10, array $extra = []): Setting
    {
        foreach (['BEXIO_CLIENT_ID' => 'fixture-client', 'BEXIO_CLIENT_SECRET' => 'fixture-client-secret', 'BEXIO_AUTHORIZE_SCOPES' => 'kb_invoice_show'] as $key => $value) $this->putSetting($tenant, 'bexio', $key, $value);
        $data = array_replace(['fingerprint' => app(BexioConnectionService::class)->configuration($this->tenant($tenant))['fingerprint'],
            'access_token' => 'fixture-old-access', 'refresh_token' => 'fixture-old-refresh', 'expires_at' => time() + 3600,
            'connected_at' => '2026-12-07T01:02:03+00:00', 'connected_by' => 1], $extra);
        return $this->putSetting($tenant, 'bexio', BexioConnectionService::CONNECTION_KEY, json_encode($data));
    }
    private function erpnext(int $tenant = 10, array $extra = []): Setting
    {
        DB::connection('clubunio')->table('clubora.tenants')->where('id', $tenant)->update(['accounting_provider' => 'erpnext']);
        return $this->putSetting($tenant, 'erpnext', 'ERPNEXT_CONNECTION', json_encode(array_replace([
            'origin' => 'https://erp.example.test', 'company' => 'Fixture Company', 'api_key' => 'fixture-key', 'api_secret' => 'fixture-secret'], $extra)));
    }
    private function adopt(int $tenant = 10): array { return $this->service()->adopt($this->actor(), $tenant, 'Adopt existing canonical connection'); }
    private function reject(callable $operation, int $status = 409): void
    {
        try { $operation();$this->fail('Expected a rejected accounting binding'); }
        catch (HttpExceptionInterface $error) { $this->assertSame($status, $error->getStatusCode()); }
    }

    public function test_adoption_before_enforcement_is_idempotent_and_never_copies_or_changes_settings(): void
    {
        $this->bexio();
        $before = DB::connection('clubunio')->table('clubora.tenant_settings')->orderBy('id')->get()->toJson();
        $first = $this->adopt();$second = $this->adopt();
        $this->assertTrue($first['changed']);$this->assertFalse($second['changed']);
        $this->assertSame($first['connection_id'], $second['connection_id']);
        $row = IntegrationConnection::findOrFail($first['connection_id']);
        $this->assertSame('accounting', $row->mode);$this->assertSame(1, $row->revision);
        $this->assertNull($row->getRawOriginal('credentials'));
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.platform_changes')->count());
        $this->assertSame($before, DB::connection('clubunio')->table('clubora.tenant_settings')->orderBy('id')->get()->toJson());
        $safe = json_encode($this->service()->configuration(10));
        foreach (['fixture-old-access', 'fixture-old-refresh', 'fixture-client-secret', 'binding_fingerprint'] as $secret) $this->assertStringNotContainsString($secret, $safe);
        $this->assertSame('local_reference', $first['configuration']['bexio']['verification']);
        $this->assertNull($this->service()->assertBound($this->tenant(), 'bexio'));
        config(['clubunio-accounting-framework.enabled' => true]);
        $this->assertSame($row->id, $this->service()->assertBound($this->tenant(), 'bexio')->id);
        Http::assertNothingSent();
    }

    public function test_canonical_refresh_remains_single_writer_and_rollback_never_restores_old_tokens(): void
    {
        $this->bexio(10, ['expires_at' => 1]);$adopted = $this->adopt();
        $binding = IntegrationConnection::findOrFail($adopted['connection_id'])->settings;
        Http::fake([BexioOidcClient::TOKEN_ENDPOINT => Http::response(['access_token' => 'fixture-rotated-access', 'refresh_token' => 'fixture-rotated-refresh', 'expires_in' => 3600, 'token_type' => 'Bearer'])]);
        $canonical = app(BexioConnectionService::class);
        $this->assertSame('fixture-rotated-access', $canonical->accessToken($this->tenant()));
        $this->assertSame('fixture-rotated-access', $canonical->accessToken($this->tenant(), 'fixture-old-access'));
        Http::assertSentCount(1);
        $this->assertFalse($this->adopt()['changed']);
        $this->assertSame($binding, IntegrationConnection::findOrFail($adopted['connection_id'])->settings);
        config(['clubunio-accounting-framework.enabled' => true]);$this->service()->assertBound($this->tenant(), 'bexio');
        $cipher = Setting::where('key', BexioConnectionService::CONNECTION_KEY)->value('encrypted_value');
        IntegrationConnection::findOrFail($adopted['connection_id'])->delete();
        config(['clubunio-accounting-framework.enabled' => false]);
        $this->assertNull($this->service()->assertBound($this->tenant(), 'bexio'));
        $this->assertSame($cipher, Setting::where('key', BexioConnectionService::CONNECTION_KEY)->value('encrypted_value'));
        $this->assertSame('fixture-rotated-refresh', $canonical->connection($this->tenant())['refresh_token']);
        $this->assertSame('fixture-rotated-access', $canonical->accessToken($this->tenant()));
        Http::assertSentCount(1);
    }

    public function test_reauthorization_invalidates_old_binding_without_silent_readoption(): void
    {
        $row = $this->bexio();$this->adopt();
        $data = json_decode(Crypt::decryptString($row->encrypted_value), true);$data['connected_at'] = '2026-12-07T01:02:04+00:00';
        $this->putSetting(10, 'bexio', BexioConnectionService::CONNECTION_KEY, json_encode($data));
        config(['clubunio-accounting-framework.enabled' => true]);
        $this->reject(fn () => $this->service()->assertBound($this->tenant(), 'bexio'));
        $this->reject(fn () => $this->adopt());
        $this->assertSame('stale', $this->service()->configuration(10)['bexio']['status']);
        $this->assertSame(1, IntegrationConnection::first()->revision);
        Http::assertNothingSent();
    }

    public function test_foreign_tenant_reference_and_provider_switch_fail_closed(): void
    {
        $this->bexio(10);$this->bexio(20);$this->adopt(10);$this->adopt(20);
        $first = IntegrationConnection::where('tenant_id', 10)->first();
        IntegrationConnection::where('tenant_id', 20)->first()->forceFill(['settings' => $first->settings])->save();
        config(['clubunio-accounting-framework.enabled' => true]);
        $this->reject(fn () => $this->service()->assertBound($this->tenant(20), 'bexio'));
        $this->reject(fn () => $this->service()->assertBound($this->tenant(10), 'erpnext'));
        Http::assertNothingSent();
    }

    public function test_missing_and_corrupt_canonical_sources_never_create_registry_rows(): void
    {
        $this->reject(fn () => $this->adopt());
        $row = $this->bexio();$row->forceFill(['encrypted_value' => 'invalid-ciphertext'])->save();
        $this->reject(fn () => $this->adopt());
        $this->assertSame('invalid', $this->service()->configuration(10)['bexio']['status']);
        $this->assertSame(0, IntegrationConnection::count());Http::assertNothingSent();
    }

    public function test_enforcement_off_preserves_legacy_but_missing_binding_fails_when_enabled(): void
    {
        $this->assertNull($this->service()->assertBound($this->tenant(), 'bexio'));
        config(['clubunio-accounting-framework.enabled' => true]);
        $this->reject(fn () => $this->service()->assertBound($this->tenant(), 'bexio'));
        $this->assertSame('none', $this->tenant(30)->accounting_provider);
        $this->assertFalse($this->adopt(30)['adopted']);Http::assertNothingSent();
    }

    public function test_disabled_binding_and_unexpected_credential_copy_are_not_overwritten(): void
    {
        $this->bexio();$this->adopt();$row = IntegrationConnection::first();
        $row->forceFill(['status' => 'disabled'])->save();$this->reject(fn () => $this->adopt());
        $row->forceFill(['status' => 'ready', 'credentials' => ['unexpected' => 'fixture-secret']])->save();
        $this->reject(fn () => $this->adopt());
        config(['clubunio-accounting-framework.enabled' => true]);$this->reject(fn () => $this->service()->assertBound($this->tenant(), 'bexio'));
        $this->assertSame(1, $row->fresh()->revision);Http::assertNothingSent();
    }

    public function test_erpnext_adopts_selected_tenant_source_and_accepts_key_rotation_not_company_change(): void
    {
        $row = $this->erpnext();$this->adopt();$binding = IntegrationConnection::first()->settings;
        $data = json_decode(Crypt::decryptString($row->encrypted_value), true);$data['api_secret'] = 'fixture-replaced-secret';
        $this->putSetting(10, 'erpnext', 'ERPNEXT_CONNECTION', json_encode($data));
        $this->assertFalse($this->adopt()['changed']);$this->assertSame($binding, IntegrationConnection::first()->settings);
        config(['clubunio-accounting-framework.enabled' => true]);$this->service()->assertBound($this->tenant(), 'erpnext');
        $data['company'] = 'Different Company';$this->putSetting(10, 'erpnext', 'ERPNEXT_CONNECTION', json_encode($data));
        $this->reject(fn () => $this->adopt());$this->reject(fn () => $this->service()->assertBound($this->tenant(), 'erpnext'));
        Http::assertNothingSent();
    }

    public function test_platform_erpnext_is_only_safe_metadata_and_never_a_tenant_adoption(): void
    {
        config(['clubunio-owner-erpnext.enabled' => true, 'clubunio-owner-erpnext.origin' => 'https://owner-erp.example.test',
            'clubunio-owner-erpnext.namespace' => 'owner', 'clubunio-owner-erpnext.api_key' => 'fixture-owner-key', 'clubunio-owner-erpnext.api_secret' => 'fixture-owner-secret']);
        $data = $this->service()->platformConfiguration();$this->assertTrue($data['configured']);
        $this->assertSame('platform', $data['scope']);$this->assertStringNotContainsString('fixture-owner', json_encode($data));
        $this->assertFalse($this->adopt(30)['adopted']);$this->assertSame(0, IntegrationConnection::count());
        config(['clubunio-owner-erpnext.origin' => 'https://secret@owner-erp.example.test/path']);
        $this->assertNull($this->service()->platformConfiguration()['origin']);Http::assertNothingSent();
    }

    public function test_platform_authorization_is_required_and_production_pins_remain_unchanged(): void
    {
        $this->bexio();$pins = ['connection_hash' => str_repeat('a', 64), 'profile_sha256' => str_repeat('b', 64)];
        config(['clubunio-assistant-bexio.production_enabled' => false, 'clubunio-assistant-bexio.production_companies.10' => $pins]);
        $this->reject(fn () => $this->service()->adopt(Account::findOrFail(2), 10, 'Must be platform administrator'), 403);
        $this->adopt();$this->assertFalse(config('clubunio-assistant-bexio.production_enabled'));
        $this->assertSame($pins, config('clubunio-assistant-bexio.production_companies.10'));Http::assertNothingSent();
    }

    public function test_platform_authority_is_rechecked_inside_the_adoption_transaction(): void
    {
        $this->bexio();$revoked = false;
        DB::connection('clubunio')->listen(function ($event) use (&$revoked) {
            if (!$revoked && str_contains($event->sql, 'platform_admins') && str_contains($event->sql, 'exists')) {
                $revoked = true;
                DB::connection('clubunio')->table('clubora.platform_admins')->where('account_id', 1)->update(['active' => false]);
            }
        });
        $this->reject(fn () => $this->adopt(), 403);
        $this->assertTrue($revoked);$this->assertSame(0, IntegrationConnection::count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_changes')->count());
        Http::assertNothingSent();
    }

    public function test_cli_all_adopts_only_selected_sources_atomically_and_emits_masked_json(): void
    {
        $this->bexio(10);
        $this->assertSame(1, Artisan::call('clubunio:accounting-integrations:adopt', ['--actor' => 1, '--all' => true, '--reason' => 'Release adoption of canonical sources']));
        $this->assertFalse(json_decode(Artisan::output(), true)['ok']);$this->assertSame(0, IntegrationConnection::count());
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.platform_changes')->count());
        $this->bexio(20);
        $this->assertSame(0, Artisan::call('clubunio:accounting-integrations:adopt', ['--actor' => 1, '--all' => true, '--reason' => 'Release adoption of canonical sources']));
        $result = json_decode(Artisan::output(), true);$this->assertTrue($result['ok']);$this->assertSame(2, $result['changed']);
        $this->assertCount(2, $result['tenants']);$this->assertStringNotContainsString('fixture-', Artisan::output());
        $this->assertSame(0, Artisan::call('clubunio:accounting-integrations:adopt', ['--actor' => 1, '--tenant' => 10, '--reason' => 'Release adoption of canonical sources']));
        $this->assertSame(0, json_decode(Artisan::output(), true)['changed']);
        $this->assertSame(2, DB::connection('clubunio')->table('clubora.platform_changes')->count());
        $this->assertSame(2, Artisan::call('clubunio:accounting-integrations:adopt', ['--actor' => 1, '--tenant' => 10, '--all' => true, '--reason' => 'Release adoption of canonical sources']));
        Http::assertNothingSent();
    }
}
