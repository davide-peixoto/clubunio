<?php

/**
 * Native DEV service QA. Synthetic fixtures and all writes roll back.
 * php tools/owner-support-dev-qa.php [--actor=<existing-platform-admin-id>]
 * This verifies service authorization, not an interactive password/OIDC login.
 */

use App\ClubUnio\Http\OwnerSupportMiddleware;
use App\ClubUnio\Models\{Account, BillingRecipient, MemberStatus, MemberType, Tenant};
use App\ClubUnio\Services\{AccountSecurity, KeycloakWebAssurance, MemberService, ModulePermissionService, OwnerSupport, PlatformAdministrationService};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Session\{ArraySessionHandler, Store};
use Illuminate\Support\Facades\{Auth, DB, Hash, Http, Mail, Queue};
use Illuminate\Support\Str;

if (PHP_SAPI !== 'cli') exit(64);
require dirname(__DIR__).'/vendor/autoload.php';
$application = require dirname(__DIR__).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

$checks = [];
$step = 'preflight';
$database = DB::connection('clubunio');
$originalRequest = app('request');
$originalUsers = [];
$exitCode = 0;
$check = function (bool $condition, string $label) use (&$checks, &$step): void {
    $step = $label;
    if (! $condition) throw new RuntimeException('Owner support DEV QA failed: '.$label);
    $checks[] = $label;
};

