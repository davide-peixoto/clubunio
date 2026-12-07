<?php
/** Explicit synthetic tenant demonstration. No actual provider access. */
if (PHP_SAPI !== 'cli' || count($argv) !== 2 || gethostname() !== 'svs-pi-server') exit(2);
$root = realpath($argv[1]);
if ($root !== realpath('/var/www/svs-laravel/current')) exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_dev' || $db->selectOne('SELECT current_user AS name')->name !== 'clubunio_dev_app') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$tenant = 19490;
$result = $db->transaction(function () use ($db, $tenant) {
    App\ClubUnio\Models\Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
    $actorId = $db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a', 'a.id', '=', 'p.account_id')
        ->where('p.active', true)->where('a.active', true)->where('a.api_only', false)->value('a.id');
    $actor = App\ClubUnio\Models\Account::findOrFail($actorId);
    $routing = app(App\ClubUnio\Integrations\PaymentRouting::class);
    $ids = [];
    foreach (['stripe', 'payrexx'] as $provider) {
        $rows = App\ClubUnio\Integrations\IntegrationConnection::where('tenant_id', $tenant)->where('provider', $provider)
            ->where('mode', 'simulation')->where('status', 'ready')->get();
        if ($rows->count() !== 1) throw new LogicException('Demo requires one ready synthetic connection');
        $ids[$provider] = (int) $rows->first()->id;
    }
    $targets = ['default' => ['disabled', null], 'membership_fee' => ['disabled', null],
        'general_invoice' => ['enabled', $ids['stripe']], 'sponsor_run' => ['enabled', $ids['payrexx']]];
    foreach ($targets as $purpose => [$mode, $connection]) {
        $prior = $routing->configuration($tenant)['policies'][$purpose];
        if ($prior['revision'] > 0 && $prior['online_mode'] === $mode && $prior['connection_id'] === $connection) continue;
        $routing->save($actor, $tenant, ['purpose' => $purpose, 'online_mode' => $mode, 'connection_id' => $connection,
            'revision' => $prior['revision'], 'reason' => 'Explicit FC Horizon synthetic DEV routing demonstration']);
    }
    return $routing->configuration($tenant)['policies'];
});
echo json_encode(['tenant_id' => $tenant, 'mode' => 'simulation', 'policies' => $result], JSON_THROW_ON_ERROR).PHP_EOL;
