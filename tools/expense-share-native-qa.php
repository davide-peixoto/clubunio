<?php

// Exact migration/trigger contract on disposable tables in an explicitly named release copy.
// Never accepts a live database. Provider access and deliveries are disabled.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev', 'stage', 'prod'], true)) exit(2);
$root = realpath($argv[1] ?? ''); $environment = $argv[2];
$expectedRoot = $environment === 'dev' ? realpath('/var/www/svs-laravel/current') : '/home/runcloud/webapps/ClubUnio'.ucfirst($environment);
$copy = getenv('CLUBUNIO_EXPENSE_COPY_QA') ?: '';
if (! $root || $root !== $expectedRoot || ! preg_match('/^clubunio_expense_qa_[a-f0-9]{8}$/', $copy)) {
    fwrite(STDERR, "Explicit native QA root/copy identity required\n"); exit(2);
}
require $root.'/vendor/autoload.php';
$overlay = $argv[3] ?? null;
if ($overlay) {
    // Candidate classes must execute on the disposable copy, not the older live runtime.
    spl_autoload_register(function (string $class) use ($overlay): void {
        if (!str_starts_with($class, 'App\\ClubUnio\\')) return;
        $path = $overlay.'/'.str_replace('\\', '/', lcfirst($class)).'.php';
        if (is_file($path)) require $path;
    }, true, true);
}
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\{DB, Http, Mail, Notification, Queue};

