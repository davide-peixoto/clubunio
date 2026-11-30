<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['stage', 'prod'], true)) {
    exit(1);
}
$env = $argv[1];
$root = '/home/runcloud/webapps/ClubUnio'.ucfirst($env);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error): void {
    fwrite(STDERR, 'Bexio inventory failed ['.get_class($error).']'.PHP_EOL);
    exit(1);
});
$db = DB::connection('clubunio');
abort_unless($db->getDatabaseName() === 'clubunio_'.$env, 409);
$manifest = json_decode(file_get_contents('/root/clubunio-releases/bexio-members-20261130/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$result = ['environment' => $env, 'database' => $db->getDatabaseName(), 'origin' => config('app.url'),
    'runtime_role' => $db->selectOne('select current_user as role')->role,
    'migrations' => $db->table('clubunio.migrations')->where('migration', 'like', '2026_11_28_%')->pluck('migration')->all(),
    'flags' => ['contacts' => config('clubunio-bexio-contacts'), 'invoices' => config('clubunio-bexio-invoices')],
    'hashes' => [], 'tenants' => []];
foreach ($manifest['files'] as $file) {
    $path = $file['path'];
    abort_unless(! str_contains($path, '..') && preg_match('~^(app/|config/|database/|lang/|resources/|routes/)~D', $path), 409);
    $result['hashes'][$path] = is_file($root.'/'.$path)
        ? hash('sha256', str_replace(["\r\n", 'clubora.'], ["\n", 'clubunio.'], file_get_contents($root.'/'.$path))) : null;
}
foreach (Tenant::where('accounting_provider', 'bexio')->orderBy('id')->get() as $tenant) {
    $row = ['id' => $tenant->id, 'slug' => $tenant->slug];
    try {
        $service = app(BexioConnectionService::class);
        $configuration = $service->configuration($tenant);
        $connection = $service->connection($tenant);
        $actor = Account::find($connection['connected_by'] ?? 0);
        $row += ['configured' => true, 'connected' => ! empty($connection['refresh_token']),
            'actor_can_manage' => $actor && $service::canManage($actor, $tenant),
            'settings' => []];
        foreach (['BEXIO_ACTIVE', 'BEXIO_USER_ID', 'BEXIO_OWNER_ID'] as $key) {
            $setting = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', $key)->first();
            $value = $setting ? Crypt::decryptString($setting->encrypted_value) : null;
            $row['settings'][$key] = ['exists' => $setting !== null, 'enabled' => (bool) $setting?->enabled,
                'valid' => $key === 'BEXIO_ACTIVE' ? in_array(mb_strtolower(trim((string) $value)), ['1', 'true', 'yes', 'ja', 'on', 'aktiv'], true)
                    : ($value !== null && ctype_digit($value) && (int) $value > 0)];
        }
        if (($argv[2] ?? '') === '--provider-read' && $row['connected']) {
            $token = $service->accessToken($tenant);
            $profile = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(25)->withoutRedirecting()
                ->get('https://api.bexio.com/2.0/company_profile');
            $row['profile_status'] = $profile->status();
            $row['sandbox_verified'] = $profile->successful() && is_array($profile->json()) && count($profile->json()) === 1
                && $profile->json('0.name') === 'SVS Api Test' && (int) $profile->json('0.id') === 1;
        }
    } catch (Throwable $error) {
        $row += ['configured' => false];
        $row['error_class'] = get_class($error);
        $row['error_code'] = (int) $error->getCode();
    }
    $result['tenants'][] = $row;
}
echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
