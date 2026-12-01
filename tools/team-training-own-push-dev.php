<?php

// Explicitly approved, single-account DEV transport probe; never drain the outbox.
if (PHP_SAPI !== 'cli' || count($argv) !== 3 || $argv[1] !== 'dev'
    || ! in_array($argv[2], ['prepare', 'inspect', 'dispatch'], true)) exit(2);
$root = realpath('/var/www/svs-laravel/current');
if ($root !== '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1') exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Mobile\{MobileAdminNoticeService, MobilePushOutbox};
use App\ClubUnio\Services\AccountSecurity;
use Illuminate\Support\Facades\{DB, Http};

$db = DB::connection('clubunio');
$identity = $db->selectOne('select current_database() as db,current_user as role');
if (config('app.url') !== 'https://dev.clubunio.ch' || $identity->db !== 'clubunio_dev'
    || $identity->role !== 'clubunio_dev_app' || $db->transactionLevel() !== 0
    || is_file($root.'/storage/framework/down')) exit(2);
$command = '372cfda8-b93e-4dc1-8e52-62f851dbd737';
$bindingId = '4465e590-8264-4a5d-8e40-850eb7cd4a71';
$require = function (bool $value, string $key): void { if (! $value) throw new LogicException($key); };
$step = 'identity';
try {
    $actor = Account::whereKey(19)->where('username', 'davide.peixoto@svsissach.ch')->where('active', true)->where('api_only', false)->sole();
    $tenant = Tenant::whereKey(4)->where('slug', 'sv-sissach')->sole();
    $service = app(MobileAdminNoticeService::class);
    $notice = fn () => $db->table('clubunio.mobile_admin_notices')->where('tenant_id', 4)->where('account_id', 19)->where('command_key', $command)->first();
    if ($argv[2] === 'prepare') {
        Http::preventStrayRequests();
        $step = 'prepare';
        $db->transaction(function () use ($db, $actor, $tenant, $service, $bindingId, $command, $require, $notice) {
            $db->statement("SET LOCAL lock_timeout='3s'");
            $db->statement("SET LOCAL statement_timeout='15s'");
            Tenant::whereKey(4)->lockForUpdate()->firstOrFail();
            $old = $notice();
            if ($old) return;
            $bindings = $db->table('clubunio.mobile_push_bindings as b')
                ->join('clubunio.mobile_push_devices as d', 'd.id', 'b.device_id')
                ->join('clubunio.mobile_sessions as s', fn ($j) => $j->on('s.id', 'b.session_id')->on('s.account_id', 'b.account_id'))
                ->where('b.account_id', 19)->whereNull('b.revoked_at')->whereNull('d.revoked_at')->whereNull('s.revoked_at')
                ->where('s.expires_at', '>', now()->toIso8601String())
                ->select(['b.id', 'd.app_id', 'd.origin', 'd.platform', 'd.fixed_tenant_id', 's.security_stamp'])->sharedLock()->get();
            $require($bindings->count() === 1, 'exactly_one_own_binding_required');
            $binding = $bindings->sole();
            $require($binding->id === $bindingId && $binding->app_id === 'com.my.clubunio.core'
                && $binding->platform === 'ios' && $binding->origin === 'https://dev.clubunio.ch'
                && $binding->fixed_tenant_id === null, 'own_dev_iphone_binding_required');
            $security = app(AccountSecurity::class);
            $stamp = $binding->security_stamp;
            $federated = app(App\ClubUnio\Services\KeycloakMobileAssurance::class)->stamp($actor);
            $fresh = $stamp === null ? ! $security->requiresStrongLogin($actor)
                : ((! $security->mustEnroll($actor) && hash_equals($security->stamp($actor), $stamp))
                    || ($federated !== null && hash_equals($federated, $stamp)));
            $require($fresh, 'fresh_security_stamp_required');
            $input = ['target_type' => 'account', 'target_value' => '19',
                'title' => 'TEST - ClubUnio DEV Push',
                'body' => 'Einmaliger Push-Transporttest nur an Davide. Kein echter Trainingstermin wurde geaendert. / One-time DEV push test; no real training changed.'];
            $preview = $service->preview($actor, $tenant, $input);
            $require($preview['recipientCount'] === 1, 'one_recipient_required');
            $service->create($actor, $tenant, $input + ['request_key' => $command, 'revision' => $preview['revision']]);
            $row = $notice();
            $recipients = $db->table('clubunio.mobile_admin_notice_recipients')->where('tenant_id', 4)->where('notice_id', $row->id)->pluck('account_id')->map(fn ($id) => (int) $id)->all();
            $require($recipients === [19], 'own_recipient_snapshot_required');
        });
    }
    $step = 'selected_outbox';
    $row = $notice();
    $require($row !== null && $row->target_type === 'account' && $row->target_value === '19', 'fixed_notice_required');
    $recipients = $db->table('clubunio.mobile_admin_notice_recipients')->where('tenant_id', 4)->where('notice_id', $row->id)->pluck('account_id')->map(fn ($id) => (int) $id)->all();
    $require($recipients === [19], 'own_recipient_snapshot_required');
    $outbox = fn () => $db->table('clubunio.mobile_push_outbox')->where('tenant_id', 4)->where('kind', 'admin_notice')->where('object_id', $row->id)
        ->get(['id', 'account_id', 'binding_id', 'state', 'outcome_code', 'created_at', 'finished_at']);
    $items = $outbox();
    $require($items->count() === 1 && (int) $items->sole()->account_id === 19 && $items->sole()->binding_id === $bindingId, 'one_own_outbox_required');
    $attempted = false;
    if ($argv[2] === 'dispatch' && $items->sole()->state === 'pending') {
        $step = 'dispatch';
        $attempted = app(MobilePushOutbox::class)->deliverOne($items->sole()->id);
    }
    echo json_encode(['target' => 'dev', 'mode' => $argv[2], 'notice_id' => (int) $row->id,
        'recipient_account_ids' => $recipients, 'worker_claimed' => $attempted,
        'receipt' => $service->receipt($actor, $tenant, (int) $row->id), 'outbox' => $outbox()], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['step' => $step, 'error_type' => class_basename($error),
        'sql_state' => $error instanceof Illuminate\Database\QueryException ? ($error->errorInfo[0] ?? null) : null,
        'guard' => $error instanceof LogicException ? $error->getMessage() : null], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}
