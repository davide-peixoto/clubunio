<?php

namespace Tests\Feature;

use App\ClubUnio\Services\InvoiceTaxService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MobileInvoicePaymentEndpointTest extends TestCase
{
    private string $session = '11111111-1111-4111-8111-111111111111';

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = str_repeat('a', 64);
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.default' => 'array', 'clubunio-mobile.enabled' => true,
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

    public function test_actual_mobile_session_authorizes_pending_simulation_without_mutation(): void
    {
        $before = DB::connection('clubunio')->table('clubora.invoices')->get()->toJson();
        $one = $this->withToken($this->token())->postJson($this->endpoint())->assertOk()
            ->assertJsonPath('data.mode', 'simulation')->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount_minor', 12345)->assertJsonPath('data.checkout_url', null)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson($this->endpoint())->assertOk()->assertJsonPath('data.reference', $one->json('data.reference'));
        $this->assertSame($before, DB::connection('clubunio')->table('clubora.invoices')->get()->toJson());
        Http::assertNothingSent();
    }

    public function test_foreign_invoice_is_not_found_and_body_cannot_choose_amount_or_provider(): void
    {
        $this->withToken($this->token())->postJson($this->endpoint(8))->assertNotFound();
        foreach (['amount', 'amount_minor', 'tenant_id', 'connection_id', 'provider', 'purpose', 'capability', 'policy_id', 'policy_revision', 'source_type', 'source_id'] as $field) {
            $this->postJson($this->endpoint(), [$field => 'forbidden'])->assertUnprocessable();
        }
        Http::assertNothingSent();
    }

    public function test_revoked_session_and_revoked_membership_stop_before_checkout(): void
    {
        $this->withToken($this->token())->postJson($this->endpoint())->assertOk();
        DB::connection('clubunio')->table('clubora.tenant_accounts')->delete();
        $this->postJson($this->endpoint())->assertForbidden();
        DB::connection('clubunio')->table('clubora.mobile_sessions')->update(['revoked_at' => now()]);
        $this->postJson($this->endpoint())->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_missing_token_and_other_tenant_membership_are_rejected(): void
    {
        $this->postJson($this->endpoint())->assertUnauthorized();
        $this->withToken($this->token())->postJson('/api/mobile/v1/clubs/2/invoices/8/payment')->assertForbidden();
    }

    public function test_disabling_purpose_stops_authenticated_post_without_new_attempt(): void
    {
        $this->withToken($this->token())->postJson($this->endpoint())->assertOk();
        DB::connection('clubunio')->table('clubora.integration_payment_policies')->update(['online_mode' => 'disabled', 'revision' => 2, 'connection_id' => null]);
        $this->postJson($this->endpoint())->assertStatus(409);
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_attempts')->count());
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.integration_payment_attempt_routes')->count());
        Http::assertNothingSent();
    }
}
