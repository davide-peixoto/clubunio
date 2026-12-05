<?php

namespace Tests\Feature;

use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{AccountSecurity, KeycloakMobileAssurance, KeycloakWebAssurance, RoleMfaPolicy};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RoleMfaPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'clubunio-role-mfa.enabled' => true, 'clubunio-security.enabled' => true,
            'clubunio-security.enroll_since' => '2000-01-01', 'clubunio-keycloak-backchannel.enabled' => false,
            'clubunio-verein-oidc.enabled' => true, 'clubunio-verein-oidc.invites_enabled' => true,
            'clubunio-verein-oidc.mobile_enabled' => true, 'clubunio-verein-oidc.mobile_mfa_acr' => 'synthetic-mfa',
            'clubunio-verein-oidc.web_mfa_acr' => 'synthetic-mfa', 'clubunio-platform-oidc.mfa_acr' => 'synthetic-mfa',
            'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts(id integer PRIMARY KEY, active integer, api_only integer, password text);
INSERT INTO clubora.accounts VALUES(1,1,0,'synthetic');
CREATE TABLE clubora.platform_admins(account_id integer,active integer);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.account_security(account_id integer,session_version text,totp_encrypted text);
CREATE TABLE clubora.account_passkeys(account_id integer);
CREATE TABLE clubora.keycloak_account_links(issuer text,subject text,account_id integer);
SQL);
    }

    private function actor(): Account
    {
        return Account::findOrFail(1);
    }

    public function test_store_review_exception_is_bound_to_dev_identity_and_single_demo_club(): void
    {
        $db=DB::connection('clubunio');
        $db->setDatabaseName('clubunio_dev');
        $db->statement('ALTER TABLE clubora.accounts ADD COLUMN username text');
        $db->statement('CREATE TABLE clubora.tenants(id integer,slug text)');
        $username='horizon.review.admin.apple@example.invalid';
        $db->table('clubora.accounts')->where('id',1)->update(['username'=>$username]);
        $db->table('clubora.tenants')->insert(['id'=>19490,'slug'=>'fc-horizon-demo']);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id'=>19490,'account_id'=>1,'role'=>'admin']);
        $db->table('clubora.keycloak_account_links')->insert(['account_id'=>1,'issuer'=>config('clubunio-verein-oidc.issuer'),'subject'=>'review-subject']);
        config(['app.url'=>'https://dev.clubunio.ch','clubunio-role-mfa.store_review_exceptions'=>[
            ['account_id'=>1,'username'=>$username,'subject'=>'review-subject']]]);
        $this->assertFalse(app(RoleMfaPolicy::class)->mandatory($this->actor()));
        $this->assertFalse(app(AccountSecurity::class)->requiresStrongLogin($this->actor()));
        $this->assertTrue(KeycloakWebAssurance::requiresMfa($this->actor(),true));
        foreach (['platform','other_club','subject','username','club_slug','issuer','disabled_config','stage','prod','other_db'] as $case) {
            $db->beginTransaction();
            config(['app.url'=>'https://dev.clubunio.ch','clubunio-role-mfa.store_review_exceptions'=>[
                ['account_id'=>1,'username'=>$username,'subject'=>'review-subject']]]);
            $db->setDatabaseName('clubunio_dev');
            match($case) {
                'platform'=>$db->table('clubora.platform_admins')->insert(['account_id'=>1,'active'=>true]),
                'other_club'=>$db->table('clubora.tenant_accounts')->insert(['account_id'=>1,'tenant_id'=>4,'role'=>'member']),
                'subject'=>$db->table('clubora.keycloak_account_links')->update(['subject'=>'different']),
                'username'=>$db->table('clubora.accounts')->update(['username'=>'someone@example.invalid']),
                'club_slug'=>$db->table('clubora.tenants')->update(['slug'=>'real-club']),
                'issuer'=>$db->table('clubora.keycloak_account_links')->update(['issuer'=>'https://other.invalid/realms/clubunio']),
                'disabled_config'=>config(['clubunio-role-mfa.store_review_exceptions'=>[]]),
                'stage'=>config(['app.url'=>'https://stage.clubunio.com']),
                'prod'=>config(['app.url'=>'https://app.clubunio.com']),
                'other_db'=>$db->setDatabaseName('clubunio_prod'),
            };
            $this->assertTrue(app(RoleMfaPolicy::class)->mandatory($this->actor()),$case);
            $db->rollBack();
        }
    }

    public static function roles(): array
    {
        return [['admin', true], ['office', true], ['technical_lead', true], ['trainer', false],
            ['member', false], ['profile', false], ['guardian', false]];
    }

    #[DataProvider('roles')]
    public function test_only_protected_roles_mandate_enrollment(string $role, bool $expected): void
    {
        DB::connection('clubunio')->table('clubora.tenant_accounts')->insert(['tenant_id' => 9, 'account_id' => 1, 'role' => $role]);
        $actor = $this->actor();
        $this->assertSame($expected, app(RoleMfaPolicy::class)->mandatory($actor));
        $this->assertSame($expected, app(AccountSecurity::class)->mustEnroll($actor));
        $this->assertSame($expected, app(AccountSecurity::class)->requiresStrongLogin($actor));
    }

    public function test_platform_admin_and_multiple_roles_cannot_use_weaker_membership(): void
    {
        $db = DB::connection('clubunio');
        $db->table('clubora.tenant_accounts')->insert([['tenant_id' => 1, 'account_id' => 1, 'role' => 'trainer'], ['tenant_id' => 2, 'account_id' => 1, 'role' => 'office']]);
        $this->assertTrue(app(RoleMfaPolicy::class)->mandatory($this->actor()));
        $db->table('clubora.tenant_accounts')->delete();
        $db->table('clubora.platform_admins')->insert(['account_id' => 1, 'active' => true]);
        $this->assertTrue(app(RoleMfaPolicy::class)->mandatory($this->actor()));
        $db->table('clubora.platform_admins')->update(['active' => false]);
        $this->assertFalse(app(RoleMfaPolicy::class)->mandatory($this->actor()));
    }

    public function test_voluntary_factor_is_never_removed_or_downgraded(): void
    {
        DB::connection('clubunio')->table('clubora.account_passkeys')->insert(['account_id' => 1]);
        $this->assertTrue(app(AccountSecurity::class)->configured($this->actor()));
        $this->assertFalse(app(AccountSecurity::class)->mustEnroll($this->actor()));
        $this->assertTrue(KeycloakWebAssurance::requiresMfa($this->actor()));
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.account_passkeys')->count());
    }

    public function test_effective_technical_lead_requires_active_current_assignment(): void
    {
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.technical_leads(tenant_id integer,team_season_id integer,member_id integer,active integer);
CREATE TABLE clubora.team_seasons(id integer,tenant_id integer,season_id integer,team_id integer,active integer);
CREATE TABLE clubora.teams(id integer,tenant_id integer,active integer);
CREATE TABLE clubora.seasons(id integer,tenant_id integer,starts_on text,ends_on text,active integer);
CREATE TABLE clubora.account_member_links(tenant_id integer,account_id integer,member_id integer,kind text,state text);
CREATE TABLE clubora.members(id integer,tenant_id integer,status_id integer,archived_at text,exit_date text);
CREATE TABLE clubora.member_statuses(id integer,tenant_id integer,ends_membership integer);
INSERT INTO clubora.tenant_accounts VALUES(9,1,'member');
INSERT INTO clubora.technical_leads VALUES(9,12,33,1);
INSERT INTO clubora.team_seasons VALUES(12,9,4,7,1);
INSERT INTO clubora.teams VALUES(7,9,1);
INSERT INTO clubora.seasons VALUES(4,9,'2000-01-01','2100-01-01',1);
INSERT INTO clubora.account_member_links VALUES(9,1,33,'self','approved');
INSERT INTO clubora.members VALUES(33,9,NULL,NULL,NULL);
SQL);
        $policy = app(RoleMfaPolicy::class);
        $this->assertTrue($policy->mandatory($this->actor()));
        $db->table('clubora.account_member_links')->update(['state' => 'revoked']);
        $this->assertFalse($policy->mandatory($this->actor()));
        $db->table('clubora.account_member_links')->update(['state' => 'approved']);
        $db->table('clubora.members')->update(['archived_at' => '2020-01-01']);
        $this->assertFalse($policy->mandatory($this->actor()));
        $db->table('clubora.members')->update(['archived_at' => null]);
        $db->table('clubora.seasons')->update(['ends_on' => '2001-01-01']);
        $this->assertFalse($policy->mandatory($this->actor()));
        $db->table('clubora.seasons')->update(['ends_on' => '2100-01-01']);
        $db->table('clubora.technical_leads')->update(['tenant_id' => 10]);
        $this->assertFalse($policy->mandatory($this->actor()));
    }

    public function test_freshness_platform_requirement_and_disabled_policy_are_not_relaxed(): void
    {
        $actor = $this->actor();
        $claims = (object) ['auth_time' => time() - 301, 'acr' => '1'];
        $this->assertFalse(KeycloakWebAssurance::acceptsClaims($actor, $claims));
        $claims->auth_time = time();
        $this->assertTrue(KeycloakWebAssurance::acceptsClaims($actor, $claims));
        $this->assertFalse(KeycloakWebAssurance::acceptsClaims($actor, $claims, true));
        config(['clubunio-role-mfa.enabled' => false]);
        $this->assertFalse(KeycloakWebAssurance::acceptsClaims($actor, $claims));
        $claims->acr = 'synthetic-mfa';
        $this->assertTrue(KeycloakWebAssurance::acceptsClaims($actor, $claims, true));
    }

    public function test_basic_session_and_mobile_stamp_are_invalid_after_promotion(): void
    {
        $db = DB::connection('clubunio');
        $issuer = config('clubunio-verein-oidc.issuer');
        $db->table('clubora.keycloak_account_links')->insert(['issuer' => $issuer, 'subject' => 'synthetic-subject', 'account_id' => 1]);
        $actor = $this->actor();
        $claims = (object) ['auth_time' => time(), 'iss' => $issuer, 'sub' => 'synthetic-subject', 'acr' => '1'];
        $proof = KeycloakWebAssurance::proof($actor, $claims);
        $mobile = app(KeycloakMobileAssurance::class)->stamp($actor, $claims);
        $this->assertSame(KeycloakWebAssurance::BASIC_LEVEL, $proof['level']);
        $this->assertTrue(KeycloakWebAssurance::acceptsSession($actor, $proof));
        $this->assertNotNull($mobile);
        $db->table('clubora.tenant_accounts')->insert(['tenant_id' => 2, 'account_id' => 1, 'role' => 'technical_lead']);
        $this->assertFalse(KeycloakWebAssurance::acceptsSession($actor, $proof));
        $this->assertNotSame($mobile, app(KeycloakMobileAssurance::class)->stamp($actor));
        $this->assertNull(app(KeycloakMobileAssurance::class)->stamp($actor, $claims));
        $claims->acr = 'synthetic-mfa';
        $this->assertTrue(KeycloakWebAssurance::acceptsSession($actor, KeycloakWebAssurance::proof($actor, $claims)));
        $this->assertNotNull(app(KeycloakMobileAssurance::class)->stamp($actor, $claims));
    }

    public function test_optional_initial_login_requests_no_mfa_claim_but_step_up_does(): void
    {
        config(['clubunio-web-sso.enabled' => true]);
        config(['clubunio-verein-oidc.origin' => 'https://role-mfa.test', 'clubunio-verein-oidc.client' => 'synthetic-client',
            'clubunio-verein-oidc.secret' => 'synthetic-secret', 'clubunio-verein-oidc.subjects' => ['synthetic-subject' => 1]]);
        $request = Request::create('https://role-mfa.test/vereinslogin/oidc');
        $request->setLaravelSession(app('session')->driver('array'));
        $request->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', '/vereinslogin/oidc', fn () => null))->name('clubunio.verein.oidc.start'));
        $controller = app(PlatformOidcController::class);
        $response = $controller->start($request);
        parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $params);
        $this->assertArrayNotHasKey('claims', $params);
        $this->assertArrayNotHasKey('max_age', $params);
        $this->assertSame('S256', $params['code_challenge_method']);
        $request->session()->put('clubunio.oidc.step_up', ['account_id' => 1, 'subject' => 'synthetic-subject', 'expires' => time() + 60]);
        $response = $controller->start($request);
        parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $params);
        $this->assertSame('300', $params['max_age']);
        $this->assertTrue($request->session()->get('clubunio.oidc.pending.fresh_authentication'));
        $this->assertArrayNotHasKey('prompt', $params);
        $this->assertSame(['synthetic-mfa'], json_decode($params['claims'], true)['id_token']['acr']['values']);
        $this->assertFalse($request->session()->has('clubunio.oidc.step_up'));
        // Mobile step-up reuses the first factor; legacy non-SSO still forces it.
        foreach ([true, false] as $sso) {
            config(['clubunio-web-sso.enabled' => $sso]);
            $request->session()->put('clubunio.oidc.step_up', ['account_id' => 1, 'subject' => 'synthetic-subject',
                'pair' => $sso ? ['pair' => 'synthetic-pair'] : null, 'expires' => time() + 60]);
            $response = $controller->start($request);
            parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $params);
            $this->assertSame($sso ? '300' : '0', $params['max_age']);
            if ($sso) $this->assertArrayNotHasKey('prompt', $params);
        }
        config(['clubunio-web-sso.enabled' => true]);
        foreach ([false, true] as $force) {
            $response = $controller->start($request, ['pair' => 'synthetic-pair', 'native' => true], $force);
            parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $params);
            $this->assertSame('0', $params['max_age']);
            $this->assertSame('login', $params['prompt']);
            $this->assertTrue($request->session()->get('clubunio.oidc.pending.pair.native'));
        }

    }

    public function test_callback_step_up_is_bound_to_same_actor_and_subject(): void
    {
        config(['clubunio-verein-oidc.origin' => 'https://role-mfa.test', 'clubunio-verein-oidc.client' => 'synthetic-client',
            'clubunio-verein-oidc.secret' => 'synthetic-secret', 'clubunio-verein-oidc.subjects' => ['synthetic-subject' => 1, 'other-subject' => 1]]);
        DB::connection('clubunio')->table('clubora.tenant_accounts')->insert(['tenant_id' => 2, 'account_id' => 1, 'role' => 'office']);
        $exchange = new class {
            public string $subject = 'synthetic-subject';
            public string $level = '1';
            public function verify(...$args): \stdClass
            {
                return (object) ['sub' => $this->subject, 'acr' => $this->level, 'auth_time' => time(), 'exp' => time() + 300,
                    'iss' => config('clubunio-verein-oidc.issuer')];
            }
        };
        app()->instance(\App\ClubUnio\Services\KeycloakCodeExchange::class, $exchange);
        $request = Request::create('https://role-mfa.test/vereinslogin/oidc/callback?state=synthetic-state&code=synthetic-code');
        $session = app('session')->driver('array');
        $request->setLaravelSession($session);
        $request->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', '/vereinslogin/oidc/callback', fn () => null))->name('clubunio.verein.oidc.callback'));
        $session->put('clubunio.oidc.pending', ['state' => 'synthetic-state', 'expires' => time() + 60,
            'verifier' => 'synthetic', 'nonce' => 'synthetic', 'callback' => 'https://role-mfa.test/vereinslogin/oidc/callback', 'client' => 'synthetic-client']);
        $controller = app(PlatformOidcController::class);
        $response = $controller->callback($request, app(\App\ClubUnio\Services\PlatformAdministrationService::class));
        $this->assertSame(302, $response->getStatusCode());
        parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);
        $this->assertSame(['synthetic-mfa'], json_decode($query['claims'], true)['id_token']['acr']['values']);
        $this->assertSame(1, $session->get('clubunio.oidc.pending.step_up.account_id'));
        $this->assertSame('synthetic-subject', $session->get('clubunio.oidc.pending.step_up.subject'));
        $exchange->level = 'synthetic-mfa';
        $exchange->subject = 'other-subject';
        $session->put('clubunio.oidc.pending.state', 'synthetic-state');
        try {
            $controller->callback($request, app(\App\ClubUnio\Services\PlatformAdministrationService::class));
            $this->fail('A different identity must not finish the step-up.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }
}
