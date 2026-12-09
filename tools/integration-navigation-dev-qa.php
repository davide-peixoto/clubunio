<?php
/** DEV synthetic render proof; does not claim an interactive platform login. */
if (PHP_SAPI !== 'cli' || count($argv) !== 2 || gethostname() !== 'svs-pi-server') exit(2);
$root = realpath($argv[1]);
if ($root !== realpath('/var/www/svs-laravel/current')) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_dev' || $db->selectOne('SELECT current_user AS name')->name !== 'clubunio_dev_app') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
config(['session.driver' => 'array', 'clubunio-support.enabled' => false, 'clubunio-tenant-ai.enabled' => false,
    'clubunio-storage.profiles_enabled' => false]);
$actor = (new App\ClubUnio\Models\Account)->forceFill(['id' => 900001, 'display_name' => 'Synthetic navigation acceptance', 'active' => true]);
$tenant = App\ClubUnio\Models\Tenant::findOrFail(19490);
$checks = [];
$assert = function ($ok, $label) use (&$checks) { if (! $ok) throw new LogicException($label); $checks[] = $label; };
$assert(app(App\ClubUnio\Integrations\IntegrationConnections::class)->available(), 'dev_integrations_already_enabled');
foreach (['de', 'en'] as $locale) {
    app()->setLocale($locale);
    $request = Illuminate\Http\Request::create('https://dev.clubunio.ch/platform/tenants/19490', 'GET');
    $request->setLaravelSession(app('session')->driver());
    app()->instance('request', $request);
    app('url')->setRequest($request);
    $html = view('clubunio.platform.show', ['tenant' => $tenant, 'actor' => $actor,
        'errors' => new Illuminate\Support\ViewErrorBag,
        'brand' => ['color' => '#164B8A', 'ink' => '#ffffff', 'logo' => '/brand/blue-v1/clubunio-symbol.svg', 'title' => 'Synthetic demo'],
        'accounts' => collect(), 'roles' => collect(), 'profiles' => collect(), 'changes' => collect(),
        'domains' => collect(), 'migrationRows' => collect(), 'syncOperations' => collect(),
        'metrics' => ['members' => 0, 'errors_7' => 0], 'storageProfile' => null, 'storageDestinations' => collect(),
    ])->render();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET);
    $xpath = new DOMXPath($document);
    $url = route('clubunio.platform.integrations', 19490);
    $entry = $xpath->query('//nav[contains(@class,"platform-tabs")]/a[@data-platform-integrations and @href="'.$url.'"]');
    $assert($entry->length === 1, 'visible_club_navigation_'.$locale);
    $assert(trim($entry->item(0)->textContent) === trans('integrations.title'), 'translated_menu_label_'.$locale);
    $assert($xpath->query('//*[@data-platform-panel="monitoring"]//a[contains(@class,"cu-platform-action-card") and @href="'.$url.'"]')->length === 1, 'overview_quick_action_'.$locale);
    $assert($xpath->query('//a[@data-platform-section="monitoring" and @aria-current="page"]')->length === 1, 'existing_overview_selection_preserved_'.$locale);
    $page = app(App\ClubUnio\Services\PlatformReactPresentation::class)->page($html, $request);
    $assert(str_contains(json_encode($page, JSON_THROW_ON_ERROR), 'data-platform-integrations'), 'react_protocol_keeps_navigation_'.$locale);
}
$assert(Illuminate\Support\Facades\Http::recorded()->isEmpty(), 'no_external_requests');
echo json_encode(['ok' => true, 'rollback' => true, 'count' => count($checks), 'checks' => $checks,
    'authentication' => 'synthetic console rendering', 'database_writes' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
