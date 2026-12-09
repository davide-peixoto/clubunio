<?php

// Operator-only DEV runner. Never expose through HTTP or place plans below webroot.
declare(strict_types=1);

const BILLING_ROOT = '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1';
const BILLING_PLANS = '/root/clubunio-billing-migration-20261130';

final class BillingRunnerRefusal extends RuntimeException {}

function billingJson(array $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

function billingRequire(bool $condition, string $code): void
{
    if (! $condition) throw new BillingRunnerRefusal($code);
}

function billingDirectory(): void
{
    billingRequire(! is_link(BILLING_PLANS), 'unsafe_plan_directory');
    if (! is_dir(BILLING_PLANS)) billingRequire(mkdir(BILLING_PLANS, 0700), 'plan_directory_failed');
    $stat = lstat(BILLING_PLANS);
    billingRequire($stat !== false && $stat['uid'] === 0 && ($stat['mode'] & 0777) === 0700, 'unsafe_plan_directory');
}

function billingWrite(string $path, array $value): void
{
    $temporary = BILLING_PLANS.'/tmp-'.bin2hex(random_bytes(16));
    $stream = fopen($temporary, 'xb');
    billingRequire($stream !== false, 'artifact_open_failed');
    try {
        $bytes = billingJson($value).PHP_EOL;
        billingRequire(fwrite($stream, $bytes) === strlen($bytes) && fflush($stream), 'artifact_write_failed');
    } finally {
        fclose($stream);
    }
    billingRequire(rename($temporary, $path), 'artifact_publish_failed');
}

function billingRead(string $path): array
{
    billingRequire(dirname($path) === BILLING_PLANS && preg_match('/\Aplan-[a-f0-9]{32}\.json\z/D', basename($path)) === 1, 'invalid_plan_path');
    billingRequire(! is_link($path) && is_file($path) && realpath($path) === $path, 'unsafe_plan_file');
    $stat = lstat($path);
    billingRequire($stat !== false && $stat['uid'] === 0 && ($stat['mode'] & 0777) === 0600 && $stat['size'] <= 20_000_000, 'unsafe_plan_file');
    return json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
}

function billingCounts(array $pages): array
{
    $counts = []; $reasons = [];
    foreach ($pages as $page) {
        foreach ($page['counts'] as $key => $count) $counts[$key] = ($counts[$key] ?? 0) + $count;
        foreach ($page['rows'] as $row) $reasons[$row['reason']] = ($reasons[$row['reason']] ?? 0) + 1;
    }
    ksort($counts); ksort($reasons);
    return ['counts' => $counts, 'reasons' => $reasons];
}

function billingSnapshot($db, callable $work): mixed
{
    $db->beginTransaction();
    try {
        $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
        $db->statement("SET LOCAL statement_timeout = '30s'");
        return $work();
    } finally {
        $db->rollBack();
    }
}

$stage = 'guard'; $completed = 0; $lock = null;
try {
    billingRequire(PHP_SAPI === 'cli' && PHP_OS_FAMILY === 'Linux' && function_exists('posix_geteuid') && posix_geteuid() === 0, 'root_linux_cli_required');
    $runnerStat = lstat(__FILE__);
    billingRequire(realpath('/var/www/svs-laravel/current') === BILLING_ROOT
        && __FILE__ === '/root/run-representative-billing-migration.php' && realpath(__FILE__) === __FILE__
        && ! is_link(__FILE__) && $runnerStat !== false && $runnerStat['uid'] === 0
        && ($runnerStat['mode'] & 0777) === 0600, 'reviewed_private_runner_required');
    $args = array_slice($argv, 1); $mode = array_shift($args);
    billingRequire(in_array($mode, ['--preview', '--apply', '--verify'], true), 'explicit_mode_required');
    $options = [];
    foreach ($args as $arg) {
        billingRequire(preg_match('/\A--(plan|plan-hash)=(.+)\z/D', $arg, $parts) === 1 && ! isset($options[$parts[1]]), 'invalid_argument');
        $options[$parts[1]] = $parts[2];
    }
    billingRequire($mode === '--preview' ? $options === [] : isset($options['plan'], $options['plan-hash']) && count($options) === 2, 'plan_approval_required');
    umask(0077);
    $stage = 'bootstrap';
    require BILLING_ROOT.'/vendor/autoload.php';
    $app = require BILLING_ROOT.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $db = Illuminate\Support\Facades\DB::connection('clubunio');
    billingRequire($db->getDriverName() === 'pgsql' && $db->getDatabaseName() === 'clubunio_dev'
        && config('app.url') === 'https://dev.clubunio.ch'
        && $db->selectOne('SELECT current_database() AS name')->name === 'clubunio_dev', 'exact_dev_required');
    billingRequire(! config('clubunio-representatives.enabled', false), 'representatives_must_remain_disabled');
    billingRequire(is_string(config('app.key')) && config('app.key') !== '', 'application_key_required');
    $stage = 'actor';
    $tenant = App\ClubUnio\Models\Tenant::findOrFail(4);
    $actor = App\ClubUnio\Models\Account::whereKey(19)->where('active', true)->where('api_only', false)
        ->whereRaw('lower(trim(username)) = ?', ['davide.peixoto@svsissach.ch'])->firstOrFail();
    $service = app(App\ClubUnio\Services\LegacyBillingRecipientMigrationService::class);
    // preview/apply enforce fresh office membership and members.update, without render snapshots.
    $pins = ['operator_runner' => hash_file('sha256', __FILE__)];
    foreach (['app/ClubUnio/Services/LegacyBillingRecipientMigrationService.php',
        'app/ClubUnio/Services/BackofficeReadContext.php', 'app/ClubUnio/Services/ModulePermissionService.php',
        'app/ClubUnio/Services/ParentAccessPolicy.php', 'app/ClubUnio/Services/ParentAccessService.php',
        'app/ClubUnio/Services/RepresentativeService.php', 'app/ClubUnio/Services/MemberBillingRecipientService.php',
        'app/ClubUnio/Services/BexioBillingRecipientService.php'] as $file) {
        billingRequire(is_file(BILLING_ROOT.'/'.$file), 'required_code_missing');
        $pins[$file] = hash_file('sha256', BILLING_ROOT.'/'.$file);
    }
    $day = now('Europe/Zurich')->toDateString();
    $sign = fn (array $payload) => hash_hmac('sha256', billingJson($payload), config('app.key'));
    billingDirectory();
    $lock = fopen(BILLING_PLANS.'/runner.lock', 'c');
    billingRequire($lock !== false && flock($lock, LOCK_EX | LOCK_NB), 'another_runner_active');
    $stage = 'preview';
    if ($mode === '--preview') {
        $pages = billingSnapshot($db, function () use ($service, $actor, $tenant, $day) {
            $pages = []; $cursor = 0;
            do {
                billingRequire(count($pages) < 100, 'page_bound_exceeded_no_complete_plan');
                $page = $service->preview($actor, $tenant, $cursor, 100);
                billingRequire($page['evaluated_on'] === $day, 'day_changed');
                foreach ($page['rows'] as &$row) unset($row['reason_label']);
                unset($row);
                $pages[] = $page;
                billingRequire(! $page['has_more'] || is_int($page['next_after_id']) && $page['next_after_id'] > $cursor, 'cursor_did_not_advance');
                $cursor = $page['next_after_id'] ?? $cursor;
            } while ($page['has_more']);
            return $pages;
        });
        $payload = ['version' => 1, 'tenant_id' => 4, 'actor_id' => 19, 'database' => 'clubunio_dev',
            'release' => BILLING_ROOT, 'evaluated_on' => $day, 'code_sha256' => $pins, 'pages' => $pages];
        $approval = $sign($payload);
        $path = BILLING_PLANS.'/plan-'.bin2hex(random_bytes(16)).'.json';
        billingWrite($path, ['payload' => $payload, 'approval_hash' => $approval]);
        echo billingJson(['mode' => 'preview', 'complete' => true, 'plan' => $path, 'plan_hash' => $approval,
            'pages' => count($pages), 'next_cursor' => end($pages)['next_after_id'], 'has_more' => false,
            'representatives_enabled' => false] + billingCounts($pages)).PHP_EOL;
    } else {
        $stage = 'validate_manifest';
        $manifest = billingRead($options['plan']); $payload = $manifest['payload'];
        billingRequire(preg_match('/\A[a-f0-9]{64}\z/D', $options['plan-hash']) === 1
            && hash_equals($sign($payload), $options['plan-hash'])
            && hash_equals($manifest['approval_hash'], $options['plan-hash']), 'manifest_approval_mismatch');
        billingRequire($payload['version'] === 1 && $payload['tenant_id'] === 4 && $payload['actor_id'] === 19
            && $payload['database'] === 'clubunio_dev' && $payload['release'] === BILLING_ROOT
            && $payload['evaluated_on'] === $day && $payload['code_sha256'] === $pins, 'manifest_context_changed');
        $pages = $payload['pages'];
        billingRequire(count($pages) >= 1 && count($pages) <= 100, 'invalid_page_count');
        $stage = 'preflight_all_pages';
        billingSnapshot($db, function () use ($pages, $service, $actor, $tenant) {
            $cursor = 0;
            foreach ($pages as $index => $page) {
                billingRequire($page['scope'] === ['after_id' => $cursor, 'limit' => 100]
                    && $page['has_more'] === ($index < count($pages) - 1), 'invalid_page_chain');
                $current = $service->preview($actor, $tenant, $cursor, 100);
                billingRequire(hash_equals($page['plan_hash'], $current['plan_hash']) && $current['counts']['conflict'] === 0, 'source_changed_or_conflict');
                $cursor = $page['next_after_id'] ?? $cursor;
            }
        });
        $results = []; $verification = [];
        foreach ($pages as $page) {
            $stage = $mode === '--apply' ? 'apply_page' : 'verify_page';
            billingRequire(now('Europe/Zurich')->toDateString() === $day && ! config('clubunio-representatives.enabled', false), 'runtime_context_changed');
            if ($mode === '--apply') {
                $results[] = $service->apply($actor, $tenant, $page['plan_hash'], $page['scope']['after_id'], 100);
                $completed++;
            }
            $current = billingSnapshot($db, fn () => $service->preview($actor, $tenant, $page['scope']['after_id'], 100));
            billingRequire(hash_equals($page['plan_hash'], $current['plan_hash']), 'post_apply_plan_changed');
            foreach (['self', 'copy', 'reuse', 'review', 'conflict'] as $pending) billingRequire($current['counts'][$pending] === 0, 'not_fully_applied');
            $verification[] = $current;
        }
        $report = ['mode' => substr($mode, 2), 'complete' => true, 'plan_hash' => $options['plan-hash'],
            'pages' => count($pages), 'changed' => array_sum(array_column($results, 'changed')),
            'ledger_created' => array_sum(array_column($results, 'ledger_created')),
            'idempotence_verified_read_only' => true, 'next_cursor' => end($pages)['next_after_id'], 'has_more' => false,
            'representatives_enabled' => false] + billingCounts($verification);
        billingWrite($options['plan'].'.'.substr($mode, 2).'-'.bin2hex(random_bytes(8)).'.json', $report);
        echo billingJson($report).PHP_EOL;
    }
} catch (Throwable $error) {
    $code = $error instanceof BillingRunnerRefusal ? $error->getMessage() : 'operation_failed';
    fwrite(STDERR, json_encode(['error' => $code, 'stage' => $stage, 'committed_pages_this_run' => $completed,
        'exception' => $error::class, 'source' => basename($error->getFile()), 'line' => $error->getLine()], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
} finally {
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
}
