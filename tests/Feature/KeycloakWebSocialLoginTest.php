<?php

namespace Tests\Feature;

use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\{KeycloakCodeExchange, KeycloakMobileAssurance, KeycloakWebAssurance, KeycloakWebSocialLogin, PlatformAdministrationService};
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class KeycloakWebSocialLoginTest extends TestCase
{
    private const ISSUER = 'https://identity.test/realms/clubunio';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'app.key' => 'base64:'.base64_encode(random_bytes(32)), 'session.driver' => 'array',
            'clubunio-web-sso.enabled' => true, 'clubunio-web-sso.social_login_enabled' => true,
            'clubunio-web-sso.social_login_clients' => ['platform-test', 'club-test'],
            'clubunio-verein-oidc.issuer' => self::ISSUER, 'clubunio-verein-oidc.enabled' => true,
            'clubunio-verein-oidc.mobile_enabled' => true, 'clubunio-verein-oidc.mobile_mfa_acr' => 'qa-mfa',
            'clubunio-verein-oidc.web_mfa_acr' => 'qa-mfa',
            'clubunio-platform-oidc.enabled' => true, 'clubunio-platform-oidc.mfa_acr' => 'qa-mfa',
            'clubunio-platform-oidc.issuer' => self::ISSUER, 'clubunio-platform-oidc.client' => 'platform-test',
            'clubunio-platform-oidc.origin' => 'https://app.test', 'clubunio-platform-oidc.secret' => 'synthetic',
            'clubunio-platform-oidc.subjects' => ['own-subject' => 1],
            'clubunio-security.enabled' => true, 'clubunio-role-mfa.enabled' => true,
            'clubunio-keycloak-backchannel.enabled' => false, 'clubunio-keycloak-backchannel.state_enforced' => true]);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts(id integer PRIMARY KEY, active integer, api_only integer, password text);
