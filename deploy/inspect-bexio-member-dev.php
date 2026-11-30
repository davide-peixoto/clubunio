<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = realpath(getenv('CLUBUNIO_BASE') ?: '/var/www/svs-laravel/current');
if (! $root || ! str_starts_with($root, '/var/www/svs-laravel/releases/')) {
    exit(1);
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection('clubunio');
if (config('app.url') !== 'https://dev.clubunio.ch' || $db->getDatabaseName() !== 'clubunio_dev') {
    exit(1);
}
$tenant = Tenant::where('slug', 'sv-sissach')->sole();
$service = app(BexioConnectionService::class);
$configuration = $service->configuration($tenant);
$connection = $service->connection($tenant);
$settings = [];
foreach (['BEXIO_ACTIVE', 'BEXIO_AKTIV', 'BEXIO_ENABLED', 'BEXIO_USER_ID', 'BEXIO_OWNER_ID'] as $key) {
    $row = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', $key)->first();
    $value = $row ? Crypt::decryptString($row->encrypted_value) : null;
    $settings[$key] = str_ends_with($key, '_ID') ? ($row?->enabled && $value !== null && ctype_digit($value) && (int) $value > 0)
        : ($value === null ? null : in_array(mb_strtolower(trim($value)), ['1', 'ja', 'yes', 'true', 'on', 'aktiv'], true));
}
$result = ['database' => $db->getDatabaseName(), 'release' => basename($root),
    'provider' => $tenant->accounting_provider, 'connected' => ! empty($connection['refresh_token']),
    'scopes' => $configuration['scopes'], 'required_settings_valid' => $settings,
    'migrations' => $db->table('clubunio.migrations')->where('migration', 'like', '2026_11_28_%')->pluck('migration')->all()];
$actor = Account::find($connection['connected_by'] ?? 0);
$result['connected_actor_can_manage'] = $actor && BexioConnectionService::canManage($actor, $tenant);
$result['contact_flags'] = config('clubunio-bexio-contacts');
$result['invoice_flags'] = config('clubunio-bexio-invoices');
if ($db->getSchemaBuilder()->hasTable('clubunio.bexio_invoice_imports')) {
    $result['import_attention'] = $db->table('clubunio.bexio_invoice_imports')->where('tenant_id', $tenant->id)
        ->where('state', 'attention')->selectRaw('attention_code,count(*) AS count')->groupBy('attention_code')->get()->all();
    $result['work_states'] = $db->table('clubunio.sync_work_items')->where('tenant_id', $tenant->id)
        ->whereIn('operation', ['invoice_import', 'member_contact'])->selectRaw('operation,state,count(*) AS count')
        ->groupBy('operation', 'state')->get()->all();
}
if (($argv[1] ?? '') === 'connection') {
    $token = $service->accessToken($tenant);
    $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(25)
        ->withoutRedirecting()->get('https://api.bexio.com/2.0/company_profile');
    $profiles = $response->json();
    $result['sandbox_verified'] = $response->successful() && is_array($profiles) && count($profiles) === 1
        && ($profiles[0]['name'] ?? '') === 'SVS Api Test' && (int) ($profiles[0]['id'] ?? 0) === 1;
    $result['provider_status'] = $response->status();
    if ($result['sandbox_verified']) {
        $me = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(25)
            ->withoutRedirecting()->get('https://api.bexio.com/3.0/users/me');
        $user = $me->json('id');
        $configured = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', 'BEXIO_USER_ID')->sole();
        $result['configured_user_matches_connected_user'] = $me->successful() && is_int($user) && $user > 0
            && (int) Crypt::decryptString($configured->encrypted_value) === $user;
    }
} else {
    $paths = file('/var/www/svs-laravel/shared/bexio-member-paths.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($paths as $path) {
        if (str_contains($path, '..') || ! preg_match('~^(app/ClubUnio/|config/|database/clubunio/|lang/(de|en)/|resources/views/clubunio/|routes/)~D', $path)) {
            exit(1);
        }
        $result['hashes'][$path] = is_file($root.'/'.$path)
            ? hash('sha256', str_replace(["\r\n", 'clubora.'], ["\n", 'clubunio.'], file_get_contents($root.'/'.$path))) : null;
    }
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
