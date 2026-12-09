<?php
/** Emit the complete additive Stage integration framework; no database connection. */
if (PHP_SAPI !== 'cli') exit(2);
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.clubunio' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 1,
    'database' => 'unused_schema_emitter', 'username' => 'unused', 'password' => null, 'charset' => 'utf8', 'prefix' => '']]);
Illuminate\Support\Facades\DB::purge('clubunio');
$names = ['2026_12_06_010000_integration_platform', '2026_12_06_010010_integration_payment_attempts',
    '2026_12_07_010000_payment_event_foundation', '2026_12_07_020000_payment_routing',
    '2026_12_07_020010_payment_attempt_routes', '2026_12_07_030000_sandbox_checkouts'];
$sql = [];
foreach ($names as $name) {
    $migration = require __DIR__.'/../database/clubunio/'.$name.'.php';
    foreach (Illuminate\Support\Facades\DB::connection('clubunio')->pretend(fn () => $migration->up()) as $query) {
        if ($query['bindings'] !== []) throw new LogicException('Unexpected DDL bindings');
        $sql[] = $query['query'].';';
    }
}
echo json_encode(['migrations' => $names, 'sql' => $sql], JSON_THROW_ON_ERROR).PHP_EOL;
