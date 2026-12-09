<?php

declare(strict_types=1);

use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioBillingRecipientService;
use App\ClubUnio\Services\MemberBillingRecipientService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\PostgresConnector;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

/** Aggregate-only local identity proof. Never a remote-contact delivery approval. */
final class ClubUnioBillingActivationSmoke
{
    public static function assertNoOutgoing(): void
    {
        // Collection APIs work on --no-dev installations without PHPUnit assertions.
        if (Http::recorded()->isNotEmpty() || Mail::sent(Mailable::class)->isNotEmpty()
            || Mail::queued(Mailable::class)->isNotEmpty() || Queue::pushedJobs() !== []
            || Queue::rawPushes() !== [] || Notification::sentNotifications() !== []) {
            throw new LogicException('outgoing_attempt');
        }
    }

    public static function inspect(Connection $db, int $tenantId): array
    {
        $evaluatedOn = now('Europe/Zurich')->toDateString();
        $schema = substr((new Member)->getTable(), 0, -strlen('.members'));
        if (! in_array($schema, ['clubora', 'clubunio'], true)) {
            throw new LogicException('schema');
        }
        $table = static fn (string $name) => $db->table($schema.'.'.$name)->where('tenant_id', $tenantId);
        $tenant = Tenant::findOrFail($tenantId);
        $billing = app(BexioBillingRecipientService::class);
        $canonical = app(MemberBillingRecipientService::class);
        if (! $canonical->enabled($tenant)) {
            throw new LogicException('canonical_gate');
        }
        $members = Member::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNull('archived_at')->orderBy('id')->limit(10001)->get();
        $ledger = $table('representative_billing_migrations')->orderBy('id')->limit(10001)->get();
        if ($ledger->isEmpty() || $members->count() > 10000 || $ledger->count() > 10000 || $ledger->pluck('member_id')->unique()->count() !== $ledger->count()) {
            throw new LogicException('bounded_or_duplicate_ledger');
        }
        $ledger = $ledger->keyBy('member_id');
        $counts = array_fill_keys(['active_members', 'canonical_valid', 'legacy_blocked', 'review_blocked',
            'review_manually_resolved', 'legacy_without_review', 'invalid_canonical', 'ledger_mismatch', 'failures'], 0);
        foreach ($members as $member) {
            $counts['active_members']++;
            $row = $ledger->get($member->id);
            if ($member->billing_recipient_mode === 'legacy') {
                $blocked = 0;
                foreach ([fn () => $billing->identity($member), fn () => $billing->invoiceSnapshot($member)] as $check) {
                    try {
                        $check();
                    } catch (ValidationException) {
                        $blocked++;
                    }
                }
                if ($blocked === 2) {
                    $counts['legacy_blocked']++;
                } else {
                    $counts['failures']++;
                }
                if ($row?->state === 'review') {
                    $counts['review_blocked']++;
                } else {
                    $counts['legacy_without_review']++;
                    $counts['failures']++;
                }

                continue;
            }
            try {
                $identity = $billing->identity($member);
                $snapshot = $billing->invoiceSnapshot($member);
                if ($identity !== $canonical->identity($member)
                    || ($identity['representative_id'] ?? null) !== ($member->billing_representative_id ? (int) $member->billing_representative_id : null)
                    || ! preg_match('/^[a-f0-9]{64}$/D', $snapshot['billing_recipient_version'] ?? '')) {
                    throw new LogicException('identity_snapshot');
                }
                $counts['canonical_valid']++;
                if ($row?->state === 'review') {
                    $counts['review_manually_resolved']++;
                }
            } catch (ValidationException) {
                $counts['invalid_canonical']++;
                $counts['failures']++;
            }
            if ($row?->state === 'migrated' && (($row->selected_representative_id ? (int) $row->selected_representative_id : null)
                !== ($member->billing_representative_id ? (int) $member->billing_representative_id : null)
                || $member->billing_recipient_mode !== ($row->selected_representative_id ? 'representative' : 'self'))) {
                $counts['ledger_mismatch']++;
                $counts['failures']++;
            }
        }
        foreach ($ledger as $row) {
            if (! in_array($row->state, ['migrated', 'review'], true)
                || ! $table('members')->where('id', $row->member_id)->exists()) {
                $counts['ledger_mismatch']++;
                $counts['failures']++;
            }
        }
        $work = [];
        foreach (['member_contact', 'invoice_transfer', 'invoice_action'] as $operation) {
            foreach (['pending', 'running', 'attention'] as $state) {
                $work[$operation][$state] = $table('sync_work_items')->where('operation', $operation)->where('state', $state)->count();
            }
        }
        $operations = [];
        foreach (['prepared', 'writing', 'uncertain'] as $state) {
            $operations[$state] = $table('bexio_contact_operations')->where('state', $state)->count();
        }
        if (now('Europe/Zurich')->toDateString() !== $evaluatedOn) {
            throw new LogicException('date_changed');
        }

        return ['format_version' => 1, 'tenant_id' => $tenantId, 'evaluated_on' => $evaluatedOn,
            'ledger_rows' => $ledger->count(), 'checks_passed' => $counts['failures'] === 0,
            'counts' => $counts, 'work' => $work, 'contact_operations' => $operations,
            'remote_contact_checked' => false, 'external_delivery_approved' => false];
    }
}