$db = DB::connection('clubunio');
$identity = $db->selectOne('SELECT current_database() AS db,current_user AS role');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== $copy || $identity->db !== $copy
    || $identity->role !== 'userunio' || ! function_exists('posix_geteuid') || posix_geteuid() !== 0
    || getenv('CLUBUNIO_EXPENSE_COPY_ROLE') !== '1') {
    fwrite(STDERR, "Copy-only privileged transport rejected\n"); exit(2);
}
$role = 'clubunio_'.$environment.'_app';
$schema = 'expense_share_qa_'.bin2hex(random_bytes(6));
$checks = []; $failed = false; $secondary = null;
$assert = function ($ok, string $name) use (&$checks): void { if (! $ok) throw new LogicException($name); $checks[] = $name; };
$expectSqlState = function (callable $action, string $expected, string $name) use ($assert): void {
    try { $action(); throw new LogicException($name.' accepted unexpectedly'); }
    catch (Illuminate\Database\QueryException $error) { $assert((string) ($error->errorInfo[0] ?? '') === $expected, $name); }
};
Http::preventStrayRequests(); Mail::fake(); Notification::fake(); Queue::fake();
try {
    $db->unprepared('CREATE SCHEMA '.$schema);
    $base = <<<'SQL'
CREATE TABLE qa.tenants(id bigint PRIMARY KEY,slug text);
CREATE TABLE qa.expense_types(id bigint PRIMARY KEY,tenant_id bigint,legacy_id bigint,amount_source text,UNIQUE(tenant_id,id));
CREATE TABLE qa.expense_statuses(id bigint PRIMARY KEY,tenant_id bigint,code text,UNIQUE(tenant_id,id));
CREATE TABLE qa.expenses(id bigint PRIMARY KEY,tenant_id bigint,status_id bigint,active boolean NOT NULL,UNIQUE(tenant_id,id));
CREATE TABLE qa.expense_lines(id bigint PRIMARY KEY,tenant_id bigint,expense_id bigint,expense_type_id bigint,amount numeric,notes text,filename text,active boolean NOT NULL,revision integer,UNIQUE(tenant_id,id));
CREATE TABLE qa.sfv_schedule(tenant_id bigint,match_id bigint,title text,starts_at timestamptz,UNIQUE(tenant_id,match_id));
CREATE TABLE qa.mobile_expense_receipts(id text PRIMARY KEY);
INSERT INTO qa.tenants VALUES(1,'sv-sissach'),(2,'unrelated-club');
INSERT INTO qa.expense_types VALUES(1,1,1,'manual'),(2,1,2,'team_laundry'),(3,2,NULL,'manual');
INSERT INTO qa.expense_statuses VALUES(1,1,'O'),(2,1,'R'),(3,1,'B');
INSERT INTO qa.expenses VALUES(1,1,1,true),(2,1,1,true),(3,1,1,true);
INSERT INTO qa.expense_lines VALUES(1,1,1,1,50,'Grandfathered untouched','legacy.pdf',true,7),(2,1,2,1,50,'Other staff','other.pdf',true,1),(3,1,3,2,25,'Laundry','laundry.pdf',true,1);
INSERT INTO qa.sfv_schedule VALUES(1,123456,'Synthetic home - guest','2026-12-07 18:00:00+01');
SQL;
    $db->unprepared(str_replace('qa.', $schema.'.', $base));
    $before = (array) $db->table($schema.'.expense_lines')->where('id', 1)->first();
    $sourceBefore = (array) $db->table($schema.'.sfv_schedule')->sole();
    $migrationRoot = $argv[3] ?? $root;
    $migrationFile = $migrationRoot.'/database/clubunio/2026_12_07_210000_expense_match_integrity.php';
    if (! is_file($migrationFile)) throw new LogicException('Exact expense migration not present');
    $migration = require $migrationFile;
    $sql = $migration->sql();
    $sqlFingerprint = hash('sha256', $sql);
    // Deployments normalize historical clubora names; exercise exactly the same SQL body.
    $sql = str_replace(['clubora.', 'clubunio.'], $schema.'.', $sql);
    $db->unprepared($sql);
    $expectSqlState(fn () => $db->table($schema.'.mobile_expense_receipts')->insert(['id' => 'incomplete', 'source_kind' => 'text']), '23514', 'source_metadata_pair_required');
    $expectSqlState(fn () => $db->table($schema.'.mobile_expense_receipts')->insert(['id' => 'invalid', 'source_kind' => 'text', 'source_sha256' => 'not-a-digest']), '23514', 'source_digest_format_guarded');
    $assert($db->table($schema.'.expense_match_claims')->count() === 0, 'legacy_rows_not_guessed_or_claimed');
    $after = (array) $db->table($schema.'.expense_lines')->where('id', 1)->first();
    $assert(array_intersect_key($after, $before) === $before, 'legacy_values_and_revision_unchanged');
    $assert($db->table($schema.'.expense_types')->where('id', 1)->value('match_category') === 'referee'
        && $db->table($schema.'.expense_types')->where('id', 2)->value('match_category') === 'laundry'
        && $db->table($schema.'.expense_types')->where('id', 3)->value('match_category') === null, 'deterministic_categories_only');
    $db->unprepared('GRANT USAGE ON SCHEMA '.$schema.' TO '.$role.'; GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA '.$schema.' TO '.$role);
    $db->unprepared('SET ROLE '.$role);
    $assert($db->selectOne('SELECT current_user AS name')->name === $role, 'restricted_app_role');
    config(['database.connections.expense_share_qa_secondary' => config('database.connections.clubunio')]);
    $secondary = DB::connection('expense_share_qa_secondary');
    $secondaryIdentity = $secondary->selectOne('SELECT current_database() AS db,current_user AS role');
    $assert($secondaryIdentity->db === $copy && $secondaryIdentity->role === 'userunio', 'secondary_same_copy_identity');
    $secondary->unprepared('SET ROLE '.$role);
    $secondary->statement("SET lock_timeout='350ms'");
    $secondary->statement("SET statement_timeout='3s'");
    $lines = fn ($connection) => $connection->table($schema.'.expense_lines');
    $headers = fn ($connection) => $connection->table($schema.'.expenses');
    $claims = fn () => $db->table($schema.'.expense_match_claims');
    $db->beginTransaction();
    $lines($db)->where('id', 1)->update(['sfv_match_id' => 123456, 'match_category' => 'referee']);
    $expectSqlState(fn () => $lines($secondary)->where('id', 2)->update(['sfv_match_id' => 123456, 'match_category' => 'referee']), '55P03', 'concurrent_staff_waits_for_first_claim');
    $db->commit();
    $expectSqlState(fn () => $lines($secondary)->where('id', 2)->update(['sfv_match_id' => 123456, 'match_category' => 'referee']), '23505', 'committed_competitor_rejected_atomically');
    $assert($lines($db)->where('id', 2)->value('sfv_match_id') === null && $claims()->count() === 1, 'failed_competitor_leaves_no_partial_line_or_claim');
    $lines($db)->where('id', 3)->update(['sfv_match_id' => 123456, 'match_category' => 'laundry']);
    $assert($claims()->count() === 2, 'independent_laundry_category_allowed');
    $headers($db)->where('id', 1)->update(['status_id' => 3]);
    $assert($claims()->where('category', 'referee')->count() === 1, 'paid_claim_still_blocks');
    $headers($db)->where('id', 1)->update(['status_id' => 2]);
    $assert($claims()->where('category', 'referee')->count() === 0, 'final_rejection_releases_claim');
    $lines($db)->where('id', 2)->update(['sfv_match_id' => 123456, 'match_category' => 'referee']);
    $expectSqlState(fn () => $headers($db)->where('id', 1)->update(['status_id' => 1]), '23505', 'reopening_cannot_reclaim_other_staff_match');
    $assert((int) $headers($db)->where('id', 1)->value('status_id') === 2, 'failed_reopen_preserves_rejected_status');
    $lines($db)->where('id', 2)->update(['active' => false]);
    $headers($db)->where('id', 1)->update(['status_id' => 1]);
    $expectSqlState(fn () => $lines($db)->where('id', 2)->update(['active' => true]), '23505', 'line_reactivation_rechecks_unique_claim');
    $headers($db)->where('id', 1)->update(['active' => false]);
    $lines($db)->where('id', 2)->update(['active' => true]);
    $expectSqlState(fn () => $headers($db)->where('id', 1)->update(['active' => true]), '23505', 'header_reactivation_rechecks_unique_claim');
    $headers($db)->where('id', 1)->update(['status_id' => 2]);
    $headers($db)->where('id', 1)->update(['active' => true]);
    $expectSqlState(fn () => $db->table($schema.'.expense_statuses')->where('id', 2)->update(['code' => 'O']), '23505', 'status_catalogue_recode_cannot_bypass_reacquisition');
    $assert($db->table($schema.'.expense_statuses')->where('id', 2)->value('code') === 'R', 'failed_status_recode_preserves_catalogue');
    $lines($db)->where('id', 2)->update(['expense_id' => 1]);
    $assert($claims()->where('category', 'referee')->count() === 0, 'moving_line_to_rejected_header_releases_claim');
    $lines($db)->where('id', 2)->update(['expense_id' => 2]);
    $assert($claims()->where('category', 'referee')->count() === 1, 'moving_line_to_open_header_reacquires_claim');
    $expectSqlState(fn () => $lines($db)->where('id', 3)->update(['sfv_match_id' => 999999]), '23503', 'unknown_federation_match_fk_rejected');
    $expectSqlState(fn () => $lines($db)->where('id', 3)->update(['match_exception_kind' => 'other']), '23514', 'match_and_exception_database_exclusive');
    $assert((array) $db->table($schema.'.sfv_schedule')->sole() === $sourceBefore, 'federation_source_unchanged');
    $assert(Http::recorded()->isEmpty(), 'no_provider_calls');
    $db->beginTransaction();
    try {
        $tenantId = $db->table('clubunio.tenants')->insertGetId(['slug' => 'native-expense-ai-'.bin2hex(random_bytes(8)), 'name' => 'Synthetic native expense AI']);
        $key = 'sk-native-synthetic-not-a-real-key-'.bin2hex(random_bytes(8));
        $project = 'proj_native_synthetic_'.bin2hex(random_bytes(8)); $keyHash = hash('sha256', $key);
        $db->table('clubunio.tenant_ai_connections')->insert(['tenant_id' => $tenantId, 'mode' => 'own', 'project_id' => $project,
            'encrypted_key' => Illuminate\Support\Facades\Crypt::encryptString($key), 'key_hash' => $keyHash,
            'enabled' => true, 'privacy_reviewed' => true, 'verified_fingerprint' => hash('sha256', $project.'|'.$keyHash),
            'monthly_limit_microusd' => 1_000_000, 'revision' => 1]);
        $tenant = App\ClubUnio\Models\Tenant::findOrFail($tenantId);
        $assert($tenant->getTable() === 'clubunio.tenants', 'native_candidate_schema_alias');
        config(['clubunio-tenant-ai.enabled' => true]);
        app()->instance(App\ClubUnio\Mobile\MalwareScanner::class, new class implements App\ClubUnio\Mobile\MalwareScanner {
            public function scan(string $bytes): array { return ['clean' => true, 'version' => 'native-synthetic-scanner']; }
        });
        $pdf = new FPDF; $pdf->AddPage(); $pdf->SetFont('Helvetica','',12); $pdf->Cell(40,10,'Synthetic receipt CHF 50.00');
        $pdf->AddPage(); $pdf->Cell(40,10,'Second page must never reach provider'); $pdfBytes = $pdf->Output('S');
        $workId = (string) Illuminate\Support\Str::uuid();
        $provider = app(App\ClubUnio\Mobile\OpenAiExpenseOcrProvider::class);
        $document = $provider->document($pdfBytes, 'application/pdf', $workId);
        $reader = new setasign\Fpdi\PdfReader\PdfReader(new setasign\Fpdi\PdfParser\PdfParser(setasign\Fpdi\PdfParser\StreamReader::createByString($document['bytes'])));
        $assert($reader->getPageCount() === 1, 'native_openai_pdf_first_page_only');
        Http::swap(new Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        $attempts = 0;
        Http::fake(function ($request) use (&$attempts) {
            if ($request->method() === 'POST' && $request->url() === 'https://api.openai.com/v1/files') return Http::response(['id' => 'file_native_fixture']);
            if ($request->method() === 'DELETE' && $request->url() === 'https://api.openai.com/v1/files/file_native_fixture') return Http::response(['deleted' => true]);
            if ($request->method() === 'POST' && $request->url() === 'https://api.openai.com/v1/responses') {
                $attempts++;
                return Http::response(['status' => 'completed', 'model' => App\ClubUnio\Mobile\OpenAiExpenseOcrProvider::MODEL,
                    'usage' => ['input_tokens' => 100, 'output_tokens' => 50], 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text',
                        'text' => json_encode(['amount' => '50.00', 'currency' => 'CHF', 'description' => 'Synthetic receipt', 'opponent' => null, 'date' => null, 'sfv_match_id' => null, 'confidence' => .9])]]]]]);
            }
            throw new LogicException('Unexpected synthetic provider URL');
        });
        $authorized = 0;
        $value = $provider->analyze($tenant, $pdfBytes, 'application/pdf', $workId, function () use (&$authorized): void { $authorized++; });
        $assert($attempts === 1 && $authorized >= 3 && $value['suggestion']['Betrag'] === 50.0, 'native_openai_candidate_gateway_executes');
        $assert($value['meta'] === ['provider' => 'openai', 'model' => App\ClubUnio\Mobile\OpenAiExpenseOcrProvider::MODEL, 'pages' => 1, 'schema' => App\ClubUnio\Mobile\OpenAiExpenseOcrProvider::SCHEMA], 'native_openai_explicit_provider_meta');
        $usage = $db->table('clubunio.tenant_ai_usage')->where('tenant_id', $tenantId)->where('id', $workId)->sole();
        $assert($usage->task === 'expense' && $usage->state === 'completed' && (int) $usage->actual_microusd === App\ClubUnio\Services\OpenAiModels::cost(App\ClubUnio\Mobile\OpenAiExpenseOcrProvider::MODEL,100,50), 'native_openai_usage_task_and_cost');
        $calls = Http::recorded();
        $assert($calls->count() === 3 && $calls->filter(fn ($pair) => $pair[0]->method() === 'DELETE')->count() === 1, 'native_openai_remote_file_cleanup');
        $responseRequest = $calls->first(fn ($pair) => $pair[0]->url() === 'https://api.openai.com/v1/responses')[0];
        $assert($responseRequest['store'] === false && $responseRequest->hasHeader('X-Client-Request-Id',$workId)
            && $responseRequest->hasHeader('OpenAI-Project',$project), 'native_openai_privacy_and_stable_request_id');
        foreach ([App\ClubUnio\Mobile\OpenAiExpenseOcrProvider::class, App\ClubUnio\Mobile\OpenAiExpenseOcrWork::class, App\ClubUnio\Services\TenantAiGateway::class] as $candidate) {
            $assert(str_starts_with((new ReflectionClass($candidate))->getFileName(), $overlay.'/'), 'native_candidate_autoload_'.class_basename($candidate));
        }
        $actorId = $db->table('clubunio.accounts')->insertGetId(['username' => 'native-expense-ai-'.bin2hex(random_bytes(8)).'@example.invalid',
            'display_name' => 'Synthetic expense worker', 'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), 'active' => true, 'api_only' => false]);
        $db->table('clubunio.tenant_accounts')->insert(['tenant_id' => $tenantId, 'account_id' => $actorId, 'role' => 'admin', 'portal_enabled' => true]);
        $actor = App\ClubUnio\Models\Account::findOrFail($actorId);
        // Native apps require an OIDC-assured session. Register only this synthetic
        // identity in the copy's in-memory fixture configuration and use the real stamp.
        $syntheticSubject = 'native-expense-qa-'.bin2hex(random_bytes(8));
        config(['clubunio-verein-oidc.enabled' => true, 'clubunio-verein-oidc.mobile_enabled' => true,
            'clubunio-verein-oidc.mobile_mfa_acr' => 'urn:clubunio:native-qa',
            'clubunio-verein-oidc.subjects' => array_merge((array)config('clubunio-verein-oidc.subjects',[]),[$syntheticSubject=>$actorId]),
            'clubunio-security.enabled' => false, 'clubunio-role-mfa.enabled' => false]);
        $federatedStamp = app(App\ClubUnio\Services\KeycloakMobileAssurance::class)->stamp($actor);
        if (!is_string($federatedStamp) || strlen($federatedStamp)!==64) throw new LogicException('Synthetic federated session stamp unavailable');
        $sessionId = (string) Illuminate\Support\Str::uuid(); $sessionSecret = bin2hex(random_bytes(32));
        $db->table('clubunio.mobile_sessions')->insert(['id' => $sessionId, 'account_id' => $actorId, 'token_hash' => hash('sha256',$sessionSecret),
            'device_name' => 'Synthetic native expense worker', 'expires_at' => now()->addDay()->toIso8601String(), 'security_stamp' => $federatedStamp]);
        $draftId = (string) Illuminate\Support\Str::uuid();
        $db->table('clubunio.mobile_expense_receipts')->insert(['id' => $draftId, 'tenant_id' => $tenantId, 'account_id' => $actorId,
            'client_id' => (string) Illuminate\Support\Str::uuid(), 'filename_encrypted' => Illuminate\Support\Facades\Crypt::encryptString('synthetic.pdf'),
            'bytes_encrypted' => Illuminate\Support\Facades\Crypt::encryptString($pdfBytes), 'sha256' => hash('sha256',$pdfBytes),
            'byte_count' => strlen($pdfBytes), 'mime_type' => 'application/pdf', 'state' => 'clean', 'scanner_version' => 'native-synthetic-scanner',
            'scanned_at' => now()->toIso8601String(), 'expires_at' => now()->addDay()->toIso8601String()]);
        config(['clubunio-mobile.native_expenses_enabled' => true, 'clubunio-expense-ocr.provider' => 'openai',
            'clubunio-expense-ocr.openai_enabled' => true, 'clubunio-expense-ocr.dispatch_after_response' => false,
            'clubunio-expense-provenance.enabled' => true, 'clubunio-security.enabled' => false, 'clubunio-role-mfa.enabled' => false]);
        $workerRequest = Illuminate\Http\Request::create('/synthetic-native-worker','POST',server:[
            'HTTP_AUTHORIZATION' => 'Bearer '.$sessionId.'.'.$sessionSecret, 'HTTP_X_CLUBUNIO_MOBILE_FEATURES' => 'expense-ocr-v2']);
        app()->instance('request',$workerRequest);
        $workerInput = ['request_key' => (string) Illuminate\Support\Str::uuid(), 'draft_revision' => 1, 'consent' => true];
        $worker = app(App\ClubUnio\Mobile\OpenAiExpenseOcrWork::class);
        $phase = 'native_worker_enqueue';
        $queued = $worker->execute($actor,$tenant,$draftId,$workerInput);
        $workerRow = $db->table('clubunio.mobile_ai_work')->where('tenant_id',$tenantId)->where('account_id',$actorId)->where('request_key',$workerInput['request_key'])->sole();
        $phase = 'native_worker_process';
        $worker->process($workerRow->id);
        $worker->process($workerRow->id);
        $phase = 'native_worker_read';
        $completed = $worker->execute($actor,$tenant,$draftId,$workerInput);
        $assert($queued['state'] === 'pending' && $completed['state'] === 'succeeded' && $completed['suggestion']['Betrag'] === 50
            && $completed['meta']['mode'] === 'own' && $attempts === 2, 'native_openai_worker_fresh_source');
        $proof = app(App\ClubUnio\Mobile\MobileExpenseOcrProvenance::class)->claim($actor,$tenant,[
            'receipt_token' => $draftId, 'receipt_revision' => 1, 'ocr_source_revision' => 1,
            'ocr_work_id' => $workerRow->id, 'ai_suggested_amount' => '50.00']);
        $assert($proof['suggested_amount'] === '50.0000' && $proof['source_sha256'] === hash('sha256',$pdfBytes)
            && $completed['provenance']['work_id'] === $workerRow->id, 'native_openai_worker_provenance_strict');
    } finally { $db->rollBack(); }
    $assert(!$db->table('clubunio.tenants')->where('id', $tenantId)->exists(), 'native_openai_synthetic_fixture_rolled_back');
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['phase' => $phase ?? 'native_ddl_gateway', 'exception' => $error::class,
        'http_status' => $error instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $error->getStatusCode() : null]).PHP_EOL);
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL); $failed = true;
} finally {
    while ($db->transactionLevel()) $db->rollBack();
    if ($secondary) { try { $secondary->unprepared('RESET ROLE'); } catch (Throwable) {} DB::purge('expense_share_qa_secondary'); }
    $db->unprepared('RESET ROLE');
    $db->unprepared('DROP SCHEMA IF EXISTS '.$schema.' CASCADE');
}
$runtimeSources = [];
foreach (['app/ClubUnio/Services/ExpenseMatchIntegrity.php', 'app/ClubUnio/Services/ExpenseService.php', 'app/ClubUnio/Mobile/SharedExpenseMail.php', 'app/ClubUnio/Mobile/MobileExpenseSharedReceipts.php', 'app/ClubUnio/Mobile/MobileExpenseController.php',
    'app/ClubUnio/Mobile/OpenAiExpenseOcrProvider.php', 'app/ClubUnio/Mobile/OpenAiExpenseOcrWork.php', 'app/ClubUnio/Services/TenantAiGateway.php', 'app/ClubUnio/Services/CatalogService.php'] as $file) {
    $path = ($argv[3] ?? $root).'/'.$file;
    $runtimeSources[$file] = is_file($path) ? hash_file('sha256', $path) : null;
}
echo json_encode(['target' => $environment, 'database' => $copy, 'copy_only' => true, 'migration_sha256' => isset($migrationFile) ? hash_file('sha256', $migrationFile) : null,
    'sql_sha256' => $sqlFingerprint ?? null, 'runtime_sources_sha256' => $runtimeSources,
    'checks' => $checks, 'failed' => (int) $failed, 'scratch_removed' => true, 'provider_calls' => 0, 'outbound_delivery' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
