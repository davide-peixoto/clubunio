<?php

// Native runtime QA: real FK tables and service, synthetic positive IDs, outer rollback.
use App\ClubUnio\Mobile\{MobilePushFcm, MobilePushOutbox};
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\{ClubhouseRequestNotifications, ClubhouseReservationAccess};
use Illuminate\Support\Facades\{Crypt, DB, Event, Http, Mail, Notification, Queue};
use Illuminate\Support\Str;

if (PHP_SAPI !== 'cli' || realpath(getcwd()) !== realpath(dirname(__DIR__))) {
    fwrite(STDERR, "Run from the application root.\n"); exit(1);
}
$target = $argv[1] ?? '';
if (! in_array($target, ['dev', 'stage'], true)) {
    fwrite(STDERR, "Usage: php tools/clubhouse-notifications-qa.php dev|stage\n"); exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = DB::connection('clubunio');
$identity = $db->getDriverName() === 'pgsql'
    ? $db->selectOne('SELECT current_database() AS db, current_user AS role, current_schema() AS schema') : null;
$urls = ['dev' => 'https://dev.clubunio.ch', 'stage' => 'https://stage.clubunio.com'];
if (! $identity || $identity->db !== 'clubunio_'.$target || $identity->role !== 'clubunio_'.$target.'_app'
    || $identity->schema !== 'clubunio' || (new Tenant)->getTable() !== 'clubunio.tenants'
    || config('app.url') !== $urls[$target] || $db->transactionLevel() !== 0) {
    fwrite(STDERR, "Refused: exact DEV/Stage app role, URL and normalized runtime source required.\n"); exit(1);
}
$serviceSource = file_get_contents((new ReflectionClass(ClubhouseRequestNotifications::class))->getFileName());
if (! str_contains($serviceSource, "'clubunio.clubhouse_request_events as e'")) {
    fwrite(STDERR, "Refused: notification source must use the reviewed normalized source alias.\n"); exit(1);
}
$httpCalls = 0;
Http::fake(function () use (&$httpCalls) { $httpCalls++; throw new LogicException('HTTP forbidden during notification QA'); });
$mail = new class(app('mail.manager')) extends Illuminate\Support\Testing\Fakes\MailFake {
    public function outgoingCount(): int { return count($this->mailables) + count($this->queuedMailables); }
};
Mail::swap($mail);
$notifications = Notification::fake();
Queue::fake(); Event::fake();
config(['clubunio-mobile-push.delivery_enabled' => false,
    'logging.default' => 'null', 'logging.channels.null' => ['driver' => 'monolog', 'handler' => Monolog\Handler\NullHandler::class]]);
$provider = new class {
    public int $calls = 0;
    public function send(...$args): array { $this->calls++; throw new LogicException('FCM forbidden during notification QA'); }
};
$app->instance(MobilePushFcm::class, $provider);
$base = random_int(1500000000, 1900000000);
$tenantIds = [$base, $base + 10];
$accountIds = [$base, $base + 1, $base + 2, $base + 3];
$outbox = new class($tenantIds, $accountIds) {
    public array $calls = [];
    public bool $fail = false;
    public function __construct(private array $tenants, private array $accounts) {}
    public function enqueue(Account $actor, Tenant $tenant, string $kind, int $object, string $key, ?string $createdAt = null): int
    {
        if (! in_array((int) $tenant->id, $this->tenants, true) || ! in_array((int) $actor->id, $this->accounts, true)
            || $kind !== 'clubhouse_request' || $object < 1 || ! preg_match('/^notification:[1-9][0-9]*$/D', $key)) {
            throw new LogicException('Non-synthetic push enqueue rejected');
        }
        if ($this->fail) throw new LogicException('Synthetic enqueue failure');
        $this->calls[] = [$tenant->id, $actor->id, $object, $key];
        return 1;
    }
};
$app->instance(MobilePushOutbox::class, $outbox);
$originalGrammar = $db->getQueryGrammar();
// Only the read alias used by replay/replayAll is scoped. All inserts and FKs stay native.
$db->setQueryGrammar(new class($db, $tenantIds) extends Illuminate\Database\Query\Grammars\PostgresGrammar {
    public function __construct($connection, private array $tenants) { parent::__construct($connection); }
    public function wrapTable($table, $prefix = null)
    {
        if ($table === 'clubunio.clubhouse_request_events as e') {
            return '(SELECT * FROM "clubunio"."clubhouse_request_events" WHERE "tenant_id" IN ('
                .implode(',', array_map('intval', $this->tenants)).')) AS "e"';
        }
        return parent::wrapTable($table, $prefix);
    }
});
$checks = 0;
$assert = function (bool $ok, string $label) use (&$checks): void {
    if (! $ok) throw new LogicException('Failed check: '.$label);
    $checks++;
};
$rejectFk = function (callable $call) use ($db, $assert): void {
    try { $db->transaction($call); }
    catch (Illuminate\Database\QueryException $error) { $assert((string) $error->getCode() === '23503', 'native composite FK rejection'); return; }
    throw new LogicException('Expected native FK failure');
};
$db->beginTransaction();
$failed = false;
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    $assert(! $db->table('clubunio.tenants')->whereIn('id', $tenantIds)->exists()
        && ! $db->table('clubunio.accounts')->whereIn('id', $accountIds)->exists(), 'positive fixture IDs unused');
    foreach ($tenantIds as $tenantId) {
        $db->table('clubunio.tenants')->insert(['id' => $tenantId, 'slug' => 'clubhouse-notification-qa-'.$tenantId, 'name' => 'Synthetic notification QA']);
        $db->table('clubunio.clubhouse_request_statuses')->insert(['tenant_id' => $tenantId, 'code' => 'submitted',
            'label_key' => 'clubhouse_requests.status_submitted', 'sort_order' => 10]);
        $db->table('clubunio.clubhouse_requests')->insert(['id' => $tenantId + 20, 'tenant_id' => $tenantId,
            'source' => 'public', 'kind' => 'inquiry', 'status' => 'submitted', 'people' => 1, 'request_key' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'synthetic-'.$tenantId), 'subject' => 'QA PRIVATE MARKER', 'message' => 'QA PRIVATE MARKER',
            'contact_name' => 'QA PRIVATE MARKER', 'contact_email' => 'qa@example.invalid']);
    }
    foreach ($accountIds as $index => $accountId) {
        $tenantId = $index === 3 ? $tenantIds[1] : $tenantIds[0];
        $db->table('clubunio.accounts')->insert(['id' => $accountId, 'username' => 'notification-qa-'.$accountId.'@example.invalid',
            'display_name' => 'Synthetic QA', 'password' => password_hash(Str::random(50), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $accountId, 'role' => 'trainer', 'portal_enabled' => true]);
        if ($index !== 2) $db->table('clubunio.clubhouse_grants')->insert(['tenant_id' => $tenantId, 'account_id' => $accountId,
            'active' => true, 'requests_write' => true, 'requests_approve' => true]);
    }
    $tenant = Tenant::findOrFail($base);
    $manager = Account::findOrFail($base);
    $revoked = Account::findOrFail($base + 1);
    $reader = Account::findOrFail($base + 2);
    $access = app(ClubhouseReservationAccess::class);
    $assert(! $access->allows($reader, $tenant, 'update') && ! $access->allows($reader, $tenant, 'approve'), 'reader has no staff rights');
    $service = app(ClubhouseRequestNotifications::class);
    $record = function (int $eventId, int $tenantId, string $operation) use ($db, $service): void {
        $db->table('clubunio.clubhouse_request_events')->insert(['id' => $eventId, 'tenant_id' => $tenantId,
            'request_id' => $tenantId + 20, 'actor_id' => null, 'operation' => $operation, 'revision' => 1]);
        $service->recordInTransaction($tenantId, $tenantId + 20, $operation, null, $eventId);
    };
    $record($base + 40, $base, 'created');
    $service->recordInTransaction($base, $base + 20, 'created', null, $base + 40);
    $assert($db->table('clubunio.clubhouse_notification_intents')->where('tenant_id', $base)->count() === 1, 'real intent dedupe');
    $result = $service->replay($base, 20);
    $assert($result === ['completed' => 1, 'failed' => 0], 'real native fanout');
    $assert($db->table('clubunio.clubhouse_notification_recipients')->where('tenant_id', $base)->count() === 2, 'writers only ledger');
    $assert($db->table('clubunio.mobile_inbox')->where('tenant_id', $base)->count() === 2, 'native inbox kind constraint');
    $assert(count($outbox->calls) === 2, 'enqueue intercepted without provider');
    $assert($service->replay($base, 20) === ['completed' => 0, 'failed' => 0] && count($outbox->calls) === 2, 'no duplicate enqueue');
    foreach ($db->table('clubunio.notifications')->where('tenant_id', $base)->get() as $notice) {
        $assert(! str_contains($notice->title.$notice->body, 'QA PRIVATE MARKER') && $notice->object_type === 'clubhouse_request', 'fixed safe presentation');
    }
    $db->table('clubunio.clubhouse_grants')->where('tenant_id', $base)->where('account_id', $base + 1)->update(['active' => false]);
    $record($base + 41, $base, 'reply');
    $assert($service->replay($base, 20) === ['completed' => 1, 'failed' => 0], 'post-revocation replay');
    $assert($db->table('clubunio.clubhouse_notification_recipients')->where('tenant_id', $base)->where('source_event_id', $base + 41)
        ->pluck('account_id')->map(fn ($value) => (int) $value)->all() === [$base], 'revoked grant excluded');
    try { $service->target($revoked, $tenant, $base + 20, false); throw new LogicException('Revoked target allowed'); }
    catch (Symfony\Component\HttpKernel\Exception\HttpException $error) { $assert($error->getStatusCode() === 404, 'fresh target denial'); }
    $rejectFk(fn () => $db->table('clubunio.clubhouse_notification_intents')->insert(['tenant_id' => $base + 10,
        'request_id' => $base + 30, 'source_event_id' => $base + 40, 'operation' => 'created']));
    $record($base + 42, $base + 10, 'created');
    $record($base + 43, $base, 'reply');
    $result = $service->replayAll(1, 20);
    $assert($result['completed'] === 1 && $result['failed'] === 0 && $result['tenants'] === 1, 'real scoped replayAll global budget');
    $result = $service->replayAll(20, 20);
    $assert($result['completed'] === 1 && $result['failed'] === 0, 'remaining synthetic tenant drained');
    $record($base + 44, $base, 'reply');
    $before = $db->table('clubunio.notifications')->where('tenant_id', $base)->count();
    $outbox->fail = true;
    $assert($service->replay($base, 1) === ['completed' => 0, 'failed' => 1], 'native savepoint fanout failure');
    $assert($db->table('clubunio.notifications')->where('tenant_id', $base)->count() === $before, 'partial fanout rolled back');
    $intent = $db->table('clubunio.clubhouse_notification_intents')->where('tenant_id', $base)->where('source_event_id', $base + 44)->first();
    $assert($intent->error_code === 'fanout_failed' && (int) $intent->attempts === 1 && $intent->completed_at === null, 'failure evidence preserved');
    $outbox->fail = false;
    $assert($service->replay($base, 1) === ['completed' => 1, 'failed' => 0], 'failure safely replayed');

    $sessionId = (string) Str::uuid(); $deviceId = (string) Str::uuid(); $bindingId = (string) Str::uuid();
    $db->table('clubunio.mobile_sessions')->insert(['id' => $sessionId, 'account_id' => $base,
        'token_hash' => hash('sha256', Str::random(64)), 'device_name' => 'Synthetic notification QA', 'expires_at' => now()->addHour()->toIso8601String()]);
    $db->table('clubunio.mobile_push_devices')->insert(['id' => $deviceId, 'proof_hash' => hash('sha256', Str::random(64)),
        'app_id' => 'synthetic.notification.qa', 'platform' => 'android', 'origin' => 'https://synthetic.example',
        'token_cipher' => Crypt::encryptString('synthetic-never-sent'), 'token_hash' => hash('sha256', Str::random(64)), 'revision' => 1]);
    $db->table('clubunio.mobile_push_bindings')->insert(['id' => $bindingId, 'device_id' => $deviceId, 'account_id' => $base, 'session_id' => $sessionId, 'revision' => 1]);
    $session = $db->table('clubunio.mobile_sessions')->where('id', $sessionId)->first();
    $service->registerCapabilities($manager, $session, $bindingId, ['clubhouse_request']);
    $assert($service->clientSupports($session, $bindingId, 1, 1), 'real binding/session capability FKs');
    $assert(! $service->clientSupports($session, $bindingId, 2, 1) && ! $service->clientSupports($session, $bindingId, 1, 2), 'stale revisions fail closed');
    $rejectFk(function () use ($db, $bindingId, $deviceId, $sessionId, $base) {
        $db->table('clubunio.clubhouse_push_capabilities')->where('binding_id', $bindingId)->delete();
        $db->table('clubunio.clubhouse_push_capabilities')->insert(['binding_id' => $bindingId, 'account_id' => $base + 2,
            'device_id' => $deviceId, 'session_id' => $sessionId, 'device_revision' => 1, 'binding_revision' => 1]);
    });
    $assert($service->clientSupports($session, $bindingId, 1, 1), 'FK rejection savepoint preserves proof');
    $service->registerCapabilities($manager, $session, $bindingId, []);
    $assert(! $service->clientSupports($session, $bindingId, 1, 1), 'legacy registration clears proof');
    $assert($db->table('clubunio.mobile_push_outbox')->whereIn('tenant_id', $tenantIds)->count() === 0, 'no real push outbox writes');
    $assert($httpCalls === 0 && $provider->calls === 0 && $mail->outgoingCount() === 0 && $notifications->sentNotifications() === [], 'zero outbound');
} catch (Throwable $error) {
    fwrite(STDERR, 'Clubhouse notifications QA failed: '.$error::class.' in '.basename($error->getFile()).' at line '.$error->getLine()."\n");
    $failed = true;
} finally {
    while ($db->transactionLevel() > 0) $db->rollBack();
    $db->setQueryGrammar($originalGrammar);
}
$assert(! $db->table('clubunio.tenants')->whereIn('id', $tenantIds)->exists()
    && ! $db->table('clubunio.accounts')->whereIn('id', $accountIds)->exists(), 'all synthetic fixtures rolled back');
if ($failed) exit(1);
echo json_encode(['target' => $target, 'checks' => $checks, 'rolled_back' => true, 'outbound' => 0,
    'enqueue_stub_calls' => count($outbox->calls), 'replay_all_scope' => 'synthetic source alias only'], JSON_THROW_ON_ERROR)."\n";
