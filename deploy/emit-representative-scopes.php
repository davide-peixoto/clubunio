<?php

// Offline application-query compiler only. No SQL execution, PDO, PII or schema rewriting.
// Usage: php deploy/emit-representative-scopes.php > /root/<reviewed-output>.json
use App\ClubUnio\Services\ParentAccessPolicy;
use App\ClubUnio\Services\RepresentativeService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "Offline representative scope compiler accepts no arguments.\n");
    exit(1);
}

require dirname(__DIR__).'/vendor/autoload.php';

$bufferLevel = ob_get_level();
ob_start();
try {
    $attempts = 0;
    $deny = static function () use (&$attempts): never {
        $attempts++;
        throw new LogicException('Offline compiler forbids database execution and PDO access.');
    };
    $offline = [
        'driver' => 'pgsql', 'url' => null, 'host' => 'offline.invalid', 'port' => 1,
        'database' => 'offline_do_not_connect', 'username' => 'offline_not_a_credential',
        'password' => 'offline_not_a_credential', 'charset' => 'utf8', 'prefix' => '',
        'search_path' => 'clubora', 'sslmode' => 'disable', 'options' => [], 'name' => 'clubunio',
    ];
    $connection = static function () use ($offline, $deny): PostgresConnection {
        $db = new PostgresConnection($deny, $offline['database'], '', $offline);
        $db->setReadPdo($deny);
        $db->setReconnector($deny);
        $db->beforeExecuting($deny);

        return $db;
    };
    // Also cover on-demand DB::build(), which bypasses DatabaseManager extensions.
    Connection::resolverFor('pgsql', $connection);
    foreach (['mysql', 'mariadb', 'sqlite', 'sqlsrv'] as $driver) {
        Connection::resolverFor($driver, $deny);
    }
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    // Install before providers boot, including when a cached production config is loaded.
    $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($offline): void {
        $app['config']->set([
            'database.default' => 'clubunio', 'database.connections' => ['clubunio' => $offline],
            'clubunio.connection' => $offline, 'clubunio.outbound_enabled' => false,
            'cache.default' => 'array', 'session.driver' => 'array', 'mail.default' => 'array',
            'clubunio-representatives.tenant_ids' => [-900001],
        ]);
    });
    $app->resolving('db', static function (DatabaseManager $manager) use ($connection, $deny): void {
        $manager->extend('clubunio', $connection);
        $manager->extend('pgsql', $connection);
        foreach (['mysql', 'mariadb', 'sqlite', 'sqlsrv'] as $driver) {
            $manager->extend($driver, $deny);
        }
    });
    $app->beforeBootstrapping(BootProviders::class, static function (): void {
        Http::preventStrayRequests();
        Mail::fake();
        Queue::fake();
    });
    $app->make(Kernel::class)->bootstrap();
    // Override again after bootstrap; never retain environment-derived connection settings.
    config(['database.connections.clubunio' => $offline, 'clubunio.connection' => $offline,
        'clubunio-representatives.tenant_ids' => [-900001]]);
    DB::purge('clubunio');
    $db = DB::connection('clubunio');
    Carbon::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00', 'Europe/Zurich'));
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00', 'Europe/Zurich'));

    $rights = ['view', 'schedule', 'documents', 'billing', 'update'];
    if ($rights !== RepresentativeService::RIGHTS) {
        throw new LogicException('Representative rights changed; review the offline compiler matrix.');
    }
    $rights[] = 'legacy';
    $allowedBindings = [-900001, -900002, true, false, null, '2026-11-30', 'approved',
        'parent', 'profile', 'person', 'organisation', 'member', 'office',
        'canonical_representative_login', 'verified_parent_login'];
    $queries = [];
    $export = static function ($query, array $metadata) use (&$queries, $allowedBindings): void {
        $sql = $query->toSql();
        $bindings = array_values($query->getBindings());
        foreach ($bindings as $binding) {
            if (! in_array($binding, $allowedBindings, true)) {
                throw new LogicException('Unreviewed binding; only exact synthetic primitive constants are allowed.');
            }
        }
        if (! str_starts_with($sql, 'select ') || substr_count($sql, '?') !== count($bindings)) {
            throw new LogicException('Unexpected SELECT or placeholder shape.');
        }
        $queries[] = $metadata + ['sql' => $sql, 'bindings' => $bindings];
    };
    $policy = app(ParentAccessPolicy::class);
    config(['clubunio-representatives.enabled' => true, 'clubunio-parent-access.enabled' => true]);
    foreach ($rights as $right) {
        foreach ([false, true] as $membership) {
            $export($policy->representativeQuery($right, $membership)->where('p.account_id', -900002), [
                'name' => 'representativeQuery.'.$right.'.membership_'.(int) $membership,
                'kind' => 'representativeQuery', 'right' => $right, 'require_membership' => $membership,
                'representatives_enabled' => true, 'parent_access_enabled' => true,
            ]);
        }
    }
    foreach ([false, true] as $enabled) {
        foreach ([false, true] as $parentAccess) {
            config(['clubunio-representatives.enabled' => $enabled, 'clubunio-parent-access.enabled' => $parentAccess]);
            foreach ($rights as $right) {
                $query = $db->table('clubora.account_member_links as l')
                    ->join('clubora.members as m', fn ($join) => $join->on('m.id', '=', 'l.member_id')->on('m.tenant_id', '=', 'l.tenant_id'))
                    ->where('l.tenant_id', -900001)->where('l.account_id', -900002)->where('l.state', 'approved')
                    ->select(['l.id', 'l.member_id']);
                $policy->scope($query, 'l', 'm', $right);
                $export($query, [
                    'name' => 'scope.'.$right.'.representatives_'.(int) $enabled.'.parent_access_'.(int) $parentAccess,
                    'kind' => 'scope', 'right' => $right,
                    'representatives_enabled' => $enabled, 'parent_access_enabled' => $parentAccess,
                ]);
            }
        }
    }
    if ($attempts !== 0 || ! ($db->getRawPdo() instanceof Closure) || ! ($db->getRawReadPdo() instanceof Closure)
        || count($queries) !== 36 || ob_get_contents() !== '') {
        throw new LogicException('Offline compiler safety invariant failed.');
    }
    $json = json_encode([
        'format_version' => 1, 'offline' => true, 'driver' => 'pgsql', 'pdo_created' => false,
        'database_execution_attempts' => $attempts, 'tenant_ids' => [-900001], 'account_id' => -900002,
        'as_of_date' => '2026-11-30', 'application_schema' => 'clubora',
        'native_qa_database' => 'clubunio_requirements_qa_20261130', 'native_qa_schema' => 'clubunio',
        'query_count' => count($queries), 'queries' => $queries,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    ob_end_clean();
    fwrite(STDOUT, $json.PHP_EOL);
} catch (Throwable $error) {
    while (ob_get_level() > $bufferLevel) {
        ob_end_clean();
    }
    // Never print exception details, application configuration or environment values.
    fwrite(STDERR, 'Offline representative scope compilation failed ('.get_class($error).').'.PHP_EOL);
    exit(1);
} finally {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
}
