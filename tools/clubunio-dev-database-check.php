<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\DashboardService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Private FastCGI-socket probe, never install under public/ or expose via HTTP.
if (PHP_SAPI !== 'fpm-fcgi' || ! in_array($_SERVER['CLUBUNIO_DB_PROBE_MODE'] ?? '', ['baseline', 'reuse', 'live'], true)
    || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'INTERNAL') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error): void {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['error' => $error::class, 'file' => basename($error->getFile()), 'line' => $error->getLine(),
        'check' => $error instanceof RuntimeException && $error->getFile() === __FILE__ ? $error->getMessage() : 'Private log required']);
});
if (config('app.url') !== 'https://dev.clubunio.ch'
    || config('clubunio.connection.database') !== 'clubunio_dev') {
    throw new RuntimeException('DEV-only diagnostic');
}
Http::preventStrayRequests();
Http::fake(fn () => throw new RuntimeException('External request forbidden'));
Mail::fake();
Queue::fake();
Notification::fake();
$mode = $_SERVER['CLUBUNIO_DB_PROBE_MODE'];
$reuse = $mode !== 'baseline';
if ($mode === 'live') {
    if (! config('clubunio-dev-database.enabled', false)) {
        throw new RuntimeException('Live DEV opt-in is not enabled');
    }
} else {
    config(['clubunio-dev-database.enabled' => $reuse]);
}
$db = DB::connection('clubunio');
$start = hrtime(true);
$pdo = $db->getPdo();
$connectionMs = (hrtime(true) - $start) / 1e6;
$state = $db->selectOne("SELECT pg_backend_pid() AS backend, current_schema() AS schema,
    current_user AS role, current_setting('application_name') AS application,
    to_regclass('pg_temp.clubunio_reuse_probe') IS NULL AS clean_temp");
if ($state->schema !== 'clubunio' || $state->role !== 'clubunio_dev_app' || ! $state->clean_temp
    || ($reuse && $state->application !== 'clubunio-dev-reuse-v1')) {
    throw new RuntimeException('Session isolation check failed');
}
$result = ['mode' => $mode, 'worker' => getmypid(), 'backend' => $state->backend,
    'connect_ms' => round($connectionMs, 2), 'persistent' => $pdo->getAttribute(PDO::ATTR_PERSISTENT),
    'schema_ok' => true, 'clean_session' => true];
$db->beginTransaction();
$db->statement('SET TRANSACTION READ ONLY');
try {
    $tenant = Tenant::where('slug', 'sv-sissach')->sole();
    $actor = Account::where('username', 'davide.peixoto@svsissach.ch')->sole();
    $start = hrtime(true);
    $overview = app(DashboardService::class)->overview($actor, $tenant);
    $result['overview_ms'] = round((hrtime(true) - $start) / 1e6, 2);
    $result['overview_hash'] = hash('sha256', json_encode($overview, JSON_THROW_ON_ERROR));
    $budget = $db->selectOne("SELECT current_setting('max_connections')::int AS max_connections,
        (SELECT count(*) FROM pg_stat_activity) AS connections,
        (SELECT rolconnlimit FROM pg_roles WHERE rolname=current_user) AS role_limit");
    $result['budget'] = (array) $budget;
    // Parameter handling is deliberately unchanged, including hostile values.
    $binding = "O'Reilly \\ ? ; DROP TABLE members; --";
    $result['bindings_ok'] = $db->selectOne('SELECT CAST(? AS text) AS value', [$binding])->value === $binding;
    $missingActor = new Account;
    $missingActor->forceFill(['id' => -1, 'active' => true]);
    $foreignTenant = clone $tenant;
    $foreignTenant->id = -1;
    foreach (['missing_actor' => [$missingActor, $tenant], 'foreign_tenant' => [$actor, $foreignTenant]] as $name => $args) {
        try {
            app(DashboardService::class)->overview(...$args);
            throw new RuntimeException('Unauthorized read was allowed');
        } catch (HttpException $error) {
            if ($error->getStatusCode() !== 403) {
                throw $error;
            }
            $result[$name.'_denied'] = true;
        }
    }
} finally {
    $db->rollBack();
}

if ($reuse) {
    $db->statement('CREATE TEMP TABLE clubunio_reuse_probe (id integer)');
    $db->statement('SET search_path TO public');
    $db->statement("SET application_name TO 'clubunio-dirty-probe'");
    // Reacquire inside a process too: an abandoned transaction must be rolled back.
    $pdo->beginTransaction();
    $again = app('db.connector.pgsql')->connect($db->getConfig());
    $clean = $again->query("SELECT pg_backend_pid() AS backend, current_schema() AS schema,
        current_setting('application_name') AS application,
        to_regclass('pg_temp.clubunio_reuse_probe') IS NULL AS clean_temp")->fetch(PDO::FETCH_OBJ);
    $result['reset_ok'] = ! $again->inTransaction() && $clean->backend === $state->backend
        && $clean->schema === 'clubunio' && $clean->application === 'clubunio-dev-reuse-v1' && $clean->clean_temp;
    if (! $result['reset_ok']) {
        throw new RuntimeException('Rollback/discard check failed');
    }
    if (($_SERVER['CLUBUNIO_DB_PROBE_DIRTY'] ?? '') === '1') {
        // Explicit stress run only: leave session-local state for the next request.
        $again->exec('CREATE TEMP TABLE clubunio_reuse_probe (id integer)');
        $again->exec('SET search_path TO public');
        $again->exec("SET application_name TO 'clubunio-dirty-probe'");
    }
}

header('Content-Type: application/json');
echo json_encode($result, JSON_THROW_ON_ERROR);
