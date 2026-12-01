<?php

// Explicit DEV-only render gate. No provider calls or persistent test records.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'dev') exit(1);
$root = '/var/www/svs-laravel/current';
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Pages\ClubhouseRequests;
use App\ClubUnio\Services\ActiveTenant;
use App\Livewire\ClubUnio\ClubhouseRequestsWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\{DB, Event, Http, Mail, Queue, View};
use Livewire\Livewire;

$db = DB::connection('clubunio');
$identity = $db->selectOne('SELECT current_database() AS name, current_user AS role');
if ($identity->name !== 'clubunio_dev' || $identity->role !== 'clubunio_dev_app'
    || config('app.url') !== 'https://dev.clubunio.ch' || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
Http::fake(fn () => throw new LogicException('HTTP forbidden during render check'));
Mail::fake(); Queue::fake(); Event::fake();
$step = 'component alias';
$checks = 0;
$id = -random_int(1100000000, 1900000000);
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='25s'");
    if (! Livewire::new('clubunio.clubhouse-requests-workspace') instanceof ClubhouseRequestsWorkspace) {
        throw new LogicException('Blade alias resolves incorrectly');
    }
    $checks++;
    $step = 'synthetic context';
    $db->table('clubunio.tenants')->insert(['id' => $id, 'name' => 'Synthetic request render', 'slug' => 'clubhouse-alias-'.abs($id)]);
    $db->table('clubunio.accounts')->insert(['id' => $id, 'username' => 'clubhouse-alias-'.abs($id).'@example.invalid',
        'display_name' => 'Synthetic render', 'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $id, 'account_id' => $id, 'role' => 'admin', 'portal_enabled' => true]);
    $tenant = Tenant::findOrFail($id);
    $actor = Account::findOrFail($id);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));
    Filament::auth()->setUser($actor);
    Filament::setTenant($tenant, isQuiet: true);
    $session = $app['session']->driver('array');
    $session->start();
    $request = Illuminate\Http\Request::create('https://dev.clubunio.ch/clubhouse-requests');
    $request->setLaravelSession($session);
    $request->setUserResolver(fn ($guard = null) => in_array($guard, [null, 'clubunio'], true) ? $actor : null);
    $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/clubhouse-requests', fn () => null))->name('filament.clubunio.pages.clubhouse-requests'));
    $app->instance('request', $request);
    View::share('errors', new Illuminate\Support\ViewErrorBag);
    app(ActiveTenant::class)->select($request, $tenant);
    Filament::bootCurrentPanel();
    foreach (['de', 'en'] as $locale) {
        $step = 'page including named workspace '.$locale;
        $app->setLocale($locale);
        $html = (string) Livewire::mount(ClubhouseRequests::class);
        if (strlen($html) < 500 || ! str_contains($html, trans('clubhouse_requests.new_request'))) {
            throw new LogicException('Page render is incomplete');
        }
        $checks++;
    }
} catch (Throwable $error) {
    fwrite(STDERR, $step.': '.$error::class.' in '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    $failed = true;
} finally {
    while ($db->transactionLevel() > 0) $db->rollBack();
}
if ($db->table('clubunio.tenants')->where('id', $id)->exists()) exit(3);
if (isset($failed)) exit(4);
echo json_encode(['target' => 'dev', 'render_checks' => $checks, 'test_records_rolled_back' => true, 'outbound' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
