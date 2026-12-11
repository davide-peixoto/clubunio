<?php
// Native PostgreSQL acceptance on a disposable restored copy; every service write rolls back.
if (PHP_SAPI !== 'cli') exit(2);
[$script, $root, $database, $mode] = $argv;
if (!preg_match('/^clubunio_ai_platform_qa_[a-f0-9]{12}$/D', $database)) exit(3);
$meta = json_decode(file_get_contents($root.'/qa-meta.json'), true, 32, JSON_THROW_ON_ERROR);
$loader = require $root.'/vendor/autoload.php';
$loader->setPsr4('App\\', [$root.'/app']);
foreach ($loader->getClassMap() as $class => $old) {
    if (str_starts_with($class, 'App\\')) {
        $path = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($path)) $loader->addClassMap([$class => $path]);
    }
}
$app = require $root.'/bootstrap/app.php';
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function () use ($root, $database, $meta) {
    $connection = config('clubunio.connection');
    $connection['database'] = $database;
    if ($meta['target'] === 'dev') {
        $stage = require '/home/runcloud/webapps/ClubUnioStage/bootstrap/cache/config.php';
        foreach (['host', 'port', 'sslmode', 'sslrootcert'] as $key) $connection[$key] = $stage['clubunio']['connection'][$key] ?? null;
    }
    config(['clubunio.connection' => $connection, 'database.connections.clubunio' => $connection,
        'cache.default' => 'array', 'mail.default' => 'array', 'session.driver' => 'array',
        'view.compiled' => $root.'/storage/framework/views', 'view.paths' => [$root.'/resources/views'],
        'logging.default' => 'null', 'clubunio-ai-billing.erpnext_drafts_enabled' => false]);
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error) use ($root) {
    file_put_contents($root.'/storage/private-qa-error.log', (string) $error);
    fwrite(STDERR, "AI platform acceptance failed; private diagnostic retained.\n");
    exit(1);
});

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{PlatformAiBilling, PlatformOpenAiCosts, TenantAiConfiguration, TenantAiFeatures, TenantAiKnowledge, TenantAiLegacyStoreMigration, TenantAiPolicy};
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};

