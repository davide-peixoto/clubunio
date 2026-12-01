<?php

// Read the real DEV team list using a disposable actor inside a rollback transaction.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'dev') exit(2);
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Resources\TeamMaterialResource;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};

$db = DB::connection('clubunio');
$identity = $db->selectOne('SELECT current_database() AS db,current_user AS role');
if ($identity->db !== 'clubunio_dev' || $identity->role !== 'clubunio_dev_app' || config('app.url') !== 'https://dev.clubunio.ch') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
$tag = 'material-render-'.bin2hex(random_bytes(8));
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $actorId = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'@example.invalid', 'display_name' => 'Synthetic render QA',
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
    $tenant = Tenant::where('slug', 'sv-sissach')->findOrFail(4);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenant->id, 'account_id' => $actorId, 'role' => 'admin']);
    $actor = Account::findOrFail($actorId);
    Filament::setCurrentPanel(Filament::getPanel('clubunio'));
    Filament::auth()->setUser($actor); Filament::setTenant($tenant, isQuiet: true);
    $session = $app['session']->driver('array'); $session->start();
    $request = Illuminate\Http\Request::create('https://dev.clubunio.ch/team-materials');
    $request->setLaravelSession($session); $request->setUserResolver(fn () => $actor);
    $app->instance('request', $request); app(App\ClubUnio\Services\ActiveTenant::class)->select($request, $tenant);
    view()->share('errors', new Illuminate\Support\ViewErrorBag);
    $db->enableQueryLog(); $db->flushQueryLog(); $start = microtime(true);
    $choices = TeamMaterialResource::teams('create');
    $queryCount = count($db->getQueryLog()); $db->disableQueryLog();
    if (count($choices) < 400 || $queryCount > 40) throw new LogicException('Native team selection query budget');
    $choiceMs = round((microtime(true) - $start) * 1000, 1);
    $renders = [];
    foreach (['de', 'en'] as $locale) {
        $app->setLocale($locale); $start = microtime(true);
        $html = (string) Livewire\Livewire::mount(App\ClubUnio\Resources\TeamMaterialResource\Pages\ListTeamMaterials::class);
        if (strlen($html) < 1000 || ! str_contains($html, trans('team_material.title'))) throw new LogicException('Incomplete material render');
        $renders[$locale] = round(microtime(true) - $start, 3);
    }
} catch (Throwable $error) { fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL); $failed = true;
} finally { while ($db->transactionLevel()) $db->rollBack(); }
if (isset($failed) || $db->table('clubunio.accounts')->where('username', $tag.'@example.invalid')->exists()) exit(1);
echo json_encode(['target' => 'dev', 'teams' => count($choices), 'choice_queries' => $queryCount, 'choice_ms' => $choiceMs,
    'render_seconds' => $renders, 'rollback' => true, 'provider_calls' => false]).PHP_EOL;
