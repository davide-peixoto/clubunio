<?php
// User-authorized DEV demo identity; never a realm-wide MFA exception or production seeder.
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['--inspect', '--apply'], true)) exit(2);
$root = '/var/www/svs-laravel/current';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Registration, Tenant};
use App\ClubUnio\Services\{AccountAdministrationService, AccountSecurity, KeycloakSportRole, MemberAccessService, ModulePermissionService, RegistrationProcessService, RoleMfaPolicy};
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};

try {
    $db = DB::connection('clubunio');
    abort_unless($db->getDatabaseName() === 'clubunio_dev' && (new Tenant)->getTable() === 'clubunio.tenants', 403);
    abort_unless(app(RoleMfaPolicy::class)->enabled(), 409);
    $tenant = Tenant::whereKey(19490)->where('slug', 'fc-horizon-demo')->firstOrFail();
    $actor = Account::where('username', 'fc-horizon-demo@example.invalid')->where('active', true)->firstOrFail();
    abort_unless(app(AccountAdministrationService::class)->allowed($actor, $tenant), 403);
    $lead = app(MemberAccessService::class)->activeMembers($tenant)->whereKey(85036)
        ->where('first_name', 'DEMO')->where('last_name', 'Admission Technical Lead')->firstOrFail();
    $teams = $db->table('clubunio.technical_leads as lead')
        ->join('clubunio.team_seasons as ts', fn ($j) => $j->on('ts.id', 'lead.team_season_id')->on('ts.tenant_id', 'lead.tenant_id'))
        ->join('clubunio.teams as team', fn ($j) => $j->on('team.id', 'ts.team_id')->on('team.tenant_id', 'ts.tenant_id'))
        ->join('clubunio.seasons as season', fn ($j) => $j->on('season.id', 'ts.season_id')->on('season.tenant_id', 'ts.tenant_id'))
        ->where('lead.tenant_id', $tenant->id)->where('lead.member_id', $lead->id)->where('lead.active', true)
        ->where('ts.active', true)->where('team.active', true)->where('season.active', true)
        ->where('season.starts_on', '<=', now('Europe/Zurich')->toDateString())->where('season.ends_on', '>=', now('Europe/Zurich')->toDateString())
        ->pluck('ts.id')->all();
    abort_unless(count($teams) === 1, 409);
    $issuer = config('clubunio-verein-oidc.issuer');
    abort_unless($issuer === 'https://auth.clubunio.com/realms/clubunio', 403);
    $username = 'horizon.admission.lead@example.invalid';
    $dir = '/root/clubunio-review/dev-admission-lead'; $file = $dir.'/credentials.json';
    $saved = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : null;
    if ($saved) abort_unless(($saved['format'] ?? null) === 'clubunio-dev-admission-lead-v1'
        && ($saved['tenant_id'] ?? null) === 19490 && ($saved['username'] ?? null) === $username
        && ($saved['member_id'] ?? null) === 85036, 409);
    $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15);
    $token = (clone $http)->asForm()->withBasicAuth(config('clubunio-keycloak-migration.client'), config('clubunio-keycloak-migration.secret'))
        ->post($issuer.'/protocol/openid-connect/token', ['grant_type' => 'client_credentials'])->throw()->json('access_token');
    abort_unless(is_string($token) && $token !== '', 409);
    $http = $http->withToken($token); $users = 'https://auth.clubunio.com/admin/realms/clubunio/users';
    if (! $saved) {
        abort_unless(! Account::whereRaw('lower(username) = ?', [$username])->exists()
            && $http->get($users, ['username' => $username, 'exact' => 'true'])->throw()->json() === [], 409);
        if ($argv[1] === '--inspect') {
            echo json_encode(['ready' => true, 'tenant_id' => 19490, 'role' => 'technical_lead', 'team_count' => 1,
                'mfa_required' => true, 'mfa_policy_unchanged' => true, 'writes' => 0]); exit;
        }
        umask(0077); if (! is_dir($dir)) mkdir($dir, 0700, true); chmod($dir, 0700);
        $password = bin2hex(random_bytes(24));
        $response = $http->post($users, ['username' => $username, 'email' => $username, 'emailVerified' => true,
            'enabled' => false, 'firstName' => 'DEMO', 'lastName' => 'Admission Technical Lead',
            'requiredActions' => ['CONFIGURE_TOTP'], 'credentials' => [['type' => 'password', 'value' => $password, 'temporary' => false]]]);
        abort_unless($response->status() === 201 && preg_match('~/users/([a-f0-9-]{36})$~D', (string) $response->header('Location'), $match), 409);
        $saved = ['format' => 'clubunio-dev-admission-lead-v1', 'origin' => 'https://dev.clubunio.ch', 'tenant_id' => 19490,
            'username' => $username, 'password' => $password, 'subject' => $match[1], 'member_id' => 85036, 'state' => 'keycloak_created'];
        file_put_contents($file, json_encode($saved, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX); chmod($file, 0600);
    }
    $identity = $http->get($users.'/'.$saved['subject'])->throw()->json();
    abort_unless(($identity['username'] ?? null) === $username && ($identity['email'] ?? null) === $username, 409);
    if ($saved['state'] === 'keycloak_created') {
        abort_unless(! ($identity['enabled'] ?? false) && ($identity['requiredActions'] ?? []) === ['CONFIGURE_TOTP'], 409);
        abort_unless(! Account::whereRaw('lower(username) = ?', [$username])->exists(), 409);
        if ($argv[1] === '--inspect') {
            echo json_encode(['pending' => true, 'phase' => 'keycloak_created', 'mfa_required' => true, 'writes' => 0]); exit;
        }
        Mail::fake(); Notification::fake(); Queue::fake();
        $saved = $db->transaction(function () use ($db, $actor, $tenant, $saved, $issuer, $lead) {
            $local = bin2hex(random_bytes(24));
            $membership = app(AccountAdministrationService::class)->save($actor, $tenant, null, [
                'username' => $saved['username'], 'display_name' => 'DEMO Admission Technical Lead', 'active' => true,
                'role' => 'technical_lead', 'portal_enabled' => true, 'password' => $local, 'password_confirmation' => $local,
                'reason' => 'User-authorized DEV demo technical-lead login for admission acceptance, with normal mandatory MFA.']);
            $account = Account::findOrFail($membership->account_id);
            $db->table('clubunio.account_member_links')->insert(['tenant_id' => $tenant->id, 'account_id' => $account->id,
                'member_id' => $lead->id, 'kind' => 'self', 'state' => 'approved', 'source' => 'admission_demo_lead_login']);
            $db->table('clubunio.keycloak_account_links')->insert(['issuer' => $issuer, 'subject' => $saved['subject'], 'account_id' => $account->id]);
            abort_unless(app(AccountSecurity::class)->requiresStrongLogin($account)
                && app(KeycloakSportRole::class)->freshMembership($account, $tenant)?->role === 'technical_lead', 409);
            $db->table('clubunio.platform_changes')->insert(['actor_id' => $actor->id, 'tenant_id' => $tenant->id,
                'action' => 'admissions.demo.technical_lead', 'details' => json_encode(['account_id' => $account->id,
                    'member_id' => $lead->id, 'synthetic_only' => true, 'mfa_policy_unchanged' => true], JSON_THROW_ON_ERROR)]);
            return array_replace($saved, ['account_id' => (int) $account->id, 'state' => 'local_created']);
        });
        file_put_contents($file, json_encode($saved, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX); chmod($file, 0600);
    }
    abort_unless(in_array($saved['state'], ['local_created', 'active'], true), 409);
    $account = Account::whereKey($saved['account_id'])->where('username', $username)->where('active', true)->firstOrFail();
    abort_unless(! $account->api_only && $db->table('clubunio.tenant_accounts')->where('account_id', $account->id)->count() === 1
        && $db->table('clubunio.tenant_accounts')->where('account_id', $account->id)->where('tenant_id', $tenant->id)
            ->where('role', 'technical_lead')->where('portal_enabled', true)->whereNull('access_profile_id')->exists()
        && ! $db->table('clubunio.platform_admins')->where('account_id', $account->id)->exists()
        && $db->table('clubunio.account_member_links')->where('tenant_id', $tenant->id)->where('account_id', $account->id)
            ->where('member_id', $lead->id)->where('kind', 'self')->where('state', 'approved')->exists()
        && $db->table('clubunio.keycloak_account_links')->where('issuer', $issuer)->where('subject', $saved['subject'])->where('account_id', $account->id)->exists()
        && app(AccountSecurity::class)->requiresStrongLogin($account)
        && app(KeycloakSportRole::class)->freshMembership($account, $tenant)?->role === 'technical_lead', 409);
    $required = $identity['requiredActions'] ?? [];
    $credentials = $http->get($users.'/'.$saved['subject'].'/credentials')->throw()->json();
    $enrolled = collect($credentials)->contains(fn ($c) => in_array($c['type'] ?? null, ['otp', 'webauthn', 'webauthn-passwordless'], true));
    abort_unless($required === ['CONFIGURE_TOTP'] || ($required === [] && $enrolled), 409);
    if ($saved['state'] === 'local_created' && $argv[1] === '--apply') {
        abort_unless(! ($identity['enabled'] ?? false), 409);
        $http->put($users.'/'.$saved['subject'], ['enabled' => true])->throw();
        $saved['state'] = 'active'; file_put_contents($file, json_encode($saved, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX); chmod($file, 0600);
        $identity = $http->get($users.'/'.$saved['subject'])->throw()->json();
    }
    abort_unless(($identity['enabled'] ?? false) === ($saved['state'] === 'active'), 409);
    $process = app(RegistrationProcessService::class); $permissions = app(ModulePermissionService::class);
    $case = Registration::where('tenant_id', $tenant->id)->whereKey(891)->where('first_name', 'DEMO Minor')->firstOrFail();
    $scope = [
        'demo_portal' => $process->portalAccess($account, $tenant),
        'assigned_application_visible' => $process->visible($account, $tenant)->whereKey($case->id)->exists(),
        'sport_review_allowed' => $process->allows($account, $tenant, $case, 'recommend'),
        'final_acceptance_denied' => ! $process->allows($account, $tenant, $case, 'accept'),
        'licence_management_denied' => ! $process->allows($account, $tenant, $case, 'license'),
        'finance_denied' => ! $permissions->allows($account, $tenant, 'contributions', 'approve'),
        'account_management_denied' => ! app(AccountAdministrationService::class)->allowed($account, $tenant),
        'real_club_denied' => ! $account->canAccessTenant(Tenant::whereKey(4)->where('slug', 'sv-sissach')->firstOrFail()),
    ];
    abort_unless(! in_array(false, $scope, true), 409);
    echo json_encode(['verified' => true, 'state' => $saved['state'], 'tenant_id' => 19490, 'account_id' => $account->id,
        'role' => 'technical_lead', 'effective_role' => 'technical_lead', 'team_count' => count($teams), 'mfa_required' => true,
        'mfa_enrolment_pending' => ! $enrolled, 'mfa_policy_unchanged' => true, 'scope_checks' => $scope, 'credentials_file' => $file], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['failed' => true, 'type' => $error::class, 'line' => $error->getLine(), 'code' => $error->getCode()]).PHP_EOL);
    exit(1);
}