$db = DB::connection('clubunio');
if ($db->selectOne('select current_database() n')->n !== $database) exit(4);
Http::preventStrayRequests();
Mail::fake(); Queue::fake(); Notification::fake();
$checks = 0;
$check = function ($condition) use (&$checks) {
    if (!$condition) throw new RuntimeException('AI native check '.($checks + 1).' failed');
    $checks++;
};
$profileBeforeTransaction = $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $meta['tenant_id'])->first();
$profileBeforeJson = json_encode($profileBeforeTransaction, JSON_THROW_ON_ERROR);
$db->beginTransaction();
try {
    $tenant = Tenant::findOrFail($meta['tenant_id']);
    $actorId = $db->table('clubunio.tenant_accounts as t')->join('clubunio.accounts as a', 'a.id', '=', 't.account_id')
        ->where('t.tenant_id', $tenant->id)->where('t.role', 'admin')->where('a.active', true)->where('a.api_only', false)->value('a.id');
    $actor = Account::findOrFail($actorId);
    $platformId = $db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a', 'a.id', '=', 'p.account_id')
        ->where('p.active', true)->where('a.active', true)->where('a.api_only', false)->value('a.id');
    $platform = Account::findOrFail($platformId);
    $policy = app(TenantAiPolicy::class);
    $billing = app(PlatformAiBilling::class);
    $check($policy->ready());
    $check($billing->ready());
    $costProvider = app(PlatformOpenAiCosts::class);
    $check($costProvider->ready());
    $check(array_key_exists('clubunio:openai-costs-sync', Illuminate\Support\Facades\Artisan::all()));
    $costSchedules = array_values(array_filter(app(Illuminate\Console\Scheduling\Schedule::class)->events(),
        fn ($event) => str_contains($event->command ?? '', 'clubunio:openai-costs-sync')));
    $check(count($costSchedules) === 1 && $costSchedules[0]->expression === '40 3 * * *'
        && $costSchedules[0]->withoutOverlapping && $costSchedules[0]->expiresAt === 1440);
    $snapshot = $policy->snapshot($tenant);
    $check(count($snapshot) === count(TenantAiFeatures::ALL));
    foreach (TenantAiFeatures::ALL as $feature) $check(isset($snapshot[$feature]));
    // An operator's global approval must not activate a previously disabled
    // assistant for a club which has never opted into that feature.
    $assistantConfigBefore = [config('clubunio-assistant.provider_enabled'), config('clubunio-assistant.privacy_reviewed'), config('clubunio-tenant-ai.emergency_stop', false)];
    config(['clubunio-assistant.provider_enabled' => false, 'clubunio-assistant.privacy_reviewed' => false, 'clubunio-tenant-ai.emergency_stop' => false]);
    $assistantBefore = $policy->snapshot($tenant)['assistant'];
    if ($assistantBefore['revision'] === 0) {
        $check(!$assistantBefore['enabled']);
        $globalAssistant = $policy->snapshotPlatform()['assistant'];
        $policy->savePlatform($platform, ['feature' => 'assistant', 'enabled' => true, 'privacy_reviewed' => true, 'revision' => $globalAssistant['revision']]);
        $check(!$policy->providerApproved($tenant, 'assistant'));
        $policy->save($actor, $tenant, ['feature' => 'assistant', 'enabled' => true, 'audience' => 'roles', 'roles' => ['admin'], 'revision' => 0]);
        $check($policy->providerApproved($tenant, 'assistant'));
        config(['clubunio-tenant-ai.emergency_stop' => true]);
        $check(!$policy->providerApproved($tenant, 'assistant'));
    }
    config(['clubunio-assistant.provider_enabled' => $assistantConfigBefore[0], 'clubunio-assistant.privacy_reviewed' => $assistantConfigBefore[1], 'clubunio-tenant-ai.emergency_stop' => $assistantConfigBefore[2]]);
    $policy->save($actor, $tenant, ['feature' => 'expense_ocr', 'enabled' => false, 'audience' => 'roles', 'roles' => ['admin'], 'revision' => $snapshot['expense_ocr']['revision']]);
    $check(!$policy->allows($actor, $tenant, 'expense_ocr'));
    $policy->save($actor, $tenant, ['feature' => 'expense_ocr', 'enabled' => true, 'audience' => 'roles', 'roles' => ['admin'], 'revision' => $snapshot['expense_ocr']['revision'] + 1]);
    $check($policy->allows($actor, $tenant, 'expense_ocr'));
    $stale = false;
    try { $policy->save($actor, $tenant, ['feature' => 'expense_ocr', 'enabled' => false, 'audience' => 'legacy', 'roles' => [], 'revision' => 0]); }
    catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { $stale = $e->getStatusCode() === 409; }
    $check($stale);
    $report = $billing->report($platform, $tenant->id, '2026-12');
    $check(is_array($report));
    $calculated = $billing->calculate(5000000, ['markup_bps' => 2500, 'included_microusd' => 1000000, 'fx_chf_per_usd_ppm' => 900000]);
    $check($calculated['total_minor'] === 450);
    $check(config('clubunio-ai-billing.erpnext_drafts_enabled') === false);
    foreach (['de', 'en'] as $locale) {
        $check(trans('ai_platform.title', [], $locale) !== 'ai_platform.title');
        $check(trans('ai_platform.permissions', [], $locale) !== 'ai_platform.permissions');
        $app->setLocale($locale);
        $request = Illuminate\Http\Request::create('https://ai-copy.invalid/platform/ai', 'GET', ['month' => '2026-12']);
        $request->setLaravelSession(app('session')->driver());
        $app->instance('request', $request);
        $app->make('url')->setRequest($request);
        // Auth's request-rebinding callback replaces the resolver; set the
        // existing, already verified platform actor after that callback.
        $request->setUserResolver(fn () => $platform);
        view()->share('errors', new Illuminate\Support\ViewErrorBag);
        $workspace = app(App\ClubUnio\Http\PlatformAiWorkspaceController::class)->index($request, $policy);
        $html = $workspace->getContent();
        $check($workspace->getStatusCode() === 200 && str_contains(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'), trans('ai_platform.title')));
        $check(str_contains($html, 'clubunio-ai-workspace.css'));
        $costs = app(App\ClubUnio\Http\PlatformAiBillingController::class)($request, $tenant, $billing);
        $check($costs->getStatusCode() === 200 && strlen($costs->getContent()) > 1000);
        $connection = app(App\ClubUnio\Http\PlatformAiController::class)($request, $tenant, app(TenantAiConfiguration::class));
        $check($connection->getStatusCode() === 200 && strlen($connection->getContent()) > 1000);
    }
    // Exercise real native encryption, JSONB, identity/sequence grants and
    // idempotent statement imports with an entirely synthetic admin key/API.
    $costBefore = $costProvider->summary($platform);
    $syntheticAdminKey = 'sk-admin-native_qa_costs_20261210';
    $costProvider->save($platform, ['admin_key' => $syntheticAdminKey, 'enabled' => true, 'revision' => $costBefore['revision']]);
    $check($costProvider->summary($platform)['key_present']);
    $cipher = $db->table('clubunio.platform_openai_costs_connection')->where('id', 1)->value('encrypted_key');
    $check($cipher !== $syntheticAdminKey && Illuminate\Support\Facades\Crypt::decryptString($cipher) === $syntheticAdminKey);
    $connectionBefore = $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $tenant->id)->first();
    $costProfileFixture = 'existing_'.($connectionBefore->mode ?? 'unconfigured');
    if (!$connectionBefore || empty($connectionBefore->project_id)) {
        // Stage is allowed to be unconfigured. Provide only a disposable
        // project identity for the fake accounting API, never PROD keys.
        $check($meta['target'] === 'stage');
        $projectFixture = 'proj_native_qa_'.bin2hex(random_bytes(8));
        if ($connectionBefore) {
            $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $tenant->id)->update(['project_id' => $projectFixture]);
            $costProfileFixture = 'synthetic_stage_missing_project';
        } else {
            $db->table('clubunio.tenant_ai_connections')->insert(['tenant_id' => $tenant->id, 'mode' => 'own',
                'project_id' => $projectFixture, 'enabled' => false, 'privacy_reviewed' => false, 'revision' => 1]);
            $costProfileFixture = 'synthetic_stage_missing_profile';
        }
        $connectionBefore = $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $tenant->id)->first();
    }
    $check($connectionBefore !== null && !empty($connectionBefore->project_id));
    $projectId = $connectionBefore->project_id;
    $costStart = Carbon\CarbonImmutable::parse('2026-11-01 00:00:00', 'UTC')->timestamp;
    $costBuckets = [];
    for ($day = 0; $day < 30; $day++) {
        $costBuckets[] = ['object' => 'bucket', 'start_time' => $costStart + $day * 86400, 'end_time' => $costStart + ($day + 1) * 86400,
            'results' => $day < 2 ? [['object' => 'organization.costs.result', 'project_id' => $projectId,
                'line_item' => 'native-qa-only', 'amount' => ['value' => $day === 0 ? '0.1' : '0.2', 'currency' => 'usd']]] : []];
    }
    $costBody = json_encode(['object' => 'page', 'data' => $costBuckets, 'has_more' => false, 'next_page' => null], JSON_THROW_ON_ERROR);
    $costBody = str_replace(['"value":"0.1"', '"value":"0.2"'], ['"value":0.1', '"value":0.2'], $costBody);
    Http::fake([
        'https://api.openai.com/v1/organization/projects/'.$projectId => Http::response(['id' => $projectId]),
        'https://api.openai.com/v1/organization/costs*' => Http::response($costBody, 200, ['Content-Type' => 'application/json']),
    ]);
    $costFakeBaseline = Http::recorded()->count();
    $statement = $costProvider->fetch($platform, $tenant, '2026-11');
    $again = $costProvider->fetch($platform, $tenant, '2026-11');
    $check((int) $statement->id === (int) $again->id);
    $check($statement->total_usd === '0.3' && (int) $statement->total_microusd === 300000);
    $check(count($costProvider->statements($platform, $tenant->id, '2026-11')) > 0);
    // Model a managed profile only inside this rollback transaction; do not
    // change the live legacy profile's billing mode or credentials.
    $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $tenant->id)
        ->update(['mode' => 'clubunio', 'revision' => (int) $connectionBefore->revision + 1]);
    $managedStatement = $costProvider->fetch($platform, $tenant, '2026-11');
    $allocation = $costProvider->allocation($platform, $tenant->id, '2026-11', $managedStatement->id, 300000, 0, 'Native fake-only environment allocation rehearsal');
    $check($allocation['total_microusd'] === 300000 && $allocation['unallocated_microusd'] === 0);
    $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $tenant->id)
        ->update(['mode' => $connectionBefore->mode, 'revision' => $connectionBefore->revision]);
    $markup = $billing->calculate(1000000, ['markup_bps' => 20000, 'included_microusd' => 0, 'fx_chf_per_usd_ppm' => 1000000]);
    $check($markup['total_minor'] === 300);
    $check(Http::recorded()->every(fn ($pair) => $pair[0]->method() === 'GET'));
    $simulatedProviderRequests = Http::recorded()->count() - $costFakeBaseline;
    if ($meta['target'] === 'prod' && $meta['legacy_vector']) {
        $reviewed = $meta['legacy_vector'];
        Http::fake(['https://api.openai.com/v1/vector_stores/'.$reviewed['remote_id'] => Http::response([
            'id' => $reviewed['remote_id'], 'status' => 'completed', 'usage_bytes' => 1998934,
            'file_counts' => ['total' => 293, 'completed' => 293, 'in_progress' => 0, 'failed' => 0, 'cancelled' => 0],
            'metadata' => [],
        ])]);
        $vectorFakeBaseline = Http::recorded()->count();
        $first = app(TenantAiLegacyStoreMigration::class)->adopt($actor, $tenant, $reviewed);
        $again = app(TenantAiLegacyStoreMigration::class)->adopt($actor, $tenant, $reviewed);
        $check($first['adopted'] && !$again['adopted']);
        $check($first['store_id'] === $again['store_id']);
        $check($first['completed_files'] === 293 && $first['reindexed_files'] === 0);
        $check(in_array($reviewed['remote_id'], app(TenantAiKnowledge::class)->trainingStores($tenant), true));
        $check(Http::recorded()->every(fn ($pair) => $pair[0]->method() === 'GET'));
        $simulatedProviderRequests += Http::recorded()->count() - $vectorFakeBaseline;
    }
    $check(Queue::pushedJobs() === []);
    $result = ['checks' => $checks, 'provider_requests' => 0, 'rolled_back' => true,
        'languages' => ['de', 'en'], 'feature_count' => count(TenantAiFeatures::ALL),
        'legacy_vector_rehearsed' => $meta['target'] === 'prod' && (bool) $meta['legacy_vector'],
        'actual_costs_simulated' => true, 'simulated_provider_requests' => $simulatedProviderRequests, 'markup_200_percent_verified' => true,
        'cost_profile_fixture' => $costProfileFixture];
} finally {
    $db->rollBack();
}
$profileAfterRollback = $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $meta['tenant_id'])->first();
$check(json_encode($profileAfterRollback, JSON_THROW_ON_ERROR) === $profileBeforeJson);
$result['checks'] = $checks;
$result['profile_restored_after_rollback'] = true;
echo json_encode($result, JSON_THROW_ON_ERROR);
