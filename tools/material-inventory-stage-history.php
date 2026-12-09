<?php

/** Explicit metadata-only history staging on an installed DEV/Stage or explicitly reviewed PROD release. Never called by installation. */
final class MaterialInventoryStageHistory
{
    public static function hasBusinessEvents(array $events): bool
    {
        foreach (array_keys($events) as $name) {
            // Merely reading an Eloquent model emits these events; listeners are still faked.
            if (! preg_match('/\Aeloquent\.(?:retrieved|booting|booted): [A-Za-z_\\\\][A-Za-z0-9_\\\\]*\z/D', (string) $name)) return true;
        }
        return false;
    }

    private static function writeDiagnostic(string $root, string $target, string $tenant, Throwable $error, ?string $lastSql): void
    {
        // Filesystem warnings must not leak diagnostics through CLI stdout/stderr.
        set_error_handler(static function ($severity, $message, $file, $line) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        try { self::writeDiagnosticFile($root, $target, $tenant, $error, $lastSql); }
        finally { restore_error_handler(); }
    }

    private static function writeDiagnosticFile(string $root, string $target, string $tenant, Throwable $error, ?string $lastSql): void
    {
        $directory = $root.'/storage/app/private';
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Private diagnostic directory unavailable');
        }
        $path = $directory.'/material-inventory-history-error.json';
        if (is_link($path)) throw new RuntimeException('Diagnostic symlink rejected');
        $lock = fopen($directory.'/.material-inventory-history-error.lock', 'c');
        if (! $lock) throw new RuntimeException('Diagnostic lock unavailable');
        $temporary = false;
        try {
            if (! chmod($directory.'/.material-inventory-history-error.lock', 0600) || ! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Diagnostic lock could not be secured');
            }
            $existing = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
            $errors = $existing['errors'] ?? [];
            $sqlError = $error instanceof Illuminate\Database\QueryException;
            $errors[$tenant] = ['at' => gmdate('c'), 'class' => $error::class,
                'message' => $sqlError ? 'Database operation failed; see SQLSTATE and query shape.' : substr($error->getMessage(), 0, 2000),
                'code' => (string) $error->getCode(), 'file' => basename($error->getFile()), 'line' => $error->getLine(),
                'previous_class' => $error->getPrevious() ? $error->getPrevious()::class : null,
                'sqlstate' => $sqlError ? ($error->errorInfo[0] ?? null) : null,
                'query_shape' => $sqlError ? $error->getSql() : $lastSql,
                'trace' => array_map(static fn ($frame) => array_intersect_key($frame, array_flip(['file', 'line', 'class', 'function'])),
                    array_slice($error->getTrace(), 0, 8))];
            $temporary = tempnam($directory, '.material-history-');
            if (! $temporary || ! chmod($temporary, 0600)) throw new RuntimeException('Private diagnostic file unavailable');
            $json = json_encode(['target' => $target, 'errors' => (object) $errors], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
            if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json) || ! rename($temporary, $path)) {
                throw new RuntimeException('Private diagnostic write failed');
            }
            $temporary = false;
            clearstatcache(true, $path);
            if (PHP_OS_FAMILY !== 'Windows' && (fileperms($path) & 0777) !== 0600) throw new RuntimeException('Private diagnostic mode invalid');
        } finally {
            if ($temporary && is_file($temporary)) unlink($temporary);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function assertTarget(string $target, string $driver, string $database, string $role, string $tenantTable, string $url, bool $productionReview = false): void
    {
        $urls = ['dev' => 'https://dev.clubunio.ch', 'stage' => 'https://stage.clubunio.com', 'prod' => 'https://app.clubunio.com'];
        if (! isset($urls[$target]) || ($target === 'prod' && ! $productionReview) || $driver !== 'pgsql' || $database !== 'clubunio_'.$target
            || $role !== 'clubunio_'.$target.'_app' || $tenantTable !== 'clubunio.tenants'
            || rtrim($url, '/') !== $urls[$target]) {
            throw new LogicException('Material history target rejected');
        }
    }

    /** Fail closed if reconciliation starts writing anything beyond its four review metadata columns. */
    public static function assertMetadataQuery(string $sql, array $bindings, int $tenantId): void
    {
        $sql = trim($sql);
        if (preg_match('/\A(?:select\b|savepoint\b|release\s+savepoint\b|rollback\s+to\s+savepoint\b)/i', $sql)) return;
        if (! preg_match('/\Ainsert\s+into\s+"clubunio"\."inventory_legacy_reviews"\s*\(([^)]+)\)\s+values\s*\(\s*\?(?:\s*,\s*\?){3}\s*\)\s+on\s+conflict\s+do\s+nothing\s*\z/i', $sql, $match)) {
            throw new LogicException('Non-metadata write blocked');
        }
        $columns = array_map(static fn ($column) => trim($column, " \t\n\r\0\x0B\""), explode(',', $match[1]));
        $expected = ['tenant_id', 'source_type', 'source_id', 'details'];
        $sorted = $columns;
        sort($sorted);
        sort($expected);
        if ($sorted !== $expected || count($bindings) !== 4) throw new LogicException('Unexpected metadata columns');
        $row = array_combine($columns, array_values($bindings));
        if ((string) $row['tenant_id'] !== (string) $tenantId
            || ! in_array($row['source_type'], ['team_material', 'receipt', 'legacy_receipt'], true)
            || ! ctype_digit((string) $row['source_id']) || (int) $row['source_id'] < 1) {
            throw new LogicException('Metadata tenant or source rejected');
        }
        $details = json_decode($row['details'], true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($details) || ($details['opening_proven'] ?? null) !== false
            || ($details['strategy'] ?? null) !== 'count_actual_custody_not_sum_receipts') {
            throw new LogicException('Opening stock is not established by historical evidence');
        }
    }

    public static function main(array $arguments): int
    {
        $target = $arguments[1] ?? '';
        $productionReview = $target === 'prod' && ($arguments[2] ?? '') === '--reviewed-production-20261202';
        if (PHP_SAPI !== 'cli' || ! in_array($target, ['dev', 'stage', 'prod'], true) || count($arguments) !== ($productionReview ? 3 : 2) || ($target === 'prod' && ! $productionReview)) {
            fwrite(STDERR, "Usage: php tools/material-inventory-stage-history.php dev|stage\n");
            return 2;
        }
        $root = dirname(__DIR__);
        if (getcwd() !== realpath($root)) {
            fwrite(STDERR, "Run from the installed application root.\n");
            return 2;
        }
        $reports = [];
        $failed = 0;
        $skipped = 0;
        $diagnosticsFailed = 0;
        $targetVerified = false;
        $lastSql = null;
        try {
            require $root.'/vendor/autoload.php';
            $app = require $root.'/bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $db = Illuminate\Support\Facades\DB::connection('clubunio');
            if ($db->getDriverName() !== 'pgsql' || $db->transactionLevel() !== 0) throw new LogicException('Clean PostgreSQL runtime required');
            $identity = $db->selectOne('SELECT current_database() AS database, current_user AS role');
            self::assertTarget($target, $db->getDriverName(), $identity->database, $identity->role,
                (new App\ClubUnio\Models\Tenant)->getTable(), (string) config('app.url'), $productionReview);
            $targetVerified = true;
            $httpAttempts = 0;
            Illuminate\Support\Facades\Http::fake(static function () use (&$httpAttempts) {
                $httpAttempts++;
                throw new LogicException('Outbound HTTP forbidden');
            });
            Illuminate\Support\Facades\Http::preventStrayRequests();
            Illuminate\Support\Facades\Mail::fake();
            Illuminate\Support\Facades\Queue::fake();
            Illuminate\Support\Facades\Event::fake();
            Illuminate\Support\Facades\Notification::fake();
            config(['cache.default' => 'array', 'clubunio-mobile-push.delivery_enabled' => false]);
            // No logged-in browser context, role simulation or inherited read snapshot in this CLI.
            $app->instance('request', Illuminate\Http\Request::create(config('app.url').'/material-inventory-history', 'POST'));
            $access = app(App\ClubUnio\Services\MaterialInventoryAccess::class);
            if (! $access->ready() || ! Illuminate\Support\Facades\Schema::connection('clubunio')->hasTable('clubunio.inventory_cutovers')) {
                throw new LogicException('Inventory cutover migration required');
            }
            $tenantIds = $db->table('clubunio.inventory_cutovers')->where('enabled', true)->orderBy('tenant_id')->pluck('tenant_id');
            $guardTenant = null;
            $db->beforeExecuting(static function ($sql, $bindings) use (&$guardTenant, &$lastSql): void {
                $lastSql = $sql;
                if ($guardTenant !== null) self::assertMetadataQuery($sql, $bindings, $guardTenant);
            });
            foreach ($tenantIds as $tenantId) {
                $tenantId = (int) $tenantId;
                // An attempted message in one rejected tenant must not contaminate another tenant's check.
                Illuminate\Support\Facades\Mail::fake();
                Illuminate\Support\Facades\Queue::fake();
                Illuminate\Support\Facades\Event::fake();
                Illuminate\Support\Facades\Notification::fake();
                $httpAttempts = 0;
                $report = ['tenant_id' => $tenantId, 'before' => 0, 'after' => 0, 'inserted' => 0,
                    'skipped_no_chief' => 0, 'failed' => 0];
                $db->beginTransaction();
                try {
                    $db->statement("SET LOCAL statement_timeout = '60s'");
                    $db->statement("SET LOCAL lock_timeout = '3s'");
                    $tenant = App\ClubUnio\Models\Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
                    $cutover = $db->table('clubunio.inventory_cutovers')->where('tenant_id', $tenantId)->lockForUpdate()->first();
                    if (! $cutover?->enabled || ! $access->enabled($tenant)) throw new LogicException('Cutover changed');
                    $actor = null;
                    $candidates = App\ClubUnio\Models\Account::where('active', true)->where('api_only', false)
                        ->whereIn('id', $db->table('clubunio.tenant_accounts')->where('tenant_id', $tenantId)
                            ->whereIn('role', ['admin', 'office'])->select('account_id'))->orderBy('id')->get();
                    foreach ($candidates as $candidate) {
                        if ($access->fresh(fn () => $access->capabilities($candidate, $tenant)['chief'])) {
                            $actor = $candidate;
                            break;
                        }
                    }
                    $reviews = $db->table('clubunio.inventory_legacy_reviews')->where('tenant_id', $tenantId);
                    $report['before'] = $report['after'] = $reviews->count();
                    if ($actor === null) {
                        $report['skipped_no_chief'] = 1;
                        $skipped++;
                        $db->rollBack();
                    } else {
                        $guardTenant = $tenantId;
                        // The existing service only stages evidence; never call reconcile(), receive() or stocktake().
                        app(App\ClubUnio\Services\MaterialInventoryReconciliationService::class)->stage($actor, $tenant);
                        // Do not require PHPUnit in a runtime installed with composer --no-dev.
                        $mail = Illuminate\Support\Facades\Mail::getFacadeRoot();
                        $queue = Illuminate\Support\Facades\Queue::getFacadeRoot();
                        $events = Illuminate\Support\Facades\Event::getFacadeRoot();
                        $notifications = Illuminate\Support\Facades\Notification::getFacadeRoot();
                        if (! $mail instanceof Illuminate\Support\Testing\Fakes\MailFake
                            || ! $queue instanceof Illuminate\Support\Testing\Fakes\QueueFake
                            || ! $events instanceof Illuminate\Support\Testing\Fakes\EventFake
                            || ! $notifications instanceof Illuminate\Support\Testing\Fakes\NotificationFake
                            || $httpAttempts !== 0
                            || $mail->sent(Illuminate\Contracts\Mail\Mailable::class)->isNotEmpty()
                            || $mail->queued(Illuminate\Contracts\Mail\Mailable::class)->isNotEmpty()
                            || $queue->pushedJobs() !== [] || $queue->pushedRaw()->isNotEmpty()
                            || self::hasBusinessEvents($events->dispatchedEvents()) || $notifications->sentNotifications() !== []) {
                            throw new LogicException('Metadata staging must not produce messages');
                        }
                        $report['after'] = $reviews->count();
                        $report['inserted'] = $report['after'] - $report['before'];
                        if ($report['inserted'] < 0 || $db->transactionLevel() !== 1) throw new LogicException('Unexpected reconciliation state');
                        $db->commit();
                    }
                } catch (Throwable $error) {
                    $failed++;
                    $report['failed'] = 1;
                    $report['after'] = $report['before'];
                    $report['inserted'] = 0;
                    try { self::writeDiagnostic($root, $target, (string) $tenantId, $error, $lastSql); }
                    catch (Throwable $diagnosticError) { $diagnosticsFailed++; }
                } finally {
                    $guardTenant = null;
                    while ($db->transactionLevel() > 0) $db->rollBack();
                }
                $reports[] = $report;
            }
        } catch (Throwable $error) {
            // No exception messages, SQL, actor names, identifiers or evidence payloads in output.
            $failed++;
            if ($targetVerified) {
                try { self::writeDiagnostic($root, $target, 'runtime', $error, $lastSql); }
                catch (Throwable $diagnosticError) { $diagnosticsFailed++; }
            }
        }
        echo json_encode(['tenants' => $reports, 'failed' => $failed, 'skipped_no_chief' => $skipped,
            'diagnostics_failed' => $diagnosticsFailed, 'outbound' => 0], JSON_THROW_ON_ERROR).PHP_EOL;
        return $failed ? 4 : ($skipped ? 5 : 0);
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(MaterialInventoryStageHistory::main($argv));
}
