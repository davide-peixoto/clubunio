<?php

namespace Tests\Feature;

use App\ClubUnio\Http\{KeycloakMobilePairingController, PlatformOidcController, RegistrationApplicantController, RequireStrongWebSession};
use App\ClubUnio\Mobile\{MobileController, MobileIdentityChallenges, MobileLanguages, MobileMiddleware, MobilePushReady, MobileSessions};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{BackofficeReadContext, KeycloakCodeExchange, KeycloakWebAssurance, MemberAccessService, ParentAccessService, PlatformAdministrationService, RegistrationApplicantService, TenantDomainService, VereinOidcDomain};
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\{Auth, DB, Http};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class RegistrationApplicantOidcIntegrationTest extends TestCase
{
    private const ORIGIN = 'https://applicant.test';
    private const ISSUER = 'https://identity.test/realms/applicant';
    private object $applicants;
    private object $exchange;
    private object $domains;
    private object $parentAccess;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'cache.default' => 'array',
            'database.connections.clubunio' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'session.driver' => 'array', 'clubunio-mobile.enabled' => true,
            'clubunio-mobile.bootstrap.enabled' => false, 'clubunio-mobile.public_identity.enabled' => false,
            'clubunio-mobile.public_identity.membership_account_enabled' => false,
            'clubunio-security.enabled' => true, 'clubunio-security.enroll_since' => null,
            'clubunio-security.origin' => self::ORIGIN, 'clubunio-role-mfa.enabled' => false,
            'clubunio-web-sso.enabled' => false, 'clubunio-keycloak-backchannel.enabled' => false,
            'clubunio-keycloak-backchannel.state_enforced' => false,
            'clubunio-verein-oidc.enabled' => true, 'clubunio-verein-oidc.only' => true,
            'clubunio-verein-oidc.origin' => self::ORIGIN, 'clubunio-verein-oidc.issuer' => self::ISSUER,
            'clubunio-verein-oidc.client' => 'synthetic', 'clubunio-verein-oidc.secret' => 'synthetic',
            'clubunio-verein-oidc.subjects' => [], 'clubunio-verein-oidc.invites_enabled' => false,
            'clubunio-verein-oidc.mobile_enabled' => true, 'clubunio-verein-oidc.web_mfa_acr' => 'synthetic-mfa',
            'clubunio-verein-oidc.mobile_mfa_acr' => 'synthetic-mfa']);
        DB::purge('clubunio');
        $db = DB::connection('clubunio');
        $db->statement("ATTACH DATABASE ':memory:' AS clubora");
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.accounts(id integer PRIMARY KEY, username text, display_name text, password text, active integer, api_only integer);
INSERT INTO clubora.accounts VALUES(1,'parent@example.test','Synthetic parent','synthetic-hash',1,0);
CREATE TABLE clubora.tenants(id integer PRIMARY KEY, slug text, name text);
INSERT INTO clubora.tenants VALUES(3,'own-club','Synthetic club'),(4,'other-club','Other club');
CREATE TABLE clubora.tenant_accounts(tenant_id integer, account_id integer, role text, portal_enabled integer);
CREATE TABLE clubora.account_security(account_id integer PRIMARY KEY, session_version text, totp_encrypted text);
CREATE TABLE clubora.account_passkeys(account_id integer);
CREATE TABLE clubora.account_security_pairs(id text PRIMARY KEY, proof_hash text, confirmation_hash text, account_id integer, expires_at text, consumed_at text, session_stamp text);
CREATE TABLE clubora.keycloak_account_links(issuer text, subject text, account_id integer);
CREATE TABLE clubora.keycloak_logout_watermarks(account_id integer PRIMARY KEY, cutoff integer);
CREATE TABLE clubora.mobile_sessions(id text PRIMARY KEY, account_id integer, token_hash text, device_name text, expires_at text, created_at text, revoked_at text, security_stamp text);
SQL);
        $db->setQueryGrammar(new class($db) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function wrap($value, $prefixAlias = false) {
                if ($value === 'clubora.tenants.*') return '"tenants".*';
                return parent::wrap($value, $prefixAlias);
            }
        });
        $this->applicants = new class extends RegistrationApplicantService {
            public array $rows = [['tenant_id' => 3, 'club' => 'Synthetic club', 'applicant' => 'Synthetic child', 'status' => 'Submitted', 'submitted_at' => null]];
            public array $activations = [];
            public bool $delivered = false;
            public function isApplicantOnly($actor): bool { return !$actor->tenants()->exists(); }
            public function applications(Account $actor, ?Tenant $bound = null): array {
                $fresh = $actor->fresh();
                return $fresh?->active && !$fresh->api_only && (int) $actor->id === 1
                    ? array_values(array_filter($this->rows, fn ($row) => !$bound || $row['tenant_id'] === (int) $bound->id)) : [];
            }
            public function activate(object $claims, ?Tenant $bound = null): ?int {
                $this->activations[] = $bound?->id;
                if (!$this->delivered || $claims->iss !== 'https://identity.test/realms/applicant'
                    || $claims->sub !== 'applicant-subject' || ($claims->email_verified ?? false) !== true
                    || ($bound && (int) $bound->id !== 3)) return null;
                DB::connection('clubunio')->table('clubora.keycloak_account_links')->insert([
                    'issuer' => $claims->iss, 'subject' => $claims->sub, 'account_id' => 1,
                ]);
                return 1;
            }
        };
        $this->app->instance(RegistrationApplicantService::class, $this->applicants);
        $this->exchange = new class {
            public object $claims;
            public function verify(...$args) { return $this->claims; }
        };
        $this->exchange->claims = (object) ['iss' => self::ISSUER, 'sub' => 'applicant-subject', 'email' => 'parent@example.test',
            'email_verified' => true, 'iat' => time(), 'auth_time' => time(), 'exp' => time() + 300, 'acr' => 'synthetic-mfa'];
        $this->app->instance(KeycloakCodeExchange::class, $this->exchange);
        $this->domains = new class {
            public ?Tenant $tenant = null;
            public string $origin = 'https://applicant.test';
            public function configuration($request) { return $this->tenant ? ['tenant' => $this->tenant, 'origin' => $this->origin] : null; }
            public function resolve($request) { return $this->tenant; }
            public function brand() { return null; }
        };
        $this->app->instance(VereinOidcDomain::class, $this->domains);
        $this->app->instance(TenantDomainService::class, $this->domains);
        $this->app->instance(BackofficeReadContext::class, new class {
            public function tenantsFor($actor) { return collect(); }
        });
        $this->parentAccess = new class {
            public int $calls = 0;
            public function verifiedLogin(...$args) { $this->calls++; }
        };
        $this->app->instance(ParentAccessService::class, $this->parentAccess);
        $this->mock(MemberAccessService::class)->shouldReceive('canEnter')->andReturn(false);
        $this->app->instance(MobileLanguages::class, new class {
            public function forAccount($actor) { return ['language' => 'en', 'language_policy' => [], 'language_fallback' => null]; }
        });
        $this->app->instance(MobilePushReady::class, new class {
            public function available($request) { return false; }
        });
    }

    protected function tearDown(): void
    {
        DB::purge('clubunio');
        parent::tearDown();
    }

    private function link(): void
    {
        DB::connection('clubunio')->table('clubora.keycloak_account_links')->insert([
            'issuer' => self::ISSUER, 'subject' => 'applicant-subject', 'account_id' => 1,
        ]);
    }

    private function finishLogin(?array $pair = null, ?array $pending = null): array
    {
        $session = $this->app['session']->driver('array');
        $pending ??= ['state' => 'synthetic-state', 'expires' => time() + 60, 'verifier' => 'synthetic', 'nonce' => 'synthetic',
            'callback' => self::ORIGIN.'/vereinslogin/oidc/callback', 'client' => 'synthetic', 'pair' => $pair];
        $session->put('clubunio.oidc.pending', $pending);
        $request = Request::create(self::ORIGIN.'/vereinslogin/oidc/callback?'.http_build_query([
            'state' => $pending['state'], 'code' => 'synthetic-code',
        ]));
        $request->setRouteResolver(fn () => (new Route('GET', '/', fn () => null))->name('clubunio.verein.oidc.callback'));
        $request->setLaravelSession($session);
        return [app(PlatformOidcController::class)->callback($request, app(PlatformAdministrationService::class)), $session];
    }

    private function pairRequest(array $payload): Request
    {
        return Request::create(self::ORIGIN.'/api/mobile/v1/session/security/redeem', 'POST',
            server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload));
    }

    private function nativePair(string $proof): array
    {
        return app(KeycloakMobilePairingController::class)->pair($this->pairRequest([
            'proof_hash' => hash('sha256', $proof), 'native' => true,
        ]), 'begin')->getData(true)['data'] + ['native' => true];
    }

    private function denied(callable $action, int $status = 403): void
    {
        try { $action(); $this->fail('Applicant authorization must fail closed.'); }
        catch (HttpExceptionInterface $error) { $this->assertSame($status, $error->getStatusCode()); }
    }

    public function test_oidc_only_applicant_can_pair_redeem_and_track_without_any_member_association(): void
    {
        $this->link();
        $this->domains->tenant = Tenant::findOrFail(3);
        $proof = bin2hex(random_bytes(32));
        $pair = $this->nativePair($proof);
        [$response] = $this->finishLogin($pair);
        parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);
        $result = app(KeycloakMobilePairingController::class)->pair($this->pairRequest([
            'pair' => $pair['pair'], 'proof' => $proof, 'return_secret' => $query['return_secret'],
        ]), 'redeem')->getData(true)['data'];
        $this->assertSame([], $result['tenants']);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.tenant_accounts')->count());
        $this->assertSame(0, $this->parentAccess->calls);
        $this->assertSame([], $this->applicants->activations);
        $request = Request::create(self::ORIGIN.'/api/mobile/v1/context');
        $request->headers->set('Authorization', 'Bearer '.$result['token']);
        $response = app(MobileMiddleware::class)->handle($request, fn ($r) => app(MobileController::class)->context($r));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Synthetic child', $response->getData(true)['data']['membership_applications'][0]['applicant']);
        $this->assertSame([], $response->getData(true)['data']['tenants']);
        foreach (['bootstrap', 'modules', 'registrations', 'members', 'documents', 'chats'] as $path) {
            $clubRequest = Request::create(self::ORIGIN.'/api/mobile/v1/clubs/3/'.$path);
            $route = new Route('GET', 'api/mobile/v1/clubs/{tenant}/'.$path, fn () => null);
            $route->bind($clubRequest);
            $clubRequest->setRouteResolver(fn () => $route);
            $clubRequest->headers->set('Authorization', 'Bearer '.$result['token']);
            $denied = app(MobileMiddleware::class)->handle($clubRequest, function () { $this->fail('Club endpoint reached.'); });
            $this->assertSame(403, $denied->getStatusCode(), $path);
        }
    }

    public function test_first_link_restarts_mobile_authentication_and_preserves_original_pair(): void
    {
        $this->applicants->delivered = true;
        $pair = $this->nativePair(bin2hex(random_bytes(32)));
        [$response, $session] = $this->finishLogin($pair);
        $this->assertStringContainsString('/protocol/openid-connect/auth?', $response->getTargetUrl());
        $this->assertSame($pair, $session->get('clubunio.oidc.pending.pair'));
        $this->assertTrue($session->get('clubunio.oidc.pending.fresh_authentication'));
        $this->assertNull(DB::connection('clubunio')->table('clubora.account_security_pairs')->value('account_id'));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.mobile_sessions')->count());
        $this->assertFalse($session->has('portal.oidc.assurance'));
        [$second] = $this->finishLogin(pending: $session->get('clubunio.oidc.pending'));
        $this->assertStringStartsWith('clubunio-auth://signin?', $second->getTargetUrl());
        $this->assertSame([null], $this->applicants->activations);
    }

    public function test_invited_member_can_link_and_finish_first_native_login_only_for_their_club(): void
    {
        config(['clubunio-verein-oidc.invites_enabled' => true,
            'clubunio-keycloak-migration.enabled' => true, 'clubunio-keycloak-migration.client' => 'synthetic',
            'clubunio-keycloak-migration.secret' => 'synthetic']);
        $db = DB::connection('clubunio');
        $db->unprepared(<<<'SQL'
CREATE TABLE clubora.platform_admins(account_id integer, active integer);
CREATE TABLE clubora.keycloak_migrations(account_id integer, issuer text, subject text, email text, invited_at text, activated_at text);
INSERT INTO clubora.tenant_accounts VALUES(3,1,'member',1);
SQL);
        $migration = $db->table('clubora.keycloak_migrations');
        $migration->insert(['account_id' => 1, 'issuer' => self::ISSUER, 'subject' => 'applicant-subject',
            'email' => 'parent@example.test', 'invited_at' => now()]);
        $this->mock(MemberAccessService::class)->shouldReceive('canEnter')
            ->andReturnUsing(fn ($account, $tenant) => (int) $account->id === 1 && (int) $tenant->id === 3);
        $this->domains->tenant = Tenant::findOrFail(4);
        $pair = $this->nativePair(bin2hex(random_bytes(32)));

        $this->denied(fn () => $this->finishLogin($pair));
        $this->assertNull($migration->value('activated_at'));
        $this->assertSame(0, $db->table('clubora.keycloak_account_links')->count());

        $this->domains->tenant = Tenant::findOrFail(3);
        [$response, $session] = $this->finishLogin($pair);
        $this->assertStringContainsString('/protocol/openid-connect/auth?', $response->getTargetUrl());
        $this->assertSame($pair, $session->get('clubunio.oidc.pending.pair'));
        $this->assertTrue($session->get('clubunio.oidc.pending.fresh_authentication'));
        $this->assertNotNull($migration->value('activated_at'));
        $this->assertSame(1, $db->table('clubora.keycloak_account_links')->count());
        $this->assertNull($db->table('clubora.account_security_pairs')->value('account_id'));

        [$second] = $this->finishLogin(pending: $session->get('clubunio.oidc.pending'));
        $this->assertStringStartsWith('clubunio-auth://signin?', $second->getTargetUrl());
    }

    public function test_linking_claims_cannot_survive_a_logout_before_the_second_mobile_callback(): void
    {
        $this->applicants->delivered = true;
        $pair = $this->nativePair(bin2hex(random_bytes(32)));
        [, $session] = $this->finishLogin($pair);
        config(['clubunio-keycloak-backchannel.state_enforced' => true]);
        DB::connection('clubunio')->table('clubora.keycloak_logout_watermarks')->insert(['account_id' => 1, 'cutoff' => time()]);
        $this->denied(fn () => $this->finishLogin(pending: $session->get('clubunio.oidc.pending')));
        $this->assertNull(DB::connection('clubunio')->table('clubora.account_security_pairs')->value('account_id'));
    }

    public function test_first_web_link_forces_fresh_authentication_even_when_web_sso_is_enabled(): void
    {
        config(['clubunio-web-sso.enabled' => true]);
        $this->applicants->delivered = true;
        [$response, $session] = $this->finishLogin();
        parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);
        $this->assertSame('login', $query['prompt']);
        $this->assertSame('0', $query['max_age']);
        $this->assertTrue($session->get('clubunio.oidc.pending.fresh_authentication'));
        $this->assertFalse($session->has('portal.oidc.assurance'));
        $this->assertFalse($session->has('clubunio.oidc.assurance'));
    }

    public function test_activation_receives_the_bound_club_and_does_not_bypass_email_proof(): void
    {
        $this->applicants->delivered = true;
        $this->domains->tenant = Tenant::findOrFail(4);
        $this->denied(fn () => $this->finishLogin($this->nativePair(bin2hex(random_bytes(32)))));
        $this->domains->tenant = Tenant::findOrFail(3);
        $this->exchange->claims->email_verified = false;
        $this->denied(fn () => $this->finishLogin($this->nativePair(bin2hex(random_bytes(32)))));
        $this->assertSame([4, 3], $this->applicants->activations);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.keycloak_account_links')->count());
    }

    public function test_wrong_bound_club_and_missing_grant_cannot_complete_pairing(): void
    {
        $this->link();
        $this->domains->tenant = Tenant::findOrFail(4);
        $this->denied(fn () => $this->finishLogin($this->nativePair(bin2hex(random_bytes(32)))));
        $this->domains->tenant = null;
        $this->applicants->rows = [];
        $this->denied(fn () => $this->finishLogin($this->nativePair(bin2hex(random_bytes(32)))));
    }

    public function test_unknown_identity_is_not_adopted_and_inactive_accounts_remain_denied(): void
    {
        $this->denied(fn () => $this->finishLogin($this->nativePair(bin2hex(random_bytes(32)))));
        $this->assertSame([null], $this->applicants->activations);
        $this->link();
        foreach (['active' => 0, 'api_only' => 1] as $field => $value) {
            DB::connection('clubunio')->table('clubora.accounts')->update(['active' => 1, 'api_only' => 0, $field => $value]);
            $this->denied(fn () => $this->finishLogin($this->nativePair(bin2hex(random_bytes(32)))));
        }
    }

    public function test_applicant_grants_do_not_bypass_mobile_switch_or_fresh_authentication(): void
    {
        $this->link();
        $pair = $this->nativePair(bin2hex(random_bytes(32)));
        config(['clubunio-verein-oidc.mobile_enabled' => false]);
        $this->denied(fn () => $this->finishLogin($pair), 503);
        config(['clubunio-verein-oidc.mobile_enabled' => true]);
        $this->exchange->claims->auth_time = time() - 301;
        $this->denied(fn () => $this->finishLogin($pair));
        $this->exchange->claims->auth_time = time();
        $this->exchange->claims->acr = 'wrong-level';
        $this->denied(fn () => $this->finishLogin($pair));
    }

    public function test_web_applicant_receives_only_the_separate_status_session_even_on_bound_domain(): void
    {
        $this->link();
        $this->domains->tenant = Tenant::findOrFail(3);
        if (!$this->app['router']->getRoutes()->getByName('clubunio.applicant.status')) {
            $this->app['router']->get('/synthetic-applicant-status', fn () => null)->name('clubunio.applicant.status');
            $this->app['router']->getRoutes()->refreshNameLookups();
        }
        Auth::shouldReceive('guard')->once()->with('portal')->andReturn(new class {
            public function login($actor) { if ((int) $actor->id !== 1) throw new \LogicException('Wrong actor'); }
        });
        [$response, $session] = $this->finishLogin();
        $this->assertSame(route('clubunio.applicant.status'), $response->getTargetUrl());
        $this->assertSame(1, $session->get('portal.oidc.assurance.id'));
        $this->assertSame('applicant-subject', $session->get('portal.oidc.subject'));
        $this->assertFalse($session->has('clubunio.oidc.assurance'));
        $this->assertFalse($session->has('platform.oidc.assurance'));
        $this->assertSame(0, $this->parentAccess->calls);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.tenant_accounts')->count());
    }

    public function test_social_club_login_keeps_the_custom_domain_and_status_only_access_without_otp(): void
    {
        $this->link();
        $this->domains->tenant = Tenant::findOrFail(3);
        config(['clubunio-web-sso.social_login_enabled' => true, 'clubunio-web-sso.social_login_clients' => ['synthetic']]);
        $this->exchange->claims->acr = '0';
        $this->exchange->claims->aud = 'synthetic';
        $this->exchange->claims->{\App\ClubUnio\Services\KeycloakWebSocialLogin::CLAIM} = 'google';
        if (!$this->app['router']->getRoutes()->getByName('clubunio.applicant.status')) {
            $this->app['router']->get('/synthetic-applicant-status', fn () => null)->name('clubunio.applicant.status');
            $this->app['router']->getRoutes()->refreshNameLookups();
        }
        Auth::shouldReceive('guard')->once()->with('portal')->andReturn(new class {
            public function login($actor) { if ((int) $actor->id !== 1) throw new \LogicException('Wrong actor'); }
        });
        [$response, $session] = $this->finishLogin();
        $this->assertSame(route('clubunio.applicant.status'), $response->getTargetUrl());
        $this->assertSame(\App\ClubUnio\Services\KeycloakWebSocialLogin::LEVEL, $session->get('portal.oidc.assurance.level'));
        $this->assertFalse($session->has('platform.oidc.assurance'));
        $this->assertFalse($session->has('clubunio.oidc.step_up'));
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.tenant_accounts')->count());
        $this->denied(fn () => $this->finishLogin($this->nativePair(bin2hex(random_bytes(32)))));
    }

    public function test_revoked_grant_does_not_become_ordinary_web_portal_access(): void
    {
        $this->link();
        $this->applicants->rows = [];
        $this->domains->tenant = Tenant::findOrFail(3);
        $this->denied(fn () => $this->finishLogin());
        $this->assertFalse($this->app['session']->driver('array')->has('portal.oidc.assurance'));
    }

    public function test_existing_member_with_tracking_grants_keeps_the_normal_portal_destination(): void
    {
        $this->link();
        config(['clubunio-verein-oidc.invites_enabled' => true]);
        DB::connection('clubunio')->table('clubora.tenant_accounts')->insert([
            'tenant_id' => 3, 'account_id' => 1, 'role' => 'member', 'portal_enabled' => true,
        ]);
        $this->mock(MemberAccessService::class)->shouldReceive('canEnter')->andReturn(true);
        $this->domains->tenant = Tenant::findOrFail(3);
        Auth::shouldReceive('guard')->once()->with('portal')->andReturn(new class {
            public function login($actor) {}
        });
        [$response] = $this->finishLogin();
        $this->assertSame(route('clubunio.portal.members', ['tenant' => 'own-club']), $response->getTargetUrl());
        $this->assertSame(1, $this->parentAccess->calls);
    }

    public function test_new_applicant_activation_precedes_unrelated_legacy_migration(): void
    {
        config(['clubunio-verein-oidc.invites_enabled' => true]);
        $this->applicants->delivered = true;
        $this->app->instance(\App\ClubUnio\Services\PlatformKeycloakMigration::class, new class {
            public function activate(...$args) { throw new \LogicException('Applicant must resolve before legacy migration.'); }
        });
        [$response] = $this->finishLogin();
        $this->assertStringContainsString('/protocol/openid-connect/auth?', $response->getTargetUrl());
        $this->assertSame([null], $this->applicants->activations);
    }

    public function test_new_grants_are_returned_with_legacy_identity_switches_disabled(): void
    {
        $actor = Account::findOrFail(1);
        $service = app(MobileIdentityChallenges::class);
        $this->assertSame($this->applicants->rows, $service->applications($actor, null));
        $this->assertSame([], $service->applications($actor, Tenant::findOrFail(4)));
    }

    public function test_revoked_applicant_grant_never_enables_parent_autolinking(): void
    {
        $this->link();
        $this->applicants->rows = [];
        $this->denied(fn () => $this->finishLogin());
        $this->assertSame(0,$this->parentAccess->calls);
        $this->assertSame(0,DB::connection('clubunio')->table('clubora.tenant_accounts')->count());
    }

    public function test_legacy_tracking_rows_are_preserved_and_merged_with_oidc_grants(): void
    {
        config(['clubunio-mobile.public_identity.enabled' => true, 'clubunio-mobile.public_identity.membership_account_enabled' => true]);
        DB::connection('clubunio')->unprepared(<<<'SQL'
CREATE TABLE clubora.mobile_identity_challenges(account_id integer, tenant_id integer, registration_id integer, purpose text, state text);
CREATE TABLE clubora.registrations(id integer, tenant_id integer, status_id integer, submitted_at text, active integer);
CREATE TABLE clubora.registration_statuses(id integer, tenant_id integer, name text);
INSERT INTO clubora.tenant_accounts VALUES(3,1,'member',1);
INSERT INTO clubora.mobile_identity_challenges VALUES(1,3,12,'register','completed');
INSERT INTO clubora.registrations VALUES(12,3,8,'2026-12-04',1);
INSERT INTO clubora.registration_statuses VALUES(8,3,'Legacy review');
SQL);
        $rows = app(MobileIdentityChallenges::class)->applications(Account::findOrFail(1), null);
        $this->assertCount(2, $rows);
        $this->assertSame('Synthetic child', $rows[0]['applicant']);
        $this->assertSame('Legacy review', $rows[1]['status']);
        $this->assertSame([], app(MobileIdentityChallenges::class)->applications(Account::findOrFail(1), Tenant::findOrFail(4)));
    }

    private function statusRequest(string $origin = self::ORIGIN): Request
    {
        $actor = Account::findOrFail(1);
        $request = Request::create($origin.'/application-status');
        $request->setUserResolver(fn ($guard = null) => $guard === 'portal' ? $actor : null);
        $session = $this->app['session']->driver('array');
        $session->flush();
        $request->setLaravelSession($session);
        $session->put('portal.oidc', ['account' => 1, 'subject' => 'applicant-subject', 'origin' => $origin,
            'expires' => time() + 300, 'assurance' => KeycloakWebAssurance::proof($actor, $this->exchange->claims)]);
        return $request;
    }

    public function test_status_controller_accepts_only_personal_status_and_sets_private_response_headers(): void
    {
        $this->link();
        $request = $this->statusRequest();
        $response = app(RegistrationApplicantController::class)->status($request, $this->applicants);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertSame($this->applicants->rows, $response->original->getData()['applications']);
        $this->assertSame(0, DB::connection('clubunio')->table('clubora.tenant_accounts')->count());
    }

    public function test_status_controller_rejects_wrong_account_subject_origin_and_expired_or_missing_proof(): void
    {
        $this->link();
        foreach ([['account', 2], ['subject', 'unknown-subject'], ['origin', 'https://other.test'],
            ['expires', time() - 1], ['assurance', null], ['assurance.id', 2], ['assurance.stamp', 'wrong-stamp']] as [$key, $value]) {
            $request = $this->statusRequest();
            $request->session()->put('portal.oidc.'.$key, $value);
            $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
        }
        foreach (['http://applicant.test', 'https://other.test'] as $origin) {
            $request = $this->statusRequest($origin);
            $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
        }
        $request = $this->statusRequest();
        $request->setUserResolver(fn () => null);
        $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
    }

    public function test_status_controller_scopes_custom_domain_to_its_own_club(): void
    {
        $this->link();
        $this->domains->origin = 'https://custom-club.test';
        $this->domains->tenant = Tenant::findOrFail(3);
        $request = $this->statusRequest($this->domains->origin);
        $response = app(RegistrationApplicantController::class)->status($request, $this->applicants);
        $this->assertSame(200, $response->getStatusCode());
        $this->domains->tenant = Tenant::findOrFail(4);
        $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
        $this->domains->tenant = Tenant::findOrFail(3);
        $request->session()->put('portal.oidc.origin', self::ORIGIN);
        $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
    }

    public function test_status_controller_rejects_revoked_account_link_grant_and_logout_after_session_issue(): void
    {
        $this->link();
        foreach (['active' => 0, 'api_only' => 1] as $field => $value) {
            $request = $this->statusRequest();
            DB::connection('clubunio')->table('clubora.accounts')->update([$field => $value]);
            $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
            DB::connection('clubunio')->table('clubora.accounts')->update(['active' => 1, 'api_only' => 0]);
        }
        $request = $this->statusRequest();
        DB::connection('clubunio')->table('clubora.keycloak_account_links')->delete();
        $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
        $this->link();
        $rows = $this->applicants->rows;
        $this->applicants->rows = [];
        $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
        $this->applicants->rows = $rows;
        $request = $this->statusRequest();
        config(['clubunio-keycloak-backchannel.state_enforced' => true]);
        DB::connection('clubunio')->table('clubora.keycloak_logout_watermarks')->insert(['account_id' => 1, 'cutoff' => time()]);
        $this->denied(fn () => app(RegistrationApplicantController::class)->status($request, $this->applicants));
    }

    public function test_custom_domain_federated_session_exception_is_limited_to_applicant_status_route(): void
    {
        $this->link();
        $this->domains->origin = 'https://custom-club.test';
        $this->domains->tenant = Tenant::findOrFail(3);
        $actor = Account::findOrFail(1);
        $portal = new class($actor) {
            public int $logouts = 0;
            public function __construct(private Account $actor) {}
            public function user() { return $this->actor; }
            public function logout() { $this->logouts++; }
        };
        Auth::shouldReceive('guard')->with('clubunio')->andReturn(new class { public function user() { return null; } });
        Auth::shouldReceive('guard')->with('portal')->andReturn($portal);
        foreach (['clubunio.applicant.status', 'clubunio.portal.members'] as $name) {
            $request = $this->statusRequest($this->domains->origin);
            $request->setRouteResolver(fn () => (new Route('GET', '/', fn () => null))->name($name));
            $request->session()->put('clubunio.federated.portal', [
                'id' => 1, 'subject' => 'applicant-subject', 'expires' => time() + 300,
                'stamp' => app(\App\ClubUnio\Services\AccountSecurity::class)->stamp($actor),
            ]);
            $reached = false;
            $response = app(RequireStrongWebSession::class)->handle($request, function ($request) use (&$reached) {
                $reached = true;
                return app(RegistrationApplicantController::class)->status($request, $this->applicants);
            });
            $this->assertSame($name === 'clubunio.applicant.status', $reached);
            $this->assertSame($name === 'clubunio.applicant.status' ? 200 : 302, $response->getStatusCode());
        }
        $this->assertSame(1, $portal->logouts);
    }
}
