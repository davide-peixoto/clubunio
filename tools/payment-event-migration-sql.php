<?php
/** Emit the reviewed PostgreSQL migration without opening any PDO connection. */
if (PHP_SAPI !== 'cli') exit(2);
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.clubunio' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 1,
    'database' => 'unused_schema_emitter', 'username' => 'unused', 'password' => null, 'charset' => 'utf8', 'prefix' => '']]);
Illuminate\Support\Facades\DB::purge('clubunio');
$migration = require __DIR__.'/../database/clubunio/2026_12_07_010000_payment_event_foundation.php';
$queries = Illuminate\Support\Facades\DB::connection('clubunio')->pretend(fn () => $migration->up());
$sql = [];
foreach ($queries as $query) {
    if ($query['bindings'] !== []) throw new LogicException('Unexpected DDL bindings');
    $sql[] = $query['query'].';';
}
echo json_encode(['migration' => '2026_12_07_010000_payment_event_foundation', 'sql' => $sql], JSON_THROW_ON_ERROR).PHP_EOL;
