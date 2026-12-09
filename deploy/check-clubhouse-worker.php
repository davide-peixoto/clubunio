<?php

if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['dev', 'stage'], true)) exit(1);
$target = $argv[1];
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
$identity = $db->selectOne('SELECT current_database() AS name, current_user AS role');
if ($identity->name !== 'clubunio_'.$target || $identity->role !== 'clubunio_'.$target.'_app') exit(2);
$names = ['2026_12_01_010010_clubhouse_menu_import', '2026_12_01_010020_clubhouse_requests', '2026_12_01_010030_clubhouse_request_notifications'];
if ($db->table('clubunio.migrations')->whereIn('migration', $names)->count() !== 3) exit(3);
foreach (['clubunio:clubhouse-imports', 'clubunio:clubhouse-notifications'] as $command) {
    if (! array_key_exists($command, Illuminate\Support\Facades\Artisan::all())) exit(4);
}
if (! \Livewire\Livewire::new('clubunio.clubhouse-requests-workspace') instanceof \App\Livewire\ClubUnio\ClubhouseRequestsWorkspace) exit(5);
if (! \Livewire\Livewire::new('clubunio.clubhouse-hub') instanceof \App\Livewire\ClubUnio\ClubhouseHub) exit(6);
// Rollback-only domain tests never execute afterCommit callbacks. Resolve their
// event class as the runtime user, including directory traversal permissions.
if (! class_exists(\App\ClubUnio\Events\ClubhouseRequestChanged::class)) exit(7);
$event = new \App\ClubUnio\Events\ClubhouseRequestChanged(1, 1, 'readiness', null);
if ($event->operation !== 'readiness') exit(7);
echo json_encode(['database' => $identity->name, 'role' => $identity->role, 'ready' => true], JSON_THROW_ON_ERROR).PHP_EOL;
