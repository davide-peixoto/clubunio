<?php

// Run from the reviewed, schema-normalized DEV/Stage application as its runtime user.
// Native business QA only: no DDL, external storage, provider calls or committed fixtures.
use App\ClubUnio\Mobile\MalwareScanner;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ClubhouseAccess;
use App\ClubUnio\Services\ClubhouseMenuContent;
use App\ClubUnio\Services\ClubhouseMenuImports;
use App\ClubUnio\Services\ClubhouseMenus;
use App\ClubUnio\Services\OpenAiModels;
use App\ClubUnio\Services\TenantDocumentStorage;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (PHP_SAPI !== 'cli' || realpath(getcwd()) !== realpath(dirname(__DIR__))) {
    fwrite(STDERR, "Run from the application root.\n");
    exit(1);
}
$target = $argv[1] ?? '';
if (! in_array($target, ['dev', 'stage'], true)) {
    fwrite(STDERR, "Usage: php tools/clubhouse-imports-qa.php dev|stage\n");
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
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
Http::preventStrayRequests();
$httpStub = fn () => throw new LogicException('Outbound HTTP forbidden during import QA');
Http::fake(function ($request) use (&$httpStub) {
    return $httpStub($request);
});
$mail = new class(app('mail.manager')) extends MailFake
{
    public function recordedCount(): int
    {
        return count($this->mailables) + count($this->queuedMailables);
    }
};
Mail::swap($mail);
$notifications = Notification::fake();
$queue = Queue::fake();
Event::fake();
config(['clubunio-tenant-ai.enabled' => true, 'clubunio-tenant-ai.clubhouse.model' => OpenAiModels::TEXT,
    'clubunio-tenant-ai.clubhouse.pdf_models' => [OpenAiModels::TEXT],
    'clubunio-tenant-ai.clubhouse.image_models' => [OpenAiModels::TEXT]]);
$id = -random_int(1100000000, 1900000000);
$tenantIds = [$id, $id + 10];
$storage = new class($tenantIds) extends TenantDocumentStorage
{
    public array $objects = [];

    public int $writes = 0;

    public function __construct(private array $qaTenants) {}

    private function guard(Tenant $tenant): void
    {
        if (! in_array((int) $tenant->id, $this->qaTenants, true)) {
            throw new LogicException('Storage fake refuses non-fixture tenant');
        }
    }

    public function active(Tenant $tenant): ?object
    {
        $this->guard($tenant);

        return (object) ['provider' => 'azure'];
    }

    public function folder(Tenant $tenant, string $namespace, int $objectId): string
    {
        $this->guard($tenant);
        if ($namespace !== 'clubhouse_import' || $objectId < 1) {
            throw new LogicException('Unexpected QA namespace');
        }

        return 'clubunio/clubhouse_import/'.$tenant->id.'/'.$objectId.'/';
    }

    public function put(Tenant $tenant, string $folder, string $filename, string $bytes, string $mime): void
    {
        $this->guard($tenant);
        if (! preg_match('~^clubunio/clubhouse_import/'.preg_quote((string) $tenant->id, '~').'/[1-9][0-9]*/$~D', $folder)
            || ! self::storedFilename($filename, 'clubhouse_import')) {
            throw new LogicException('Unexpected QA storage locator');
        }
        $this->objects[$tenant->id.'|'.$folder.$filename] = $bytes;
        $this->writes++;
    }

    public function read(Tenant $tenant, string $folder, string $filename): string
    {
        $this->guard($tenant);

        return $this->objects[$tenant->id.'|'.$folder.$filename] ?? throw new LogicException('Missing synthetic original');
    }
};
$app->instance(TenantDocumentStorage::class, $storage);
$scanner = new class implements MalwareScanner
{
    public function scan(string $bytes): array
    {
        return ['clean' => true, 'version' => 'synthetic-native-qa'];
    }
};
$app->instance(MalwareScanner::class, $scanner);
$checks = 0;
$lastCheck = 'initialization';
$assert = function (bool $ok, string $label) use (&$checks, &$lastCheck): void {
    $lastCheck = $label;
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
$httpError = HttpException::class;
$validation = ValidationException::class;
$queryError = QueryException::class;
$uploads = [];
$pdf = new FPDF;
$pdf->AddPage();
$pdf->SetFont('Helvetica', '', 12);
$pdf->Cell(100, 10, 'Synthetic QA soup CHF 8.50');
$pdfBytes = $pdf->Output('S');
$upload = function (string $bytes, string $name = 'synthetic-menu.pdf') use (&$uploads): UploadedFile {
    $handle = tmpfile();
    if ($handle === false || fwrite($handle, $bytes) !== strlen($bytes)) {
        throw new LogicException('Private QA upload unavailable');
    }
    $uploads[] = $handle;

    return new UploadedFile(stream_get_meta_data($handle)['uri'], $name, 'application/pdf', null, true);
};
$content = ['version' => 1, 'sections' => [['title' => 'Synthetic lunch', 'items' => [
    ['name' => '<script>synthetic-only</script>', 'description' => null, 'price_chf' => '8.50', 'allergens' => [], 'dietary' => []],
    ['name' => 'Unpriced source item', 'description' => 'No invented amount', 'price_chf' => null, 'allergens' => [], 'dietary' => []],
]]]];
$fakeCalls = 0;
$responseHook = null;
$providerMode = 'completed';
$httpStub = function ($request) use (&$fakeCalls, &$responseHook, &$providerMode, $content) {
    $fakeCalls++;
    if ($request->url() === 'https://api.openai.com/v1/files' && $request->method() === 'POST') {
        return Http::response(['id' => 'file_synthetic_qa']);
    }
    if ($request->url() === 'https://api.openai.com/v1/files/file_synthetic_qa' && $request->method() === 'DELETE') {
        return Http::response([], 200);
    }
    if ($request->url() !== 'https://api.openai.com/v1/responses' || $request->method() !== 'POST') {
        throw new LogicException('Unrecognized HTTP request forbidden');
    }
    if ($providerMode === 'uncertain') {
        throw new ConnectionException('Synthetic timeout; never expose this message');
    }
    if ($responseHook !== null) {
        $responseHook();
    }

    return Http::response(['id' => 'resp_synthetic_qa', 'status' => 'completed', 'usage' => ['input_tokens' => 100, 'output_tokens' => 100],
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($content, JSON_THROW_ON_ERROR)]]]]]);
};
$db->beginTransaction();
try {
    $db->statement("SET LOCAL statement_timeout='20s'");
    $db->statement("SET LOCAL lock_timeout='3s'");
    foreach ($tenantIds as $tenantId) {
        $db->table('clubunio.tenants')->insert(['id' => $tenantId, 'name' => 'Synthetic clubhouse imports QA', 'slug' => 'clubhouse-imports-qa-'.abs($tenantId)]);
        $db->table('clubunio.clubhouse_settings')->insert(['tenant_id' => $tenantId, 'public_enabled' => false, 'timezone' => 'Europe/Zurich']);
    }
    foreach ([$id => 'admin', $id + 1 => 'trainer'] as $accountId => $role) {
        $db->table('clubunio.accounts')->insert(['id' => $accountId, 'username' => 'clubhouse-imports-'.abs($accountId).'@example.invalid',
            'display_name' => 'Synthetic import QA', 'password' => password_hash(Str::random(50), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $id, 'account_id' => $accountId, 'role' => $role, 'portal_enabled' => true]);
    }
    // The second tenant shares the actor solely to test row scoping independently of access denial.
    $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $id + 10, 'account_id' => $id, 'role' => 'admin', 'portal_enabled' => true]);
    $tenant = Tenant::findOrFail($id);
    $other = Tenant::findOrFail($id + 10);
    $admin = Account::findOrFail($id);
    $manager = Account::findOrFail($id + 1);
    $project = 'proj_synthetic_qa_'.abs($id);
    $keyHash = hash('sha256', 'synthetic-local-only-'.abs($id));
    $db->table('clubunio.tenant_ai_connections')->insert(['tenant_id' => $id, 'mode' => 'own', 'project_id' => $project,
        'encrypted_key' => Crypt::encryptString('synthetic-local-only-not-a-provider-key'), 'key_hash' => $keyHash,
        'enabled' => true, 'privacy_reviewed' => true, 'monthly_limit_microusd' => 10000000,
        'verified_fingerprint' => hash('sha256', $project.'|'.$keyHash), 'revision' => 1]);
    $menus = app(ClubhouseMenus::class);
    $imports = app(ClubhouseMenuImports::class);
    $access = app(ClubhouseAccess::class);
    $today = now('Europe/Zurich')->toDateString();
    $menuInput = ['title_de' => 'Synthetische QA', 'title_en' => 'Synthetic QA', 'body_de' => null, 'body_en' => null,
        'valid_from' => $today, 'valid_until' => $today, 'channels' => ['web', 'app']];
    $newMenu = fn () => $menus->save($admin, $tenant, null, $menuInput);
    $menu = $newMenu();
    $file = $upload($pdfBytes);
    $a = $imports->startImport($admin, $tenant, $menu, 1, $file);
    $assert($a['state'] === 'queued' && $fakeCalls === 0, 'upload durable before worker without HTTP');
    $assert($storage->writes === 1 && count($storage->objects) === 1, 'one private in-memory original');
    $assert($imports->startImport($admin, $tenant, $menu, 1, $file)['id'] === $a['id'] && $storage->writes === 1, 'source hash replay idempotent');
    $assert(! isset($a['folder'], $a['filename']), 'no storage locators in status');
    $assert($db->table('clubunio.clubhouse_menu_imports')->where('id', $a['id'])->value('sha256') === hash('sha256', $pdfBytes), 'source hash retained');
    // Always tenant-bound: never process another application's pending imports.
    $assert($imports->processNext($id), 'synthetic tenant worker processed');
    $a = $imports->importStatus($admin, $tenant, $a['id']);
    $assert($a['state'] === 'review' && app(ClubhouseMenuContent::class)->equals($a['content'], $content), 'native JSONB extraction review roundtrip');
    $assert($fakeCalls === 3 && ! $imports->processNext($id), 'one fake upload response cleanup and no retry');
    $assert($db->table('clubunio.tenant_ai_usage')->where('tenant_id', $id)->where('task', 'clubhouse')->where('state', 'completed')->count() === 1, 'native usage task constraint and ledger');
    $assert(! $menus->get($admin, $tenant, $menu)['is_live'], 'extraction never publishes');
    $applied = $imports->applyImport($admin, $tenant, $menu, 1, $a['id'], $content);
    $assert($applied['revision'] === 2 && $applied['status'] === 'draft' && ! $applied['is_live'], 'review applies only to draft');
    $assert($imports->applyImport($admin, $tenant, $menu, 1, $a['id'], $content)['revision'] === 2, 'apply replay idempotent');
    $shape = $db->selectOne('SELECT jsonb_typeof(structured_content) AS root, jsonb_typeof(structured_content->\'sections\') AS sections FROM clubunio.clubhouse_menus WHERE id=?', [$menu]);
    $assert($shape->root === 'object' && $shape->sections === 'array', 'native structured JSONB shape');
    $menus->transition($admin, $tenant, $menu, 2, 'publish');
    $changedContent = $content;
    $changedContent['sections'][0]['items'][0]['price_chf'] = '9.50';
    $menus->save($admin, $tenant, $menu, $menuInput + ['revision' => 3, 'structured_content' => $changedContent]);
    $published = collect($menus->published($tenant, 'web'))->firstWhere('id', $menu);
    $assert(app(ClubhouseMenuContent::class)->equals($published['structured_content'], $content)
        && app(ClubhouseMenuContent::class)->equals($menus->get($admin, $tenant, $menu)['structured_content'], $changedContent), 'published snapshot independent of draft');
    $assert($published['structured_content']['sections'][0]['items'][1]['price_chf'] === null, 'unknown price stays JSON null');
    $html = view('clubunio.clubhouse.structured-content', ['structuredContent' => $content])->render();
    $assert(! str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;'), 'public structured output escaped');
    $reject(fn () => app(ClubhouseMenuContent::class)->validate($content + ['html' => '<script>bad</script>']), $validation);
    $reject(fn () => $imports->importStatus($admin, $other, $a['id']), RecordNotFoundException::class);
    $reject(fn () => $imports->applyImport($admin, $other, $menu, 1, $a['id'], $content), RecordNotFoundException::class);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_menu_imports')->where('id', $a['id'])->update(['tenant_id' => $other->id])), $queryError);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_menu_imports')->where('id', $a['id'])->update(['actor_id' => $id + 50])), $queryError);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_menu_imports')->where('id', $a['id'])->update(['state' => 'invented'])), $queryError);
    $reject(fn () => $db->transaction(fn () => $db->table('clubunio.clubhouse_menu_imports')->where('id', $a['id'])->update(['size_bytes' => 0])), $queryError);
    $download = $imports->original($admin, $tenant, $a['id']);
    $assert(str_contains($download->headers->get('Content-Disposition'), 'attachment') && $download->headers->get('X-Content-Type-Options') === 'nosniff', 'controlled original attachment');
    $db->table('clubunio.clubhouse_grants')->insert(['tenant_id' => $id, 'account_id' => $manager->id, 'active' => true, 'menus_write' => true]);
    $assert($access->allows($manager, $tenant, 'menus.write') && ! $access->allows($manager, $tenant, 'menus.publish'), 'writer not publisher');
    $revokedMenu = $newMenu();
    $revoked = $imports->startImport($manager, $tenant, $revokedMenu, 1, $upload($pdfBytes));
    $responseHook = fn () => $db->table('clubunio.clubhouse_grants')->where('tenant_id', $id)->where('account_id', $manager->id)->update(['active' => false]);
    $imports->processNext($id);
    $responseHook = null;
    $revoked = $imports->importStatus($admin, $tenant, $revoked['id']);
    $assert($revoked['state'] === 'attention' && $revoked['error_code'] === 'authorization_revoked', 'late result rechecks revoked right');
    $assert($menus->get($admin, $tenant, $revokedMenu)['structured_content'] === null, 'revoked result never applied');
    $reject(fn () => $imports->applyImport($manager, $tenant, $revokedMenu, 1, $revoked['id'], $content), $httpError, 403);
    $staleMenu = $newMenu();
    $stale = $imports->startImport($admin, $tenant, $staleMenu, 1, $upload($pdfBytes));
    $responseHook = fn () => $menus->save($admin, $tenant, $staleMenu, $menuInput + ['revision' => 1]);
    $imports->processNext($id);
    $responseHook = null;
    $assert($imports->importStatus($admin, $tenant, $stale['id'])['state'] === 'stale', 'late result rechecks menu revision');
    $reject(fn () => $imports->applyImport($admin, $tenant, $staleMenu, 2, $stale['id'], $content), $httpError, 409);
    $uncertainMenu = $newMenu();
    $uncertain = $imports->startImport($admin, $tenant, $uncertainMenu, 1, $upload($pdfBytes));
    $providerMode = 'uncertain';
    $imports->processNext($id);
    $providerMode = 'completed';
    $uncertain = $imports->importStatus($admin, $tenant, $uncertain['id']);
    $assert($uncertain['state'] === 'attention' && $uncertain['metadata']['error']['stage'] === 'gateway', 'uncertain provider has safe metadata');
    $before = $fakeCalls;
    $assert(! $imports->processNext($id) && $before === $fakeCalls, 'uncertain provider never retried');
    $reject(fn () => $imports->startImport($admin, $tenant, $uncertainMenu, 1, $upload($pdfBytes."\n")), $httpError, 409);
    $leaseMenu = $newMenu();
    $lease = $imports->startImport($admin, $tenant, $leaseMenu, 1, $upload($pdfBytes));
    $db->table('clubunio.clubhouse_menu_imports')->where('id', $lease['id'])->update(['state' => 'running', 'claim_token' => (string) Str::uuid(), 'lease_until' => now()->subMinute()]);
    $assert(! $imports->processNext($id) && $before === $fakeCalls, 'expired claim never re-enters provider');
    $assert($imports->importStatus($admin, $tenant, $lease['id'])['error_code'] === 'provider_uncertain', 'expired claim needs reconciliation');
    $budgetMenu = $newMenu();
    $budget = $imports->startImport($admin, $tenant, $budgetMenu, 1, $upload($pdfBytes));
    $db->table('clubunio.tenant_ai_connections')->where('tenant_id', $id)->update(['monthly_limit_microusd' => 1]);
    $imports->processNext($id);
    $assert($before === $fakeCalls && $imports->importStatus($admin, $tenant, $budget['id'])['error_code'] === 'budget_or_quota', 'budget gate before fake file upload');
    $assert($db->table('clubunio.clubhouse_events')->where('tenant_id', $id)->where('operation', 'import_applied')->count() === 1, 'one apply audit');
    $assert($db->table('clubunio.clubhouse_events')->where('tenant_id', $id)->where('operation', 'import_attention')->count() >= 3, 'failure facts audited');
    $assert(! str_contains(json_encode($uncertain, JSON_THROW_ON_ERROR), 'never expose this message'), 'provider messages absent from status');
    $assert($mail->recordedCount() === 0 && $notifications->sentNotifications() === [] && $queue->pushedJobs() === [], 'no mail notification or queue dispatch');
} catch (Throwable $error) {
    fwrite(STDERR, 'Clubhouse imports QA failed: '.$error::class.' at line '.$error->getLine().'; last check: '.$lastCheck."\n");
    $failed = true;
} finally {
    while ($db->transactionLevel() > 0) {
        $db->rollBack();
    }
    foreach ($uploads as $handle) {
        fclose($handle);
    }
    $storage->objects = [];
}
$assert(! $db->table('clubunio.tenants')->whereIn('id', $tenantIds)->exists(), 'tenant fixtures rolled back');
$assert(! $db->table('clubunio.accounts')->whereIn('id', [$id, $id + 1])->exists(), 'account fixtures rolled back');
$assert(! $db->table('clubunio.clubhouse_menu_imports')->whereIn('tenant_id', $tenantIds)->exists(), 'import fixtures rolled back');
$assert(! $db->table('clubunio.tenant_ai_usage')->whereIn('tenant_id', $tenantIds)->exists(), 'usage fixtures rolled back');
if (isset($failed)) {
    exit(1);
}
echo json_encode(['target' => $target, 'checks' => $checks, 'rolled_back' => true, 'real_outbound' => 0,
    'synthetic_http_calls' => $fakeCalls, 'synthetic_storage_writes' => $storage->writes], JSON_THROW_ON_ERROR)."\n";
