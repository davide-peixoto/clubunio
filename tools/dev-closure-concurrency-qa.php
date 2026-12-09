<?php

// Two independent PostgreSQL backends. Schema-only QA database, no live records.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'clubunio_dev_closure_qa_20261201') exit(2);
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'Concurrency QA failed: '.$error::class.' in '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
});

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ClubhouseHours, ClubhouseRequestNotifications, ClubhouseRequestService, ClubhouseReservationService};
use Illuminate\Support\Facades\{DB, Event, Http, Mail, Notification, Queue};
use Illuminate\Support\Str;

$qa = $argv[1];
$case = ($argv[2] ?? '') === 'automatic' ? 'automatic' : 'clubhouse';
if (config('database.connections.clubunio.database') !== 'clubunio_dev' || config('app.url') !== 'https://dev.clubunio.ch') exit(2);
config(['database.connections.clubunio.database' => $qa]);
DB::purge('clubunio');
$db = DB::connection('clubunio');
$identity = $db->selectOne('SELECT current_database() AS db,current_user AS role');
if ($identity->db !== $qa || $identity->role !== 'clubunio_dev_app' || (new Tenant)->getTable() !== 'clubunio.tenants') exit(2);
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
Event::fake([App\ClubUnio\Events\ClubhouseRequestChanged::class]);
$app->instance(ClubhouseRequestNotifications::class, new class extends ClubhouseRequestNotifications {
    public function recordInTransaction(int $tenantId, int $requestId, string $operation, ?int $actorId, int $eventId): void {}
});
stream_set_timeout(STDIN, 20);

if (($argv[2] ?? '') === 'worker') {
    $input = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $db->beginTransaction();
    try {
        $db->statement("SET LOCAL statement_timeout='20s'");
        $db->statement("SET LOCAL lock_timeout='15s'");
        $tenant = Tenant::findOrFail($input['tenant']); $actor = Account::findOrFail($input['actor']);
        echo json_encode(['ready' => true, 'pid' => $db->selectOne('SELECT pg_backend_pid() AS pid')->pid])."\n"; flush();
        if (trim((string) fgets(STDIN)) !== 'go') throw new LogicException('Missing parent trigger');
        if ($input['hold']) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            echo "locked\n"; flush();
            if (trim((string) fgets(STDIN)) !== 'release') throw new LogicException('Missing lock release');
        }
        try {
            if ($input['case'] === 'automatic') {
                config(['automatic_planning.enabled' => true, 'automatic_planning.tenant_ids' => [$tenant->id]]);
                app(App\ClubUnio\Services\AutomaticTeamPlanningService::class)->configure($actor, $tenant, $input['request'],
                    ['enabled' => true, 'revision' => 0, 'command_key' => $input['command_key']]);
            } else {
                app(ClubhouseRequestService::class)->action($actor, $tenant, $input['request'], 'confirm', ['revision' => 1]);
            }
            $status = 200;
        } catch (Illuminate\Validation\ValidationException) { $status = 422;
        } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { $status = $error->getStatusCode(); }
        $db->commit();
        echo json_encode(['status' => $status])."\n";
    } finally { while ($db->transactionLevel()) $db->rollBack(); }
    exit;
}

