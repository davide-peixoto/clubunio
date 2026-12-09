<?php

// Native Stage/PROD preflight. All synthetic accounts, links and roles are rolled back.
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['stage', 'prod'], true)) exit(2);
$target = $argv[1];
$root = '/home/runcloud/webapps/ClubUnio'.ucfirst($target);
$origin = $target === 'prod' ? 'https://app.clubunio.com' : 'https://stage.clubunio.com';
require $root.'/vendor/autoload.php';
if (($argv[2] ?? '') === '--candidate') {
    $candidate = '/root/clubunio-releases/role-mfa-stage-prod-20261203/'.$target.'-controller.php';
    if (is_link($candidate) || fileowner($candidate) !== 0 || (fileperms($candidate) & 0022)) exit(2);
    require $candidate;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{AccountSecurity, KeycloakMobileAssurance, KeycloakWebAssurance, RoleMfaPolicy, KeycloakCodeExchange, PlatformAdministrationService};
use App\ClubUnio\Http\{PlatformOidcController, RequireStrongWebSession};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue, Auth};

$db = DB::connection('clubunio');
$identity = $db->selectOne('SELECT current_database() AS db,current_user AS role');
if ($identity->db !== 'clubunio_'.$target || $identity->role !== 'clubunio_'.$target.'_app'
    || config('app.url') !== $origin || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
config(['clubunio-role-mfa.enabled' => true]);
$checks = [];
$check = function (bool $ok, string $name) use (&$checks) {
    if (!$ok) throw new LogicException($name);
    $checks[] = $name;
};
$reject = function (callable $fn, string $name) use ($check) {
    try { $fn(); } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
        $check($error->getStatusCode() === 403, $name); return;
    }
    throw new LogicException('Expected rejection: '.$name);
};
$tag = 'role-mfa-qa-'.bin2hex(random_bytes(8));
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='15s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    $tenantId = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic MFA QA', 'slug' => $tag]);
    $other = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic MFA Other', 'slug' => $tag.'-other']);
    $id = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'@example.invalid', 'display_name' => 'Synthetic MFA QA',
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
    $membership = $db->table('clubunio.tenant_accounts');
    $membership->insert(['tenant_id' => $tenantId, 'account_id' => $id, 'role' => 'member', 'portal_enabled' => true]);
    $actor = Account::findOrFail($id);
    $policy = app(RoleMfaPolicy::class); $security = app(AccountSecurity::class);
    foreach (['admin' => true, 'office' => true, 'technical_lead' => true, 'trainer' => false, 'member' => false] as $role => $mandatory) {
        $db->table('clubunio.tenant_accounts')->where('account_id', $id)->update(['role' => $role]);
        $check($policy->mandatory($actor) === $mandatory && $security->requiresStrongLogin($actor) === $mandatory, 'role_'.$role);
    }
    $db->table('clubunio.tenant_accounts')->where('account_id', $id)->update(['role' => 'member']);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $other, 'account_id' => $id, 'role' => 'office']);
    $check($policy->mandatory($actor), 'strongest_role_across_tenants');
    $db->table('clubunio.tenant_accounts')->where('tenant_id', $other)->delete();
    $db->table('clubunio.platform_admins')->insert(['account_id' => $id, 'active' => true]);
    $check($policy->mandatory($actor), 'platform_admin_mandatory');
    $db->table('clubunio.platform_admins')->where('account_id', $id)->update(['active' => false]);
    $check(!$policy->mandatory($actor), 'inactive_platform_assignment_ignored');
    $insert = fn (string $name, array $values) => $db->table('clubunio.'.$name)->insertGetId($values + ['tenant_id' => $tenantId]);
    $member = $insert('members', ['first_name' => 'Synthetic', 'last_name' => 'MFA']);
    $db->table('clubunio.account_member_links')->insert(['tenant_id' => $tenantId, 'account_id' => $id, 'member_id' => $member,
        'kind' => 'self', 'state' => 'approved', 'source' => 'manual']);
    $team = $insert('teams', ['name' => 'Synthetic MFA']);
    $season = $insert('seasons', ['name' => 'Synthetic MFA', 'starts_on' => '2020-01-01', 'ends_on' => '2030-12-31']);
    $ts = $insert('team_seasons', ['team_id' => $team, 'season_id' => $season, 'label' => 'Synthetic MFA']);
    $lead = $insert('technical_leads', ['member_id' => $member, 'team_season_id' => $ts]);
    $check($policy->mandatory($actor), 'effective_technical_lead_mandatory');
    $db->table('clubunio.technical_leads')->where('id', $lead)->update(['active' => false]);
    $check(!$policy->mandatory($actor), 'inactive_technical_lead_ignored');
    $issuer = config('clubunio-verein-oidc.issuer');
    $subject = $tag.'-subject';
    $db->table('clubunio.keycloak_account_links')->insert(['issuer' => $issuer, 'subject' => $subject, 'account_id' => $id]);
    $claims = (object) ['iss' => $issuer, 'sub' => $subject, 'acr' => '1', 'auth_time' => time(), 'iat' => time(), 'exp' => time() + 300];
    $proof = KeycloakWebAssurance::proof($actor, $claims);
    $stamp = app(KeycloakMobileAssurance::class)->stamp($actor, $claims);
    $check($proof['level'] === KeycloakWebAssurance::BASIC_LEVEL && KeycloakWebAssurance::acceptsSession($actor, $proof) && $stamp !== null, 'basic_web_mobile_proofs');
    $db->table('clubunio.tenant_accounts')->where('account_id', $id)->update(['role' => 'office']);
    $check(!KeycloakWebAssurance::acceptsSession($actor, $proof) && app(KeycloakMobileAssurance::class)->stamp($actor, $claims) === null
        && app(KeycloakMobileAssurance::class)->stamp($actor) !== $stamp, 'promotion_revokes_basic_web_mobile');
    $db->table('clubunio.tenant_accounts')->where('account_id', $id)->update(['role' => 'member']);
    $db->table('clubunio.account_passkeys')->insert(['credential_hash' => hash('sha256', $tag), 'account_id' => $id,
        'rp_id' => parse_url($origin, PHP_URL_HOST), 'public_key' => 'synthetic-unused']);
    $check(!$policy->mandatory($actor) && $security->requiresStrongLogin($actor) && !KeycloakWebAssurance::acceptsSession($actor, $proof), 'voluntary_factor_preserved');
    $db->table('clubunio.account_passkeys')->where('account_id', $id)->delete();
    $check(!KeycloakWebAssurance::acceptsClaims($actor, (object) ['acr' => '1', 'auth_time' => time() - KeycloakWebAssurance::maxAge() - 1]), 'stale_basic_rejected');
    $check(!KeycloakWebAssurance::acceptsClaims($actor, $claims, true), 'platform_always_strong');
    config(['clubunio-role-mfa.enabled' => false]);
    $check(!KeycloakWebAssurance::acceptsClaims($actor, $claims), 'flag_off_strong_fallback');
    config(['clubunio-role-mfa.enabled' => true]);

    // Exercise native callback/session code; only the previously tested IdP exchange is stubbed.
    config(['clubunio-verein-oidc.subjects' => [$subject => (int) $id],
        'clubunio-verein-oidc.invites_enabled' => false, 'session.driver' => 'array']);
    $exchange = new class($claims) {
        public function __construct(public stdClass $claims) {}
        public function verify(...$args): stdClass { return clone $this->claims; }
    };
    app()->instance(KeycloakCodeExchange::class, $exchange);
    $session = app('session')->driver('array');
    $request = Request::create($origin.'/vereinslogin/oidc/callback?state=synthetic&code=synthetic');
    $request->setLaravelSession($session);
    $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/vereinslogin/oidc/callback', fn () => null))->name('clubunio.verein.oidc.callback'));
    $pending = ['state' => 'synthetic', 'expires' => time() + 60, 'nonce' => 'synthetic', 'verifier' => 'synthetic',
        'callback' => $origin.'/vereinslogin/oidc/callback', 'client' => config('clubunio-verein-oidc.client')];
    $session->put('clubunio.oidc.pending', $pending);
    $controller = app(PlatformOidcController::class);
    $response = $controller->callback($request, app(PlatformAdministrationService::class));
    $check($response->getStatusCode() === 302 && str_contains($response->getTargetUrl(), '/portal/') && Auth::guard('portal')->id() === (int) $id, 'basic_member_portal_callback');
    $check(KeycloakWebAssurance::acceptsSession($actor, $session->get('portal.oidc.assurance')), 'basic_callback_session_valid');
    $portal = Request::create($origin.'/portal/'.$tag.'/members');
    $portal->setLaravelSession($session);
    $portal->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/portal/members', fn () => null))->name('clubunio.portal.members'));
    $middleware = app(RequireStrongWebSession::class);
    $check($middleware->handle($portal, fn () => response('synthetic-ok'))->getContent() === 'synthetic-ok', 'basic_portal_middleware_accepts');
    $db->table('clubunio.tenant_accounts')->where('account_id', $id)->update(['role' => 'office']);
    $response = $middleware->handle($portal, fn () => throw new LogicException('Promoted basic session reached controller'));
    $check($response->getStatusCode() === 302 && !Auth::guard('portal')->check(), 'promotion_rejected_by_real_middleware');
    $session->put('clubunio.oidc.pending', $pending);
    $response = $controller->callback($request, app(PlatformAdministrationService::class));
    parse_str(parse_url($response->getTargetUrl(), PHP_URL_QUERY), $params);
    $check(json_decode($params['claims'], true)['id_token']['acr']['values'] === [KeycloakWebAssurance::requiredLevel()]
        && $session->get('clubunio.oidc.pending.step_up.account_id') === (int) $id && !Auth::guard('clubunio')->check(), 'protected_callback_bound_step_up');
    $step = $session->get('clubunio.oidc.pending.step_up');
    $exchange->claims->acr = KeycloakWebAssurance::requiredLevel();
    $exchange->claims->sub = 'different-subject';
    config(['clubunio-verein-oidc.subjects' => [$subject => (int) $id, 'different-subject' => (int) $id]]);
    $session->put('clubunio.oidc.pending', $pending + ['step_up' => $step]);
    $reject(fn () => $controller->callback($request, app(PlatformAdministrationService::class)), 'changed_subject_step_up_rejected');
    $exchange->claims->sub = $subject;
    $session->put('clubunio.oidc.pending', $pending + ['step_up' => $step]);
    $response = $controller->callback($request, app(PlatformAdministrationService::class));
    $check($response->getStatusCode() === 302 && Auth::guard('clubunio')->id() === (int) $id
        && KeycloakWebAssurance::acceptsSession($actor, $session->get('clubunio.oidc.assurance')), 'strong_office_backoffice_callback');
    $check($db->table('clubunio.account_passkeys')->where('account_id', $id)->count() === 0, 'no_existing_factors_touched');
    $db->table('clubunio.platform_admins')->where('account_id', $id)->update(['active' => true]);
    config(['clubunio-platform-oidc.subjects' => [$subject => (int) $id], 'clubunio-platform-oidc.legacy_allowed' => false]);
    $platformRequest = Request::create($origin.'/platform/oidc/callback?state=synthetic&code=synthetic');
    $platformRequest->setLaravelSession($session);
    $platformRequest->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/platform/oidc/callback', fn () => null))->name('clubunio.platform.oidc.callback'));
    $platformPending = array_replace($pending, ['callback' => $origin.'/platform/oidc/callback', 'client' => config('clubunio-platform-oidc.client')]);
    $session->put('platform.oidc.pending', $platformPending);
    $exchange->claims->acr = '1';
    $reject(fn () => $controller->callback($platformRequest, app(PlatformAdministrationService::class)), 'platform_basic_callback_rejected');
    $exchange->claims->acr = KeycloakWebAssurance::requiredLevel(true);
    $session->put('platform.oidc.pending', $platformPending);
    $response = $controller->callback($platformRequest, app(PlatformAdministrationService::class));
    $check($response->getStatusCode() === 302 && Auth::guard('platform')->id() === (int) $id
        && KeycloakWebAssurance::acceptsSession($actor, $session->get('platform.oidc.assurance'), true), 'platform_strong_callback_session');
    $platformPage = Request::create($origin.'/platform');
    $platformPage->setLaravelSession($session);
    $platformPage->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/platform', fn () => null))->name('clubunio.platform.index'));
    $platformPage->setUserResolver(fn ($guard = null) => Auth::guard($guard ?? 'platform')->user());
    $platformMiddleware = app(App\ClubUnio\Http\RequirePlatformAdministrator::class);
    $check($platformMiddleware->handle($platformPage, fn () => response('synthetic-platform-ok'))->getContent() === 'synthetic-platform-ok', 'platform_protected_page_accepts_strong_session');
    $session->forget('platform.oidc.assurance');
    $response = $platformMiddleware->handle($platformPage, fn () => throw new LogicException('Platform missing assurance reached controller'));
    $check($response->getStatusCode() === 302 && !Auth::guard('platform')->check(), 'platform_missing_assurance_revokes_session');
} catch (Throwable $error) {
    $failure = $error;
} finally {
    while ($db->transactionLevel() > 0) $db->rollBack();
}
if (isset($failure)) {
    fwrite(STDERR, json_encode(['ready' => false, 'error' => get_class($failure), 'line' => $failure->getLine(),
        'last_passed_check' => end($checks), 'detail' => $failure instanceof BadMethodCallException || $failure instanceof LogicException ? $failure->getMessage() : null,
        'status' => $failure instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $failure->getStatusCode() : null,
        'trace' => array_map(fn ($f) => ['file' => basename($f['file'] ?? ''), 'line' => $f['line'] ?? null], array_slice($failure->getTrace(), 0, 7)),
        'rollback_complete' => $db->transactionLevel() === 0]).PHP_EOL);
    exit(1);
}
$check(!$db->table('clubunio.accounts')->where('username', $tag.'@example.invalid')->exists()
    && !$db->table('clubunio.tenants')->where('slug', $tag)->exists(), 'fixtures_rolled_back');
echo json_encode(['environment' => $target, 'checks' => count($checks), 'passed' => $checks,
    'database_rollback' => true, 'identity_exchange_stubbed' => true, 'providers_called' => false], JSON_PRETTY_PRINT), PHP_EOL;
