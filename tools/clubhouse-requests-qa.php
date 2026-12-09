<?php

// Run from a reviewed, schema-normalized application root as its runtime user.
// All fixtures are synthetic and rolled back; this script never applies DDL.
use App\ClubUnio\Events\ClubhouseRequestChanged;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ClubhouseAccess, ClubhouseHours, ClubhouseRequestNotifications, ClubhouseRequestService, ClubhouseReservationAccess, ClubhouseReservationService};
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Facades\{DB, Event, Http, Mail, Notification, Queue};
use Illuminate\Support\Str;

if (PHP_SAPI !== 'cli' || realpath(getcwd()) !== realpath(dirname(__DIR__))) {
    fwrite(STDERR, "Run from the application root.\n");
    exit(1);
}
$target = $argv[1] ?? '';
if (! in_array($target, ['dev', 'stage'], true)) {
    fwrite(STDERR, "Usage: php tools/clubhouse-requests-qa.php dev|stage\n");
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = DB::connection('clubunio');
$identity = $db->getDriverName() === 'pgsql'
    ? $db->selectOne('SELECT current_database() AS db, current_user AS role, current_schema() AS schema') : null;
if (! $identity || $identity->db !== 'clubunio_'.$target || $identity->role !== 'clubunio_'.$target.'_app'
    || $identity->schema !== 'clubunio' || (new Tenant)->getTable() !== 'clubunio.tenants') {
    fwrite(STDERR, "Refused: exact DEV/Stage runtime identity and normalized source required.\n");
    exit(1);
}
$urls = ['dev' => 'https://dev.clubunio.ch', 'stage' => 'https://stage.clubunio.com'];
if (config('app.url') !== $urls[$target] || $db->transactionLevel() !== 0) {
    fwrite(STDERR, "Refused: unexpected application identity or transaction.\n");
    exit(1);
}
$httpCalls = 0;
Http::fake(function () use (&$httpCalls) {
    $httpCalls++;
    throw new LogicException('Outbound HTTP forbidden during clubhouse QA');
});
$mail = new class(app('mail.manager')) extends \Illuminate\Support\Testing\Fakes\MailFake {
    public function outgoingCount(): int { return count($this->mailables) + count($this->queuedMailables); }
};
Mail::swap($mail);
$notifications = Notification::fake();
Queue::fake();
Event::fake([ClubhouseRequestChanged::class]);
// Keep the durable business journal real, but do not create notification recipients.
$intents = new class extends ClubhouseRequestNotifications {
    public int $calls = 0;

    public function recordInTransaction(int $tenantId, int $requestId, string $operation, ?int $actorId, int $eventId): void
    {
        if (DB::connection('clubunio')->transactionLevel() < 1
            || ! DB::connection('clubunio')->table('clubunio.clubhouse_request_events')
                ->where('tenant_id', $tenantId)->where('request_id', $requestId)->where('id', $eventId)->exists()) {
            throw new LogicException('Missing transactional source journal');
        }
        $this->calls++;
    }
};
$app->instance(ClubhouseRequestNotifications::class, $intents);
$checks = 0;
$assert = function (bool $ok, string $label) use (&$checks): void {
    if (! $ok) {
        throw new LogicException('Failed check: '.$label);
    }
    $checks++;
};
$reject = function (callable $call, string $class, ?int $status = null) use ($assert): void {
    try {
        $call();
    } catch (Throwable $error) {
        $assert($error instanceof $class && ($status === null || (method_exists($error, 'getStatusCode') && $error->getStatusCode() === $status)), 'expected rejection');
        return;
    }
    throw new LogicException('Expected operation to fail');
};
$httpError = Symfony\Component\HttpKernel\Exception\HttpException::class;
$validation = Illuminate\Validation\ValidationException::class;
$id = -random_int(1100000000, 1900000000);
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    foreach ([$id, $id + 10] as $tenantId) {
        $db->table('clubunio.tenants')->insert(['id' => $tenantId, 'name' => 'Synthetic clubhouse requests QA', 'slug' => 'clubhouse-requests-qa-'.abs($tenantId)]);
        $db->table('clubunio.clubhouse_settings')->insert(['tenant_id' => $tenantId, 'public_enabled' => false, 'timezone' => 'Europe/Zurich']);
    }
    foreach ([$id => 'admin', $id + 1 => 'trainer'] as $accountId => $role) {
        $db->table('clubunio.accounts')->insert(['id' => $accountId, 'username' => 'clubhouse-requests-'.abs($accountId).'@example.invalid',
            'display_name' => 'Synthetic QA', 'password' => password_hash(Str::random(50), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $id, 'account_id' => $accountId, 'role' => $role, 'portal_enabled' => true]);
    }
    $tenant = Tenant::findOrFail($id);
    $other = Tenant::findOrFail($id + 10);
    $admin = Account::findOrFail($id);
    $manager = Account::findOrFail($id + 1);
    $access = app(ClubhouseReservationAccess::class);
    $planner = app(ClubhouseReservationService::class);
    $service = app(ClubhouseRequestService::class);
    $assert(! $planner->publicAllowed($tenant), 'public disabled by default');
    $resource = $planner->saveResource($admin, $tenant, null, ['revision' => 0, 'name_de' => 'QA room', 'name_en' => 'QA room', 'capacity' => 10, 'exclusive' => false, 'active' => true, 'requestable' => true]);
    $day = Time::now('Europe/Zurich')->addDays(2)->toDateString();
    $start = Time::parse($day.' 18:00', 'Europe/Zurich')->toIso8601String();
    $end = Time::parse($day.' 20:00', 'Europe/Zurich')->toIso8601String();
    app(ClubhouseHours::class)->save($admin, $tenant, null, ['title' => 'Synthetic QA opening', 'starts_on' => $day, 'ends_on' => $day,
        'weekdays' => [], 'intervals' => [['start' => '18:00', 'end' => '22:00', 'overnight' => false]], 'active' => true]);
    $input = ['request_key' => (string) Str::uuid(), 'kind' => 'reservation', 'resource_id' => $resource['id'],
        'starts_at' => $start, 'ends_at' => $end, 'people' => 6, 'subject' => 'Synthetic QA request', 'message' => 'Synthetic only',
        'contact_name' => 'QA contact', 'contact_email' => 'qa@example.invalid', 'contact_phone' => null];
    $a = $service->create($admin, $tenant, $input);
    $assert($service->create($admin, $tenant, $input)['id'] === $a['id'], 'idempotent replay');
    $reject(fn () => $service->create($admin, $tenant, array_replace($input, ['subject' => 'Changed'])), $httpError, 409);
    $b = $service->create($admin, $tenant, array_replace($input, ['request_key' => (string) Str::uuid()]));
    $assert($b['conflicts']['capacity_available'], 'submitted does not occupy');
    $a = $service->action($admin, $tenant, $a['id'], 'confirm', ['revision' => 1]);
    $reject(fn () => $service->action($admin, $tenant, $b['id'], 'confirm', ['revision' => 1]), $validation);
    $assert($service->query($tenant)->where('status', 'confirmed')->count() === 1, 'capacity enforced');
    $reject(fn () => $service->action($admin, $tenant, $a['id'], 'cancel', ['revision' => 1]), $httpError, 409);
    $general = $service->create($admin, $tenant, array_replace($input, ['request_key' => (string) Str::uuid(), 'kind' => 'inquiry', 'resource_id' => null, 'starts_at' => null, 'ends_at' => null]));
    $assert($general['resource_id'] === null && $general['starts_at'] === null, 'nullable inquiry');
    $general = $service->action($admin, $tenant, $general['id'], 'confirm', ['revision' => 1]);
    $assert($general['status'] === 'confirmed' && $general['conflicts'] === null, 'inquiry confirmation does not occupy');
    $reject(fn () => $service->create($admin, $tenant, array_replace($input, ['request_key' => (string) Str::uuid(), 'ends_at' => null])), $validation);
    $reject(fn () => $service->show($admin, $other, $a['id']), $httpError, 403);
    // Real FK rejection is isolated in a savepoint, preserving the outer rollback transaction.
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_requests')->where('id', $b['id'])->update(['tenant_id' => $other->id])), Illuminate\Database\QueryException::class);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_requests')->where('id', $b['id'])->update(['resource_id' => null])), Illuminate\Database\QueryException::class);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_requests')->where('id', $b['id'])->update(['ends_at' => null])), Illuminate\Database\QueryException::class);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_requests')->where('id', $b['id'])->update(['assigned_account_id' => $id + 50])), Illuminate\Database\QueryException::class);
    $db->table('clubunio.clubhouse_grants')->insert(['tenant_id' => $id, 'account_id' => $manager->id, 'active' => true, 'requests_write' => true, 'requests_approve' => true]);
    $assert($access->capabilities($manager, $tenant)['request_approve'], 'explicit manager grant');
    $service->action($manager, $tenant, $b['id'], 'claim', ['revision' => 1]);
    $db->table('clubunio.clubhouse_grants')->where('tenant_id', $id)->update(['active' => false]);
    $assert(! $access->capabilities($manager, $tenant)['request_manage'], 'grant revocation fresh');
    $reject(fn () => $service->action($manager, $tenant, $b['id'], 'confirm', ['revision' => 2]), $httpError, 403);
    $service->action($admin, $tenant, $a['id'], 'cancel', ['revision' => 2]);
    $block = $planner->saveBlock($admin, $tenant, null, ['revision' => 0, 'resource_id' => $resource['id'], 'starts_at' => $start, 'ends_at' => $end, 'reason' => 'Synthetic closure', 'active' => true]);
    $reject(fn () => $service->action($admin, $tenant, $b['id'], 'confirm', ['revision' => 2]), $validation);
    $reject(fn () => $service->create($admin, $tenant, array_replace($input, ['request_key' => (string) Str::uuid()])), $validation);
    $planner->saveBlock($admin, $tenant, $block['id'], array_replace($block, ['active' => false, 'starts_at' => $start, 'ends_at' => $end]));
    app(ClubhouseHours::class)->saveException($admin, $tenant, ['date' => $day, 'closed' => true, 'intervals' => [], 'revision' => 0]);
    $reject(fn () => $service->action($admin, $tenant, $b['id'], 'confirm', ['revision' => 2]), $validation);
    $planner->saveSettings($admin, $tenant, ['revision' => 0, 'requests_public_enabled' => true, 'allow_special_opening_requests' => true,
        'max_people' => 500, 'max_duration_hours' => 24, 'horizon_days' => 365]);
    $assert(! $service->publicAllowed($tenant), 'both public flags required');
    $db->table('clubunio.clubhouse_settings')->where('tenant_id', $id)->update(['public_enabled' => true]);
    $publicInput = array_replace($input, ['request_key' => (string) Str::uuid(), 'kind' => 'inquiry', 'resource_id' => null, 'starts_at' => null, 'ends_at' => null]);
    $receipt = $service->createPublic($tenant, $publicInput);
    $assert($service->createPublic($tenant, $publicInput) === $receipt && ! isset($receipt['message']), 'public idempotent private receipt');
    $assert($db->table('clubunio.clubhouse_request_events')->where('request_id', $receipt['id'])->value('actor_id') === null, 'anonymous audit FK nullable');
    $special = $service->create($admin, $tenant, array_replace($input, ['request_key' => (string) Str::uuid(), 'special_opening_requested' => true]));
    $reject(fn () => $service->action($admin, $tenant, $special['id'], 'confirm', ['revision' => 1]), $validation);
    $special = $service->action($admin, $tenant, $special['id'], 'confirm', ['revision' => 1, 'approve_special_opening' => true, 'special_opening_reason' => 'Synthetic explicit approval']);
    $assert($special['special_opening_approved'], 'explicit special opening approval');
    $assert($intents->calls === $db->table('clubunio.clubhouse_request_events')->where('tenant_id', $id)->whereNotNull('request_id')->count(), 'transactional journal hooks');
    $assert($httpCalls === 0 && $mail->outgoingCount() === 0 && $notifications->sentNotifications() === [], 'no outbound messages');
} catch (Throwable $error) {
    fwrite(STDERR, 'Clubhouse requests QA failed: '.$error::class.' in '.basename($error->getFile()).' at line '.$error->getLine()."\n");
    $failed = true;
} finally {
    while ($db->transactionLevel() > 0) {
        $db->rollBack();
    }
}
$assert(! $db->table('clubunio.tenants')->whereIn('id', [$id, $id + 10])->exists(), 'fixtures rolled back');
if (isset($failed)) {
    exit(1);
}
echo json_encode(['target' => $target, 'checks' => $checks, 'rolled_back' => true, 'outbound' => 0], JSON_THROW_ON_ERROR)."\n";