$tag = 'concurrency-qa-'.bin2hex(random_bytes(8));
$fixtures = $db->transaction(function () use ($db, $tag, $case): array {
    if (! $db->table('clubunio.account_roles')->where('code', 'admin')->exists()) {
        $db->table('clubunio.account_roles')->insert(['code' => 'admin', 'name' => 'Synthetic administrator', 'description' => 'Isolated concurrency fixture']);
    }
    $tid = $db->table('clubunio.tenants')->insertGetId(['name' => 'Synthetic race QA', 'slug' => $tag]);
    $aid = $db->table('clubunio.accounts')->insertGetId(['username' => $tag.'@example.invalid', 'display_name' => 'Synthetic race',
        'password' => password_hash(Str::random(48), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tid, 'account_id' => $aid, 'role' => 'admin']);
    if ($case === 'automatic') {
        $season = $db->table('clubunio.seasons')->insertGetId(['tenant_id' => $tid, 'name' => 'Synthetic race', 'active' => true]);
        $team = $db->table('clubunio.teams')->insertGetId(['tenant_id' => $tid, 'name' => 'Synthetic race', 'active' => true]);
        $assignment = $db->table('clubunio.team_seasons')->insertGetId(['tenant_id' => $tid, 'team_id' => $team,
            'season_id' => $season, 'label' => 'Synthetic race', 'active' => true]);
        return ['tenant' => $tid, 'actor' => $aid, 'requests' => [$assignment, $assignment]];
    }
    $db->table('clubunio.clubhouse_settings')->insert(['tenant_id' => $tid, 'public_enabled' => false, 'timezone' => 'Europe/Zurich']);
    $tenant = Tenant::findOrFail($tid); $actor = Account::findOrFail($aid);
    $resource = app(ClubhouseReservationService::class)->saveResource($actor, $tenant, null, ['revision' => 0,
        'name_de' => 'Synthetic room', 'name_en' => 'Synthetic room', 'capacity' => 10, 'exclusive' => false, 'active' => true, 'requestable' => true]);
    $day = now('Europe/Zurich')->addDays(2)->toDateString();
    app(ClubhouseHours::class)->save($actor, $tenant, null, ['title' => 'Synthetic opening', 'starts_on' => $day, 'ends_on' => $day,
        'weekdays' => [], 'intervals' => [['start' => '18:00', 'end' => '22:00', 'overnight' => false]], 'active' => true]);
    $requests = [];
    for ($i = 0; $i < 2; $i++) {
        $requests[] = app(ClubhouseRequestService::class)->create($actor, $tenant, ['request_key' => (string) Str::uuid(),
            'kind' => 'reservation', 'resource_id' => $resource['id'], 'people' => 6, 'subject' => 'Synthetic race '.$i,
            'message' => 'Synthetic', 'contact_name' => 'Synthetic', 'contact_email' => 'qa@example.invalid', 'contact_phone' => null,
            'starts_at' => Carbon\CarbonImmutable::parse($day.' 18:00', 'Europe/Zurich')->toIso8601String(),
            'ends_at' => Carbon\CarbonImmutable::parse($day.' 20:00', 'Europe/Zurich')->toIso8601String()])['id'];
    }
    return ['tenant' => $tid, 'actor' => $aid, 'requests' => $requests];
});

$processes = [];
$read = function ($stream): string {
    $ready = [$stream]; $write = $except = [];
    if (! stream_select($ready, $write, $except, 25)) throw new RuntimeException('Worker response deadline');
    $line = fgets($stream);
    if ($line === false) throw new RuntimeException('Worker ended before response');
    return trim($line);
};
try {
    foreach ($fixtures['requests'] as $index => $request) {
        $process = proc_open([PHP_BINARY, __FILE__, $qa, 'worker'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname(__DIR__));
        if (! is_resource($process)) throw new RuntimeException('Cannot start independent PHP worker');
        $processes[] = [$process, $pipes];
        fwrite($pipes[0], json_encode(['tenant' => $fixtures['tenant'], 'actor' => $fixtures['actor'], 'request' => $request,
            'hold' => $index === 0, 'case' => $case, 'command_key' => (string) Str::uuid()])."\n"); fflush($pipes[0]);
        $ready[$index] = json_decode($read($pipes[1]), true, flags: JSON_THROW_ON_ERROR);
    }
    if ($ready[0]['pid'] === $ready[1]['pid']) throw new LogicException('Workers share a database backend');
    fwrite($processes[0][1][0], "go\n"); fflush($processes[0][1][0]);
    if ($read($processes[0][1][1]) !== 'locked') throw new LogicException('First worker did not lock tenant');
    fwrite($processes[1][1][0], "go\n"); fflush($processes[1][1][0]);
    $blocked = false;
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $activity = $db->selectOne('SELECT wait_event_type FROM pg_stat_activity WHERE pid=?', [$ready[1]['pid']]);
        if ($activity?->wait_event_type === 'Lock') { $blocked = true; break; }
        usleep(100000);
    }
    if (! $blocked) throw new LogicException('No observed PostgreSQL lock contention');
    fwrite($processes[0][1][0], "release\n"); fflush($processes[0][1][0]);
    $a = json_decode($read($processes[0][1][1]), true, flags: JSON_THROW_ON_ERROR);
    $b = json_decode($read($processes[1][1][1]), true, flags: JSON_THROW_ON_ERROR);
    if ($case === 'automatic') {
        $rows = $db->table('clubunio.automatic_team_planning_settings')->where('tenant_id', $fixtures['tenant'])->get();
        $oneWinner = $rows->count() === 1 && (int) $rows->first()->revision === 1 && $rows->first()->enabled
            && $db->table('clubunio.automatic_team_planning_events')->where('tenant_id', $fixtures['tenant'])->count() === 1;
    } else {
        $oneWinner = $db->table('clubunio.clubhouse_requests')->where('tenant_id', $fixtures['tenant'])->where('status', 'confirmed')->count() === 1;
    }
    if ($a['status'] !== 200 || $b['status'] !== 422 || ! $oneWinner) throw new LogicException('Concurrent invariant was not enforced');
    echo json_encode(['database' => $qa, 'case' => $case, 'independent_backends' => true, 'lock_contention_observed' => true,
        'first_status' => $a['status'], 'second_status' => $b['status'], 'one_winner' => true,
        'business_rows_copied' => 0, 'provider_calls' => false, 'synthetic_tenant' => $fixtures['tenant']])."\n";
} finally {
    foreach ($processes as [$process, $pipes]) {
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        $status = proc_get_status($process);
        if ($status['running']) proc_terminate($process);
        proc_close($process);
    }
}
