<?php

// Read-only DEV readiness proof. Never output credentials, tokens or other accounts.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'dev') exit(2);
$root = realpath('/var/www/svs-laravel/current');
if ($root !== '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1') exit(2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('app.url') !== 'https://dev.clubunio.ch') exit(2);
$db = Illuminate\Support\Facades\DB::connection('clubunio');
$who = $db->selectOne('select current_database() as db,current_user as role');
if ($who->db !== 'clubunio_dev' || $who->role !== 'clubunio_dev_app') exit(2);
$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
    $db->statement("SET LOCAL statement_timeout='15s'");
    $actor = $db->table('clubunio.accounts')->where('username', 'davide.peixoto@svsissach.ch')
        ->sole(['id', 'username', 'active', 'api_only']);
    $memberships = $db->table('clubunio.tenant_accounts as ta')->join('clubunio.tenants as t', 't.id', 'ta.tenant_id')
        ->where('ta.account_id', $actor->id)->get(['t.id', 't.slug', 'ta.role', 'ta.portal_enabled']);
    $links = $db->table('clubunio.account_member_links')->where('account_id', $actor->id)
        ->where('kind', 'self')->where('state', 'approved')->get(['tenant_id', 'member_id']);
    $bindings = $db->table('clubunio.mobile_push_bindings as b')->join('clubunio.mobile_push_devices as d', 'd.id', 'b.device_id')
        ->join('clubunio.mobile_sessions as s', fn ($j) => $j->on('s.id', 'b.session_id')->on('s.account_id', 'b.account_id'))
        ->where('b.account_id', $actor->id)->get(['b.id', 'd.platform', 'd.app_id', 'd.origin', 'd.fixed_tenant_id',
            'b.created_at', 'b.revoked_at as binding_revoked_at', 'd.revoked_at as device_revoked_at',
            's.revoked_at as session_revoked_at', 's.expires_at']);
    $sessions = $db->table('clubunio.mobile_sessions')->where('account_id', $actor->id)
        ->whereNull('revoked_at')->where('expires_at', '>', now()->toIso8601String())->count();
    $sessionMetadata = $db->table('clubunio.mobile_sessions')->where('account_id', $actor->id)
        ->whereNull('revoked_at')->where('expires_at', '>', now()->toIso8601String())->orderByDesc('created_at')->limit(4)
        ->get(['device_name', 'created_at', 'expires_at']);
    $outbox = $db->table('clubunio.mobile_push_outbox')->where('account_id', $actor->id)
        ->select('state')->selectRaw('count(*) as count')->groupBy('state')->get();
    $apps = [];
    foreach (config('clubunio-mobile-push.apps', []) as $id => $entry) {
        $apps[] = ['id' => $id, 'platform' => $entry['platform'], 'origin' => $entry['origin'],
            'fixed_tenant_id' => $entry['fixed_tenant_id'], 'credentials_readable' => is_readable($entry['credentials_file'])];
    }
    $nativeRequest = Illuminate\Http\Request::create('https://dev.clubunio.ch/api/mobile/v1/context', 'GET',
        server: ['HTTP_X_CLUBUNIO_MOBILE_FEATURES' => 'personal-push-v1']);
    $ready = app(App\ClubUnio\Mobile\MobilePushReady::class)->available($nativeRequest);
    $report = ['target' => 'dev', 'read_only' => true, 'maintenance' => is_file($root.'/storage/framework/down'),
        'actor' => $actor, 'memberships' => $memberships, 'self_links' => $links, 'active_sessions' => $sessions,
        'push_enabled' => config('clubunio-mobile-push.enabled'), 'push_delivery_enabled' => config('clubunio-mobile-push.delivery_enabled'),
        'planning_legacy_push_enabled' => config('clubunio-mobile.push_enabled'),
        'own_session_metadata' => $sessionMetadata, 'native_push_admin_enabled' => config('clubunio-mobile.native_push_admin_enabled'),
        'server_ready_with_native_feature_header' => $ready,
        'push_registry' => $apps, 'own_bindings' => $bindings, 'own_outbox_counts' => $outbox,
        'mobile_session_columns' => $db->getSchemaBuilder()->getColumnListing('clubunio.mobile_sessions')];
} finally {
    $db->rollBack();
}
echo json_encode($report, JSON_THROW_ON_ERROR).PHP_EOL;
