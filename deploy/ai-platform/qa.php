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
use App\ClubUnio\Services\{PlatformAiBilling, TenantAiConfiguration, TenantAiFeatures, TenantAiKnowledge, TenantAiLegacyStoreMigration, TenantAiPolicy};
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
    $snapshot = $policy->snapshot($tenant);
    $check(count($snapshot) === count(TenantAiFeatures::ALL));
    foreach (TenantAiFeatures::ALL as $feature) $check(isset($snapshot[$feature]));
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
    if ($meta['target'] === 'prod' && $meta['legacy_vector']) {
        $reviewed = $meta['legacy_vector'];
        Http::fake(['https://api.openai.com/v1/vector_stores/'.$reviewed['remote_id'] => Http::response([
            'id' => $reviewed['remote_id'], 'status' => 'completed', 'usage_bytes' => 1998934,
            'file_counts' => ['total' => 293, 'completed' => 293, 'in_progress' => 0, 'failed' => 0, 'cancelled' => 0],
            'metadata' => [],
        ])]);
        $first = app(TenantAiLegacyStoreMigration::class)->adopt($actor, $tenant, $reviewed);
        $again = app(TenantAiLegacyStoreMigration::class)->adopt($actor, $tenant, $reviewed);
        $check($first['adopted'] && !$again['adopted']);
        $check($first['store_id'] === $again['store_id']);
        $check($first['completed_files'] === 293 && $first['reindexed_files'] === 0);
        $check(in_array($reviewed['remote_id'], app(TenantAiKnowledge::class)->trainingStores($tenant), true));
        $check(Http::recorded()->every(fn ($pair) => $pair[0]->method() === 'GET'));
    }
    $check(Queue::pushedJobs() === []);
    echo json_encode(['checks' => $checks, 'provider_requests' => 0, 'rolled_back' => true,
        'languages' => ['de', 'en'], 'feature_count' => count(TenantAiFeatures::ALL),
        'legacy_vector_rehearsed' => $meta['target'] === 'prod' && (bool) $meta['legacy_vector']]);
} finally {
    $db->rollBack();
}