try {
    $check($database->getDriverName() === 'pgsql', 'postgresql_driver');
    $check($database->getDatabaseName() === 'clubunio_dev', 'exact_dev_connection');
    $check($database->selectOne('SELECT current_database() AS name')->name === 'clubunio_dev', 'exact_dev_database');
    $check($database->transactionLevel() === 0, 'clean_transaction');
    $table = (new Tenant)->getTable();
    $check((bool) preg_match('/\A(clubora|clubunio)\.tenants\z/', $table, $match), 'known_native_schema');
    $schema = $match[1];
    $check($database->getSchemaBuilder()->hasTable($schema.'.owner_support_sessions'), 'support_migration_present');
    $check($database->getSchemaBuilder()->hasTable($schema.'.tenant_audit_actors'), 'actor_registry_present');
    foreach (['owner_support_sessions' => ['SELECT','INSERT','UPDATE'], 'tenant_audit_actors' => ['SELECT','INSERT']] as $name => $privileges) {
        foreach ($privileges as $privilege) {
            $allowed = $database->selectOne('SELECT has_table_privilege(current_user, ?, ?) AS allowed', [$schema.'.'.$name,$privilege])->allowed;
            $check((bool) $allowed, 'runtime_'.$name.'_'.strtolower($privilege));
        }
    }
    Http::preventStrayRequests();
    Mail::fake();
    Queue::fake();
    config(['clubunio-representatives.enabled' => false, 'clubunio-bexio-contacts.enabled' => false]);
    $database->beginTransaction();
    $database->statement("SET LOCAL lock_timeout='5s'");
    $database->statement("SET LOCAL statement_timeout='30s'");
    $nonce = Str::lower(Str::random(14));

    $step = 'synthetic_fixture';
    $tenant = new Tenant;
    $tenant->forceFill(['slug' => 'owner-support-qa-'.$nonce, 'name' => 'Synthetic Owner Support QA'])->save();
    $otherTenant = new Tenant;
    $otherTenant->forceFill(['slug' => 'owner-support-other-'.$nonce, 'name' => 'Synthetic Other QA'])->save();
    $actorId = null;
    foreach (array_slice($argv, 1) as $argument) {
        if (! preg_match('/\A--actor=([1-9][0-9]*)\z/', $argument, $actorArgument)) throw new InvalidArgumentException('Unknown QA argument');
        $actorId = (int) $actorArgument[1];
    }
    if ($actorId) {
        $actor = Account::findOrFail($actorId);
        $check(app(PlatformAdministrationService::class)->allowed($actor), 'explicit_console_actor');
    } else {
        $actor = new Account;
        $actor->forceFill(['username' => 'owner-support-'.$nonce.'@example.test', 'display_name' => 'Synthetic Owner QA',
            'password' => Hash::make(Str::random(40)), 'active' => true, 'api_only' => false])->save();
        $database->table($schema.'.platform_admins')->insert(['account_id' => $actor->id, 'active' => true]);
        $check(app(PlatformAdministrationService::class)->allowed($actor), 'synthetic_console_actor');
    }
    $check(! $database->table($schema.'.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->exists(), 'owner_has_no_membership');

    // Session and proof are memory-only synthetic service fixtures, never a claim
    // that an operator completed real password/MFA authentication.
    $origin = config('clubunio-platform-oidc.origin') ?: config('app.url');
    $check(is_string($origin) && preg_match('#\Ahttps?://[^/]+\z#', $origin) === 1, 'configured_origin');
    $request = Request::create($origin.'/platform/tenants/'.$tenant->id.'/support', 'POST');
    $session = new Store('owner-support-native-qa', new ArraySessionHandler(120));
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn (?string $guard = null) => Auth::guard($guard)->user());
    app()->instance('request', $request);
    foreach (['platform','clubunio','portal'] as $guard) {
        $originalUsers[$guard] = Auth::guard($guard)->user();
        if ($guard !== 'portal') Auth::guard($guard)->setUser($actor);
    }
    $session->put('platform.oidc.expires', time() + 300);
    $level = class_exists(KeycloakWebAssurance::class) ? KeycloakWebAssurance::level(true) : null;
    if (is_string($level)) {
        $session->put('platform.oidc.assurance', ['id' => (int) $actor->id, 'level' => $level,
            'issued_at' => time(), 'auth_time' => time(), 'stamp' => app(AccountSecurity::class)->stamp($actor)]);
        $check(true, 'synthetic_canonical_web_assurance_fixture');
    } elseif (! class_exists(KeycloakWebAssurance::class)) {
        $check(true, 'native_platform_policy_without_web_assurance');
    }
    $support = app(OwnerSupport::class);
    $step = 'start_support_service';
    $support->start($request, $actor, $tenant, 'Synthetic native DEV support QA');
    $row = $support->resolve($request);
    $check((int) $row->actor_id === (int) $actor->id && (int) $row->tenant_id === (int) $tenant->id, 'original_actor_and_tenant');
    $check($row->ended_at === null && $row->target_id === null, 'full_support_session');
    $attribution = $database->table($schema.'.tenant_audit_actors')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->first();
    $check($attribution && $attribution->origin === 'owner_support' && $attribution->first_support_session === $row->id, 'runtime_support_trigger_attribution');
    $request->attributes->set(OwnerSupport::CONTEXT, $row);
    $check($support->allows($actor, $tenant), 'full_support_capability');
    $check(! $support->allows($actor, $otherTenant), 'cross_tenant_denied');
    $check(app(ModulePermissionService::class)->allows($actor, $tenant, 'members', 'create'), 'member_create_authorized');
    if (class_exists(\App\ClubUnio\Services\ClubhouseAccess::class) && app(\App\ClubUnio\Services\ClubhouseAccess::class)->ready()) {
        $check(app(\App\ClubUnio\Services\ClubhouseAccess::class)->administrator($actor, $tenant), 'clubhouse_support_administrator');
    }
    if (class_exists(\App\ClubUnio\Services\ClubhouseReservationAccess::class)
        && array_key_exists('clubhouse_requests', \App\ClubUnio\Services\PermissionCatalog::MODULES)) {
        $check(app(\App\ClubUnio\Services\ClubhouseReservationAccess::class)->allows($actor, $tenant, 'approve'), 'clubhouse_support_management');
    }

    $step = 'synthetic_member_lookups';
    $status = new MemberStatus;
    $status->forceFill(['tenant_id' => $tenant->id, 'code' => 'qa-'.$nonce, 'name' => 'Synthetic QA status',
        'active' => true, 'restores_membership' => true, 'ends_membership' => false])->save();
    $type = new MemberType;
    $type->forceFill(['tenant_id' => $tenant->id, 'code' => 'qa-'.$nonce, 'name' => 'Synthetic QA type', 'active' => true])->save();
    $recipient = new BillingRecipient;
    $recipient->forceFill(['tenant_id' => $tenant->id, 'code' => 'qa-'.$nonce, 'name' => 'Synthetic QA recipient', 'active' => true, 'email_field' => 'email'])->save();
    $step = 'canonical_member_create';
    $member = app(MemberService::class)->create($actor, $tenant, ['first_name' => 'Synthetic', 'last_name' => 'Owner QA',
        'company' => null, 'email' => 'synthetic-'.$nonce.'@example.test', 'status_id' => $status->id,
        'type_id' => $type->id, 'billing_recipient_id' => $recipient->id]);
    $check((int) $member->tenant_id === (int) $tenant->id, 'canonical_member_created');
    $check($database->table($schema.'.object_changes')->where('tenant_id', $tenant->id)->where('actor_id', $actor->id)
        ->where('object_type', 'members')->where('object_id', $member->id)->exists(), 'personal_actor_native_audit_fk');
    $check(! $database->table($schema.'.tenant_accounts')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->exists(), 'still_no_owner_membership');

    $step = 'stop_support_service';
    $support->stop($request);
    $check(! $support->allows($actor, $tenant), 'ended_session_immediately_denied');
    $request->attributes->remove(OwnerSupport::CONTEXT);
    $check(! $actor->canAccessTenant($tenant), 'registry_never_grants_access');
    $check($database->table($schema.'.owner_support_sessions')->where('id', $row->id)->whereNotNull('ended_at')->exists(), 'session_closed');
    $check($database->table($schema.'.tenant_audit_actors')->where('tenant_id', $tenant->id)->where('account_id', $actor->id)->exists(), 'historical_attribution_retained');
    $check($database->table($schema.'.platform_changes')->where('tenant_id', $tenant->id)->where('actor_id', $actor->id)
        ->where('action', 'support.stop')->exists(), 'support_stop_audit');

    $step = 'synthetic_target_account';
    $target = new Account;
    $target->forceFill(['username' => 'owner-target-'.$nonce.'@example.test', 'display_name' => 'Synthetic Target QA',
        'password' => Hash::make(Str::random(40)), 'active' => true, 'api_only' => false])->save();
    $database->table($schema.'.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $target->id,
        'role' => 'office', 'portal_enabled' => true]);
    $check($database->table($schema.'.tenant_audit_actors')->where('tenant_id', $tenant->id)->where('account_id', $target->id)
        ->where('origin', 'membership')->exists(), 'runtime_membership_trigger_attribution');
    $step = 'start_readonly_target';
    $support->start($request, $actor, $tenant, 'Synthetic native DEV user-view QA', (int) $target->id);
    $request->setMethod('GET');
    $route = (new \Illuminate\Routing\Route(['GET'], '/', fn () => null))->name('filament.clubunio.resources.members.index');
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);
    $response = app(OwnerSupportMiddleware::class)->handle($request, function () use ($check, $target, $tenant, $otherTenant) {
        $effective = request()->user('clubunio');
        $check((int) $effective?->id === (int) $target->id, 'actual_target_identity');
        $check(! app(OwnerSupport::class)->active(), 'target_has_no_admin_capability');
        $check(app(ModulePermissionService::class)->allows($effective, $tenant, 'members', 'view'), 'target_actual_read_permissions');
        $check(! app(ModulePermissionService::class)->allows($effective, $tenant, 'members', 'update'), 'target_write_denied');
        $check(! app(ModulePermissionService::class)->allows($effective, $otherTenant, 'members', 'view'), 'target_cross_tenant_denied');
        return response('<html><body>Synthetic native user view</body></html>')->header('Content-Type', 'text/html');
    });
    $check($response->getStatusCode() === 200 && str_contains($response->getContent(), 'Synthetic Target QA'), 'readonly_banner');
    $check((int) Auth::guard('clubunio')->id() === (int) $actor->id, 'original_actor_restored');
    $request->setMethod('POST');
    $blocked = false;
    try { app(OwnerSupportMiddleware::class)->handle($request, fn () => response('should not run')); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { $blocked = $error->getStatusCode() === 403; }
    $check($blocked, 'readonly_post_blocked');
    $support->stop($request);

    $step = 'native_platform_expiry_negative';
    $support->start($request, $actor, $tenant, 'Synthetic native DEV expiry QA');
    $expiryRow = $support->resolve($request);
    if ($expiryRow->auth_guard === 'platform') {
        $session->put('platform.oidc.expires', time() - 1);
        $expired = false;
        try { $support->resolve($request); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { $expired = $error->getStatusCode() === 403; }
        $check($expired && ! $session->has(OwnerSupport::KEY), 'native_platform_expiry_denied');
        $check($database->table($schema.'.owner_support_sessions')->where('id', $expiryRow->id)->whereNotNull('ended_at')->exists(), 'expired_support_closed');
        $session->put('platform.oidc.expires', time() + 300);
    } else {
        $support->stop($request);
        $check(true, 'legacy_guard_has_no_oidc_expiry_claim');
    }
    $step = 'native_origin_negative';
    $support->start($request, $actor, $tenant, 'Synthetic native DEV origin QA');
    $foreignRequest = Request::create('https://owner-support-qa.example.invalid/platform', 'GET');
    $foreignRequest->setLaravelSession($session);
    $foreignRequest->setUserResolver(fn (?string $guard = null) => Auth::guard($guard)->user());
    app()->instance('request', $foreignRequest);
    $foreign = false;
    try { $support->resolve($foreignRequest); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { $foreign = $error->getStatusCode() === 403; }
    $check($foreign && ! $session->has(OwnerSupport::KEY), 'native_origin_change_denied');
    app()->instance('request', $request);
    $fixtureTenantId = $tenant->id;
    $database->rollBack();
    $check(! $database->table($schema.'.tenants')->where('id', $fixtureTenantId)->exists(), 'all_fixtures_rolled_back');
    fwrite(STDOUT, json_encode(['ok' => true, 'checks' => count($checks), 'passed' => $checks,
        'authentication' => 'synthetic console service fixture; no interactive login'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['ok' => false, 'step' => $step, 'exception' => get_class($error),
        'file' => basename($error->getFile()), 'line' => $error->getLine(),
        'sqlstate' => $error instanceof \Illuminate\Database\QueryException ? ($error->errorInfo[0] ?? null) : null,
        'checks_passed' => count($checks)], JSON_THROW_ON_ERROR).PHP_EOL);
    $exitCode = 1;
} finally {
    while ($database->transactionLevel() > 0) $database->rollBack();
    foreach ($originalUsers as $guard => $user) $user ? Auth::guard($guard)->setUser($user) : Auth::guard($guard)->forgetUser();
    app()->instance('request', $originalRequest);
}
exit($exitCode);