// Requiring this file in isolated fixture tests does not bootstrap or connect.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

ini_set('display_errors', '0');
$buffer = ob_get_level();
ob_start();
$native = null;
$step = 'arguments';
try {
    if (PHP_SAPI !== 'cli' || $argc > 2) {
        throw new LogicException('arguments');
    }
    $root = realpath($argv[1] ?? dirname(__DIR__));
    if (! is_string($root) || ! preg_match('~^/var/www/svs-laravel/releases/[^/]+$~D', $root)) {
        throw new LogicException('release_root');
    }
    require $root.'/vendor/autoload.php';
    $deny = static function (): never {
        throw new LogicException('forbidden_side_effect');
    };
    // Every connection is guarded before providers boot; no alternate DB fallback.
    Connection::resolverFor('pgsql', static function ($pdo, $database, $prefix, $config) use (&$native, $deny): PostgresConnection {
        if ($database !== 'clubunio_dev' || ($config['name'] ?? null) !== 'clubunio' || $native !== null) {
            $deny();
        }
        $native = (new PostgresConnector)->connect($config);
        $native->beginTransaction();
        $native->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
        $native->exec("SET LOCAL statement_timeout = '15s'");
        $native->exec("SET LOCAL lock_timeout = '3s'");
        $db = new PostgresConnection($native, $database, $prefix, $config);
        $db->setReadPdo($native);
        $db->setReconnector($deny);
        $db->disableQueryLog();
        $db->beforeExecuting(static function ($sql) use ($deny): void {
            if (! preg_match('/^\s*select\b/i', $sql)) {
                $deny();
            }
        });

        return $db;
    });
    foreach (['mysql', 'mariadb', 'sqlite', 'sqlsrv'] as $driver) {
        Connection::resolverFor($driver, $deny);
    }
    $app = require $root.'/bootstrap/app.php';
    $app->afterBootstrapping(LoadConfiguration::class, static function ($app): void {
        if ($app['config']->get('app.url') !== 'https://dev.clubunio.ch') {
            throw new LogicException('dev_url');
        }
        $connection = $app['config']->get('clubunio.connection');
        if (! is_array($connection) || ($connection['driver'] ?? null) !== 'pgsql'
            || ($connection['database'] ?? null) !== 'clubunio_dev'
            || isset($connection['read']) || isset($connection['write'])) {
            throw new LogicException('connection_config');
        }
        $app['config']->set(['database.default' => 'clubunio', 'database.connections' => ['clubunio' => $connection],
            'cache.default' => 'array', 'session.driver' => 'array']);
    });
    $app->beforeBootstrapping(BootProviders::class, static function () use ($deny): void {
        Http::preventStrayRequests();
        Http::fake($deny);
        Mail::fake();
        Queue::fake();
        Notification::fake();
        Event::fake();
    });
    $step = 'bootstrap_readonly';
    $app->make(Kernel::class)->bootstrap();
    $step = 'canonical_scope';
    if (config('clubunio-representatives.enabled') !== true || config('clubunio-representatives.tenant_ids') !== [4]) {
        throw new LogicException('canonical_scope');
    }
    $db = DB::connection('clubunio');
    $step = 'native_target';
    if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_dev'
        || (new Member)->getTable() !== 'clubunio.members'
        || $db->selectOne('select current_database() as name')->name !== 'clubunio_dev'
        || $db->selectOne("select current_setting('transaction_read_only') as mode")->mode !== 'on') {
        throw new LogicException('native_target');
    }
    $step = 'identity_ledger';
    $result = ClubUnioBillingActivationSmoke::inspect($db, 4);
    ClubUnioBillingActivationSmoke::assertNoOutgoing();
    if (ob_get_contents() !== '') {
        throw new LogicException('unexpected_output');
    }
    $native->rollBack();
    $native = null;
    ob_end_clean();
    fwrite(STDOUT, json_encode($result + ['read_only' => true, 'database' => 'clubunio_dev'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
    $exit = $result['checks_passed'] ? 0 : 2;
} catch (Throwable) {
    while (ob_get_level() > $buffer) {
        ob_end_clean();
    }
    // No exception messages, identities, SQL/bindings, credentials or environment output.
    fwrite(STDERR, 'Billing activation smoke failed: '.$step.PHP_EOL);
    $exit = 1;
} finally {
    try {
        if ($native instanceof PDO && $native->inTransaction()) {
            $native->rollBack();
        }
    } catch (Throwable) {
        fwrite(STDERR, 'Billing activation smoke failed: rollback'.PHP_EOL);
        $exit = 1;
    }
}
exit($exit);
