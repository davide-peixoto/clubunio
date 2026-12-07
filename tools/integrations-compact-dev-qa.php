<?php
/** DEV read-only rendering acceptance; no interactive login or provider request. */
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
$actor = (new App\ClubUnio\Models\Account)->forceFill(['id' => 900001, 'display_name' => 'Synthetic layout acceptance', 'active' => true]);
$tenant = App\ClubUnio\Models\Tenant::findOrFail(19490);
$providers = app(App\ClubUnio\Integrations\IntegrationCatalog::class)->all();
$connections = App\ClubUnio\Integrations\IntegrationConnection::where('tenant_id', 19490)->where('mode', 'simulation')->get()->keyBy('provider');
$paymentRouting = app(App\ClubUnio\Integrations\PaymentRouting::class)->configuration(19490);
$sandboxAvailable = class_exists(App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)
    && app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate::class)->enabled();
$sandboxConnections = $sandboxAvailable ? app(App\ClubUnio\Integrations\Payments\Sandbox\SandboxConnectionService::class)->configuration(19490) : [];
$sandboxRouting = $sandboxAvailable ? app(App\ClubUnio\Integrations\PaymentRouting::class)->configuration(19490, 'sandbox') : null;
$installed = true;
$paymentEventsInstalled = true;
$paymentEventCounts = [];
$paymentEventRows = [];
foreach (['stripe', 'payrexx'] as $provider) {
    $paymentEventCounts[$provider] = ['total' => 0, 'review' => 0, 'pending' => 0];
    $paymentEventRows[$provider] = collect();
}
$checks = [];
$assert = function ($ok, $label) use (&$checks) { if (! $ok) throw new LogicException($label); $checks[] = $label; };
foreach (['de', 'en'] as $locale) {
    app()->setLocale($locale);
    $request = Illuminate\Http\Request::create('https://dev.clubunio.ch/platform/tenants/19490/integrations', 'GET');
    $request->setLaravelSession(app('session')->driver());
    app()->instance('request', $request);
    app('url')->setRequest($request);
    $html = view('clubunio.platform.integrations', compact('actor', 'tenant', 'providers', 'connections', 'installed',
        'paymentRouting', 'paymentEventsInstalled', 'paymentEventCounts', 'paymentEventRows', 'sandboxAvailable',
        'sandboxConnections', 'sandboxRouting') + ['errors' => new Illuminate\Support\ViewErrorBag])->render();
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET);
    $xpath = new DOMXPath($document);
    $sandboxClass = 'contains(concat(" ",normalize-space(@class)," ")," cu-integrations-sandbox ")';
    $outsideSandbox = 'not(ancestor::details['.$sandboxClass.'])';
    $assert($xpath->query('//details[contains(@class,"cu-integrations-routing") and '.$outsideSandbox.']')->length === 4, 'four_compact_purposes_'.$locale);
    $assert($xpath->query('//details[contains(@class,"cu-integrations-routing") and @open]')->length === 0, 'routing_forms_initially_collapsed_'.$locale);
    $assert($xpath->query('//details[contains(@class,"cu-integrations-provider") and '.$outsideSandbox.']')->length === 7, 'seven_compact_providers_'.$locale);
    $assert($xpath->query('//details[contains(@class,"cu-integrations-provider") and @open]')->length === 0, 'provider_forms_initially_collapsed_'.$locale);
    $assert($xpath->query('//details[contains(@class,"cu-integrations-diagnostics") and @open]')->length === 0, 'diagnostics_initially_collapsed_'.$locale);
    $assert($xpath->query('//form[@data-payment-routing-form and '.$outsideSandbox.']')->length === 4, 'routing_forms_preserved_'.$locale);
    if ($sandboxAvailable) {
        $assert($xpath->query('//details['.$sandboxClass.' and not(@open)]')->length === 1, 'existing_sandbox_preserved_and_collapsed_'.$locale);
        $assert($xpath->query('//details['.$sandboxClass.']//form[not(.//input[@name="mode" and @value="sandbox"])]')->length === 0, 'sandbox_mode_preserved_'.$locale);
        $assert($xpath->query('//input[@type="password" and @value!=""]')->length === 0, 'credentials_never_rendered_'.$locale);
    }
    foreach (['payments', 'accounting'] as $category) {
        $assert(str_contains($html, trans('integrations.connection_groups.'.$category)), 'translated_category_'.$category.'_'.$locale);
    }
    $page = app(App\ClubUnio\Services\PlatformReactPresentation::class)->page($html, $request);
    $assert(count(array_filter($page['styles'], fn ($url) => str_contains($url, 'clubunio-integrations.css'))) === 1, 'react_navigation_loads_scoped_styles_'.$locale);
    $assert(str_contains(json_encode($page, JSON_THROW_ON_ERROR), 'cu-integrations-routing'), 'react_keeps_disclosures_'.$locale);
}
$assert(Illuminate\Support\Facades\Http::recorded()->isEmpty(), 'no_external_requests');
echo json_encode(['ok' => true, 'rollback' => true, 'count' => count($checks), 'checks' => $checks,
    'authentication' => 'synthetic console rendering', 'database_writes' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
