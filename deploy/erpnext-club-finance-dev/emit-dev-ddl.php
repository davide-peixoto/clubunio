<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Emit only reviewed migration statements. This process has no database credentials.
if (PHP_SAPI !== 'cli' || !in_array(($argv[1] ?? ''), ['rollback', 'apply'], true)) {
    exit(2);
}
$root = dirname(__DIR__, 2);
putenv('APP_ENV=testing');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.connections.clubunio' => [
    'driver' => 'pgsql', 'database' => 'erpnext_ddl_fixture', 'prefix' => '', 'search_path' => 'public',
]]);
DB::purge('clubunio');
$db = DB::connection('clubunio');
echo <<<'SQL'
BEGIN;
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='90s';
SELECT pg_advisory_xact_lock(hashtext('clubunio_dev-erpnext-pilot-20261213'));
DO $$ BEGIN
    IF current_database()<>'clubunio_dev' OR current_user<>'postgres' THEN
        RAISE EXCEPTION 'Exact DEV database and owner required';
    END IF;
    IF to_regclass('clubunio.tenants') IS NULL OR to_regclass('clubunio.accounts') IS NULL THEN
        RAISE EXCEPTION 'Native ClubUnio schema required';
    END IF;
END $$;
SQL;
echo "\n";
$names = [
    '2026_12_13_010000_erpnext_confirmed_balances',
    '2026_12_13_100000_create_erpnext_sites',
    '2026_12_13_100001_create_erpnext_member_links',
    '2026_12_13_110000_create_erpnext_site_requests',
];
foreach ($names as $name) {
    echo "DO \$\$ BEGIN IF EXISTS(SELECT 1 FROM clubunio.migrations WHERE migration='{$name}') THEN RAISE EXCEPTION 'Already applied: {$name}'; END IF; END \$\$;\n";
    $migration = require $root."/database/clubunio/{$name}.php";
    foreach ($db->pretend(fn () => $migration->up()) as $statement) {
        if ($statement['bindings'] !== []) {
            throw new RuntimeException('Bound migration SQL is outside the checked contract');
        }
        $query = str_replace(['clubora.', '"clubora".'], ['clubunio.', '"clubunio".'], $statement['query']);
        if (str_contains($query, 'clubora.') || str_contains($query, '"clubora".')) {
            throw new RuntimeException('Unexpected migration schema');
        }
        echo $query.";\n";
    }
    echo "INSERT INTO clubunio.migrations(migration,batch) SELECT '{$name}',COALESCE(MAX(batch),0)+1 FROM clubunio.migrations;\n";
}
echo <<<'SQL'
REVOKE ALL ON clubunio.erpnext_sites,clubunio.erpnext_member_links,clubunio.erpnext_site_requests FROM PUBLIC;
GRANT SELECT,INSERT,UPDATE ON clubunio.erpnext_sites,clubunio.erpnext_member_links,clubunio.erpnext_site_requests TO clubunio_dev_app;
SQL;
echo $argv[1] === 'rollback' ? "\nROLLBACK;\n" : "\nCOMMIT;\n";