INSERT INTO clubora.accounts VALUES(1,1,0,'synthetic');
CREATE TABLE clubora.platform_admins(account_id integer,active integer);
INSERT INTO clubora.platform_admins VALUES(1,1);
CREATE TABLE clubora.tenant_accounts(tenant_id integer,account_id integer,role text);
CREATE TABLE clubora.account_security(account_id integer,session_version text,totp_encrypted text);
CREATE TABLE clubora.account_passkeys(account_id integer);
CREATE TABLE clubora.keycloak_logout_watermarks(account_id integer,cutoff integer);
SQL);
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function claims(array $overrides = []): \stdClass
    {
        return (object) ($overrides + ['iss' => self::ISSUER, 'aud' => 'platform-test', 'sub' => 'own-subject',
            'auth_time' => time(), 'iat' => time(), 'exp' => time() + 300, 'acr' => '0',
            KeycloakWebSocialLogin::CLAIM => 'microsoft']);
    }

    private function denied(callable $action): void
    {
        try { $action(); $this->fail('Rejected login must not succeed'); }
        catch (HttpExceptionInterface $error) { $this->assertSame(403, $error->getStatusCode()); }
    }

    public function test_only_explicitly_enabled_social_providers_and_web_clients_qualify(): void
    {
        foreach (['microsoft', 'google', 'facebook'] as $provider) {
            foreach (['platform-test', 'club-test'] as $client) {
                $this->assertTrue(KeycloakWebSocialLogin::accepts($this->claims([
                    'aud' => $client, KeycloakWebSocialLogin::CLAIM => $provider])));
            }
        }
        foreach ([[KeycloakWebSocialLogin::CLAIM => null], [KeycloakWebSocialLogin::CLAIM => ['microsoft']],
            [KeycloakWebSocialLogin::CLAIM => 'password'], [KeycloakWebSocialLogin::CLAIM => 'Microsoft'],
            ['identity_provider' => 'microsoft', KeycloakWebSocialLogin::CLAIM => null],
            ['iss' => 'https://attacker.test'], ['aud' => 'mobile-test'], ['azp' => 'other-client'],
            ['aud' => ['platform-test', 'club-test']], ['auth_time' => time() - 36001],
            ['auth_time' => (string) time()], ['auth_time' => time() + 60]] as $invalid) {
            $this->assertFalse(KeycloakWebSocialLogin::accepts($this->claims($invalid)));
        }
        config(['clubunio-web-sso.social_login_enabled' => false]);
        $this->assertFalse(KeycloakWebSocialLogin::accepts($this->claims()));
    }

    public function test_social_proof_is_distinct_from_mfa_and_revocable_without_touching_roles(): void
    {
        $actor = Account::findOrFail(1);
        $claims = $this->claims();
        $this->assertTrue(KeycloakWebAssurance::requiresMfa($actor, true));
        $this->assertFalse(KeycloakMobileAssurance::accepts($claims, 'qa-mfa', time()));
        $proof = KeycloakWebAssurance::proof($actor, $claims, true);
        $this->assertSame(KeycloakWebSocialLogin::LEVEL, $proof['level']);
        $this->assertSame('microsoft', $proof['social']['provider']);
        $this->assertTrue(KeycloakWebAssurance::acceptsSession($actor, $proof, true));
        $this->assertFalse(KeycloakWebAssurance::acceptsSession($actor, array_replace($proof, ['social' => null]), true));
        config(['clubunio-web-sso.social_login_enabled' => false]);
        $this->assertFalse(KeycloakWebAssurance::acceptsSession($actor, $proof, true));
        $this->denied(fn () => KeycloakWebAssurance::proof($actor, $claims, true));
        $this->assertSame(1, DB::connection('clubunio')->table('clubora.platform_admins')->count());
    }

    public function test_password_logins_keep_the_existing_mfa_requirement(): void
    {
        $actor = Account::findOrFail(1);
        $claims = $this->claims([KeycloakWebSocialLogin::CLAIM => null]);
        $this->denied(fn () => KeycloakWebAssurance::proof($actor, $claims, true));
        $claims->acr = 'qa-mfa';
        $this->assertSame('qa-mfa', KeycloakWebAssurance::proof($actor, $claims, true)['level']);
    }

    private function platformCallback(\stdClass $claims): array
    {
        $this->app->instance(KeycloakCodeExchange::class, new class($claims) {
            public function __construct(private \stdClass $claims) {}
            public function verify(...$args) { return $this->claims; }
        });
        $session = app('session')->driver('array');
        $session->put('platform.oidc.pending', ['state' => 'synthetic', 'expires' => time() + 60,
            'verifier' => 'synthetic', 'nonce' => 'synthetic', 'fresh_authentication' => false,
            'callback' => 'https://app.test/platform/oidc/callback', 'client' => 'platform-test']);
        $request = Request::create('https://app.test/platform/oidc/callback?state=synthetic&code=synthetic');
        $request->setRouteResolver(fn () => (new Route('GET', '/', fn () => null))->name('clubunio.platform.oidc.callback'));
        $request->setLaravelSession($session);
        return [app(PlatformOidcController::class)->callback($request, app(PlatformAdministrationService::class)), $session];
    }

    public function test_platform_callback_accepts_social_but_never_unknown_inactive_or_unprivileged_accounts(): void
    {
        [$response, $session] = $this->platformCallback($this->claims());
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(KeycloakWebSocialLogin::LEVEL, $session->get('platform.oidc.assurance.level'));
        $this->assertFalse($session->has('clubunio.oidc.assurance'));
        $this->denied(fn () => $this->platformCallback($this->claims(['sub' => 'unlinked'])));
        foreach (['active' => 0, 'api_only' => 1] as $field => $value) {
            DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update([$field => $value]);
            $this->denied(fn () => $this->platformCallback($this->claims()));
            DB::connection('clubunio')->table('clubora.accounts')->where('id', 1)->update([$field => $field === 'active' ? 1 : 0]);
        }
        DB::connection('clubunio')->table('clubora.platform_admins')->update(['active' => 0]);
        $this->denied(fn () => $this->platformCallback($this->claims()));
    }

    public function test_logout_watermark_still_rejects_social_authentication(): void
    {
        DB::connection('clubunio')->table('clubora.keycloak_logout_watermarks')->insert(['account_id' => 1, 'cutoff' => time()]);
        $this->denied(fn () => KeycloakWebAssurance::proof(Account::findOrFail(1), $this->claims(), true));
    }
}
