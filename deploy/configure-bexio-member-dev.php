<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\BillingRecipient;
use App\ClubUnio\Models\Country;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\Setting;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioContactClient;
use App\ClubUnio\Services\BexioContactPayload;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// One-time DEV activation; no provider business write and no credential output.
if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['--activate'], true)) {
    exit(1);
}
$root = '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$step = 'target';
set_exception_handler(function (Throwable $error) use (&$step): void {
    fwrite(STDERR, 'DEV activation failed at '.$step.' ['.get_class($error).'; code='.(int) $error->getCode().']'.PHP_EOL);
    exit(1);
});
$db = DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_dev' || config('app.url') !== 'https://dev.clubunio.ch'
    || ! $db->getSchemaBuilder()->hasTable('clubunio.bexio_contact_operations')
    || ! $db->getSchemaBuilder()->hasTable('clubunio.bexio_invoice_imports')) {
    exit(1);
}
$tenant = Tenant::where('slug', 'sv-sissach')->sole();
$service = app(BexioConnectionService::class);
$binding = app(BexioSandboxFixtureService::class)->connectionHash($tenant);
$connection = $service->connection($tenant);
$step = 'connected-actor';
$actor = Account::findOrFail($connection['connected_by'] ?? 0);
abort_unless(BexioConnectionService::canManage($actor, $tenant), 403);
$token = $service->accessToken($tenant);
$read = function (string $path) use ($token): array {
    $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(25)
        ->withoutRedirecting()->get('https://api.bexio.com/'.$path);
    abort_unless($response->successful() && is_array($response->json()), 502);

    return $response->json();
};
$profiles = $read('2.0/company_profile');
$step = 'sandbox-identity';
abort_unless(count($profiles) === 1 && ($profiles[0]['name'] ?? '') === 'SVS Api Test' && (int) ($profiles[0]['id'] ?? 0) === 1, 409);
$me = $read('3.0/users/me');
$step = 'connected-user';
abort_unless(is_int($me['id'] ?? null) && $me['id'] > 0, 409);
$step = 'contact-owner-setting';
$db->transaction(function () use ($db, $tenant, $actor, $binding, $me) {
    Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
    abort_unless(hash_equals($binding, app(BexioSandboxFixtureService::class)->connectionHash($tenant)), 409);
    $user = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', 'BEXIO_USER_ID')->sole();
    abort_unless((int) Crypt::decryptString($user->encrypted_value) === $me['id'], 409);
    if (! $user->enabled) {
        $user->forceFill(['enabled' => true])->saveOrFail();
        $db->table('clubunio.setting_changes')->insert(['tenant_id' => $tenant->id, 'setting_id' => $user->id, 'actor_id' => $actor->id]);
    }
    $owner = Setting::where('tenant_id', $tenant->id)->where('area', 'bexio')->where('key', 'BEXIO_OWNER_ID')->first();
    if ($owner) {
        abort_unless($owner->enabled && (int) Crypt::decryptString($owner->encrypted_value) === $me['id'], 409);
    } else {
        $owner = new Setting;
        $owner->forceFill(['tenant_id' => $tenant->id, 'area' => 'bexio', 'key' => 'BEXIO_OWNER_ID',
            'label' => 'Bexio OWNER_ID', 'value_type' => 'integer', 'is_secret' => false, 'enabled' => true,
            'encrypted_value' => Crypt::encryptString((string) $me['id'])])->saveOrFail();
        $db->table('clubunio.setting_changes')->insert(['tenant_id' => $tenant->id, 'setting_id' => $owner->id, 'actor_id' => $actor->id]);
    }
});
$step = 'country-catalog';
$catalog = app(BexioContactClient::class)->countries($tenant);
echo json_encode(['country_catalog_fields' => array_keys($catalog[0] ?? []), 'country_count' => count($catalog)], JSON_THROW_ON_ERROR).PHP_EOL;
$step = 'contact-payload-mapping';
$recipient = BillingRecipient::where('tenant_id', $tenant->id)->where('active', true)
    ->whereIn('email_field', ['email', 'mother_email', 'father_email'])->orderBy('id')->firstOrFail();
$country = Country::where('tenant_id', $tenant->id)->where('active', true)->where('code', 'CH')->firstOrFail();
$synthetic = new Member;
$synthetic->forceFill(['id' => 2147000000, 'tenant_id' => $tenant->id, 'member_number' => 2147000000,
    'first_name' => 'Synthetic', 'last_name' => 'DEV mapping check', 'country_id' => $country->id,
    'billing_recipient_id' => $recipient->id, 'email' => 'synthetic@example.invalid',
    'mother_email' => 'synthetic@example.invalid', 'father_email' => 'synthetic@example.invalid']);
$synthetic->setRelation('billingRecipient', $recipient)->setRelation('country', $country);
$mapping = app(BexioContactPayload::class)->build($tenant, $synthetic);
abort_unless($mapping['nr'] === '2147000000' && $mapping['user_id'] === $me['id'] && $mapping['owner_id'] === $me['id'], 409);
$flags = ['BEXIO_CONTACT_SYNC_ENABLED' => 'true', 'BEXIO_CONTACT_SYNC_ALLOW_WRITES' => 'true',
    'BEXIO_CONTACT_SYNC_AUTOMATIC' => 'true', 'BEXIO_INVOICE_IMPORT_ALLOW_READS' => 'true',
    'BEXIO_INVOICE_IMPORT_AUTOMATIC' => 'true', 'BEXIO_INVOICE_IMPORT_PAGE_SIZE' => '10'];
abort_if(is_link($root.'/.env'), 409);
$env = file_get_contents($root.'/.env');
foreach ($flags as $key => $value) {
    $env = preg_replace('/^'.preg_quote($key, '/').'=.*(?:\r?\n|$)/m', '', $env);
}
$env = rtrim($env).PHP_EOL;
foreach ($flags as $key => $value) {
    $env .= $key.'='.$value.PHP_EOL;
}
file_put_contents($root.'/.env', $env);
$cache = require $root.'/bootstrap/cache/config.php';
$cache['clubunio-bexio-contacts'] = ['enabled' => true, 'allow_writes' => true, 'automatic' => true];
$cache['clubunio-bexio-invoices'] = ['allow_reads' => true, 'automatic' => true, 'page_size' => 10];
file_put_contents($root.'/bootstrap/cache/config.php', '<?php return '.var_export($cache, true).';'.PHP_EOL);
echo "DEV sandbox identity/user verified; owner setting audited and feature flags enabled. No business request sent.\n";
