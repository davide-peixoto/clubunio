<?php

use Illuminate\Config\Repository;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;

// Offline DDL compilation only: no .env, credentials, bootstrap or PDO connection.
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['clubunio_dev', 'clubunio_stage', 'clubunio_prod'], true)
    || ! in_array($argv[2] ?? 'both', ['both', 'contacts', 'invoices'], true)) {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';

$target = $argv[1];
$part = $argv[2] ?? 'both';
$role = $target.'_app';
$app = new Application(dirname(__DIR__));
$app->instance('env', 'production');
$app->instance('config', new Repository(['database' => ['default' => 'clubunio',
    'connections' => ['clubunio' => ['driver' => 'pgsql', 'database' => 'db_acdf8d_dclubora']]]]));
$connection = new PostgresConnection(
    fn () => throw new LogicException('Offline compiler cannot connect'), 'db_acdf8d_dclubora', '', ['driver' => 'pgsql']);
$manager = new DatabaseManager($app, new ConnectionFactory($app));
$manager->extend('pgsql', fn () => $connection);
$app->instance('db', $manager);
Facade::setFacadeApplication($app);
$names = [];
if ($part !== 'invoices') {
    $names[] = '2026_11_28_010000_bexio_contact_operations';
}
if ($part !== 'contacts') {
    $names[] = '2026_11_28_020000_bexio_invoice_import';
}

echo "BEGIN;\nSET LOCAL lock_timeout='5s';\nSET LOCAL statement_timeout='30s';\n";
echo "SELECT pg_advisory_xact_lock(hashtext('$target-bexio-member-invoices'));\n";
echo "DO \$\$ BEGIN IF current_database()<>'$target' OR current_user<>'postgres' THEN RAISE EXCEPTION 'Wrong owner/target'; END IF;\n";
echo "IF NOT EXISTS(SELECT 1 FROM pg_roles WHERE rolname='$role') THEN RAISE EXCEPTION 'Reviewed runtime role missing'; END IF;\n";
foreach ($names as $name) {
    echo "IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='$name') THEN RAISE EXCEPTION 'Migration already recorded: $name'; END IF;\n";
}
echo "END \$\$;\n";
foreach ($names as $name) {
    $migration = require dirname(__DIR__).'/database/clubunio/'.$name.'.php';
    $queries = $connection->pretend(fn () => $migration->up());
    foreach ($queries as $query) {
        if ($query['bindings']) {
            throw new LogicException('Unexpected DDL binding');
        }
        echo rtrim(str_replace(['clubora.', '"clubora".'], ['clubunio.', '"clubunio".'], $query['query']), ';').";\n";
    }
    echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '$name',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n";
}
$tables = [];
if ($part !== 'invoices') {
    $tables[] = 'bexio_contact_operations';
}
if ($part !== 'contacts') {
    $tables = [...$tables, 'bexio_invoice_import_cursors', 'bexio_invoice_import_runs', 'bexio_invoice_imports'];
}
echo 'GRANT SELECT,INSERT,UPDATE ON '.implode(',', array_map(fn ($table) => 'clubunio.'.$table, $tables))." TO $role;\n";
echo 'GRANT USAGE,SELECT ON SEQUENCE '.implode(',', array_map(fn ($table) => 'clubunio.'.$table.'_id_seq', $tables))." TO $role;\nCOMMIT;\n";
