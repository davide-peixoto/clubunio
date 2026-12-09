<?php

namespace Tests\Feature;

use App\ClubUnio\Services\InvoiceTaxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MobileSandboxPaymentStatusTest extends TestCase
{
    private string $session = '11111111-1111-4111-8111-111111111111';

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = str_repeat('a', 64);
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-payment-sandbox.enabled' => true, 'app.key' => 'base64:'.base64_encode(str_repeat('a',32)), 'cache.default' => 'array', 'clubunio-mobile.enabled' => true,
            'clubunio-mobile.bootstrap.enabled' => false, 'clubunio-security.enabled' => false,
            'clubunio-role-mfa.enabled' => false, 'clubunio-verein-oidc.invites_enabled' => false, 'clubunio-domains.hosts' => [],
            'clubunio-integration-platform.enabled' => true, 'clubunio-integration-platform.development' => true]);
        DB::purge('clubunio');
        Http::preventStrayRequests();
        DB::connection('clubunio')->unprepared(<<<'SQL'
ATTACH DATABASE ':memory:' AS clubora;
CREATE TABLE clubora.accounts(id integer primary key,username text,display_name text,active boolean,api_only boolean);
CREATE TABLE clubora.tenants(id integer primary key,slug text,name text);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text,portal_enabled boolean,access_profile_id integer);
CREATE TABLE clubora.members(id integer primary key,tenant_id integer,archived_at text,exit_date text,status_id integer,birth_date text);
CREATE TABLE clubora.member_statuses(id integer primary key,ends_membership boolean);
CREATE TABLE clubora.account_member_links(tenant_id integer,account_id integer,member_id integer,state text,kind text,source text);
CREATE TABLE clubora.account_roles(code text,active boolean);
CREATE TABLE clubora.access_profiles(id integer,tenant_id integer,active boolean,permissions text);
CREATE TABLE clubora.mobile_sessions(id text,account_id integer,token_hash text,expires_at text,revoked_at text,security_stamp text);
CREATE TABLE clubora.invoices(id integer primary key,tenant_id integer,active boolean,status_id integer,workflow_status_id integer,bexio_invoice_id text,revision integer,invoice_category_id integer);
CREATE TABLE clubora.invoice_categories(id integer primary key,tenant_id integer,code text,active boolean);
CREATE TABLE clubora.invoice_lines(id integer primary key,tenant_id integer,invoice_id integer,active boolean,contribution boolean);
CREATE TABLE clubora.invoice_statuses(id integer primary key,tenant_id integer,code text);
CREATE TABLE clubora.bexio_balances(id integer primary key,object_id integer,object_type text);
CREATE TABLE clubora.integration_connections(id integer primary key,tenant_id integer,provider text,mode text,status text,revision integer);
INSERT INTO clubora.accounts VALUES(1,'fixture','Fixture',1,0);
INSERT INTO clubora.tenants VALUES(1,'fixture','Fixture'),(2,'foreign','Foreign');
INSERT INTO clubora.tenant_accounts VALUES(1,1,'admin',1,null);
INSERT INTO clubora.invoice_statuses VALUES(1,1,'O'),(2,2,'O');
INSERT INTO clubora.invoices VALUES(7,1,1,1,null,null,1,1),(8,2,1,2,null,null,1,2);
INSERT INTO clubora.invoice_categories VALUES(1,1,'other',1),(2,2,'other',1);
INSERT INTO clubora.invoice_lines VALUES(1,1,7,1,0),(2,2,8,1,0);
INSERT INTO clubora.integration_connections VALUES(1,1,'stripe','simulation','ready',1);
SQL);
        (require database_path('clubunio/2026_12_06_010010_integration_payment_attempts.php'))->up();
        (require database_path('clubunio/2026_12_07_020000_payment_routing.php'))->up();
        (require database_path('clubunio/2026_12_07_020010_payment_attempt_routes.php'))->up();
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->insert([
            'tenant_id' => 1, 'mode' => 'simulation', 'purpose' => 'general_invoice', 'online_mode' => 'enabled',
            'connection_id' => 1, 'capabilities' => '["payment.checkout.create"]', 'revision' => 1,
            'updated_by' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('clubunio')->table('clubora.mobile_sessions')->insert(['id' => $this->session,
            'account_id' => 1, 'token_hash' => hash('sha256', $this->secret), 'expires_at' => now()->addDay()->toIso8601String()]);
        $this->mock(InvoiceTaxService::class)->shouldReceive('summary')->andReturn(['total_cents' => 12345]);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function endpoint(int $invoice = 7): string
    {
        return '/api/mobile/v1/clubs/1/invoices/'.$invoice.'/payment';
    }

    private function token(): string
    {
        return $this->session.'.'.$this->secret;
    }

    private function sandbox(): void
    {
        DB::connection('clubunio')->table('clubora.integration_connections')->update(['mode' => 'sandbox']);
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->update(['mode' => 'sandbox']);
        (require database_path('clubunio/2026_12_07_010000_payment_event_foundation.php'))->up();
        (require database_path('clubunio/2026_12_07_030000_sandbox_checkouts.php'))->up();
        $scope = ['tenant_id' => 1, 'connection_id' => 1, 'mode' => 'sandbox'];
        $store = app(\App\ClubUnio\Integrations\Payments\PaymentIdentityStore::class);
        $account = $store->bindAccount($scope, 'acct_fixture');
        $tx = $store->reserveTransaction($scope, $account['id'], ['reference' => 'invoice-1', 'amount_minor' => 12345, 'currency' => 'CHF']);
        DB::connection('clubunio')->table('clubora.integration_sandbox_checkouts')->insert(['tenant_id' => 1, 'connection_id' => 1, 'account_id' => $account['id'], 'payment_transaction_id' => $tx['id'], 'invoice_id' => 7, 'invoice_revision' => 1, 'purpose' => 'general_invoice', 'client_request_id' => 'request-1', 'reference' => 'invoice-1', 'amount_minor' => 12345, 'currency' => 'CHF', 'binding_encrypted' => 'fixture', 'callback_token_encrypted' => 'fixture', 'callback_token_hash' => str_repeat('a', 64), 'callback_expires_at' => now()->addHour(), 'creation_request_id' => 'fixture', 'state' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_status_requires_mobile_session_membership_and_exact_invoice_attempt_scope(): void
    {
        $this->sandbox();
        $url = $this->endpoint().'/1';
        $this->getJson($url)->assertUnauthorized();
        $this->withToken($this->token())->getJson('/api/mobile/v1/clubs/2/invoices/8/payment/1')->assertForbidden();
        $this->withToken($this->token())->getJson($this->endpoint().'/999')->assertNotFound();
        $this->withToken($this->token())->getJson($url)->assertOk()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.mode', 'sandbox')->assertJsonPath('data.checkout_url', null)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_events')->count());
        $this->assertSame('pending', DB::connection('clubunio')->table('clubora.integration_payment_transactions')->value('state'));
        Http::assertNothingSent();
    }

    public function test_saferpay_status_get_cannot_fabricate_a_completion_signal(): void
    {
        $this->sandbox();
        foreach (['integration_connections', 'integration_payment_accounts', 'integration_payment_transactions'] as $table) {
            DB::connection('clubunio')->table('clubora.'.$table)->update(['provider' => 'saferpay']);
        }
        $this->withToken($this->token())->getJson($this->endpoint().'/1')->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.integration_payment_events')->count());
        Http::assertNothingSent();
    }
}
