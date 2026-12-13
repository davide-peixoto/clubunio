<?php

use App\ClubUnio\Integrations\Accounting\ErpNextSites;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Services\PlatformAdministrationService;
use App\Console\Commands\ProvisionErpNextDevSite;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--dev-rollback' || !isset($argv[2], $argv[3])) {
    throw new LogicException('Usage: php check-dev-provisioning.php --dev-rollback DEV_APP PREPARED_FILES');
}
$root = realpath($argv[2]) ?: throw new RuntimeException('Invalid DEV application path');
$overlay = realpath($argv[3]) ?: throw new RuntimeException('Invalid DEV overlay path');
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$db = DB::connection('clubunio');
if ($db->getDriverName() !== 'pgsql' || $db->getDatabaseName() !== 'clubunio_dev'
    || config('app.url') !== 'https://dev.clubunio.ch') {
    throw new LogicException('Expected ClubUnio DEV PostgreSQL connection');
}
$identity = $db->selectOne('SELECT current_database() AS database, current_user AS role, current_schema() AS schema');
if ($identity->database !== 'clubunio_dev' || $identity->role !== 'clubunio_dev_app' || $identity->schema !== 'clubunio') {
    throw new LogicException('Unexpected DEV database identity');
}
foreach (['erpnext_site_requests', 'erpnext_sites', 'erpnext_invoice_transfers', 'erpnext_expense_transfers'] as $table) {
    if (!Schema::connection('clubunio')->hasTable('clubunio.'.$table)) {
        throw new LogicException('Required DEV schema is missing: '.$table);
    }
}

foreach ([
    ErpNextSites::class => 'app/ClubUnio/Integrations/Accounting/ErpNextSites.php',
    App\ClubUnio\Integrations\Accounting\ErpNextSiteRequests::class => 'app/ClubUnio/Integrations/Accounting/ErpNextSiteRequests.php',
    App\ClubUnio\Integrations\Accounting\ErpNextSiteLifecycle::class => 'app/ClubUnio/Integrations/Accounting/ErpNextSiteLifecycle.php',
    App\ClubUnio\Services\ErpNextConfiguration::class => 'app/ClubUnio/Services/ErpNextConfiguration.php',
    PlatformAdministrationService::class => 'app/ClubUnio/Services/PlatformAdministrationService.php',
    ProvisionErpNextDevSite::class => 'app/Console/Commands/ProvisionErpNextDevSite.php',
] as $class => $file) {
    // Avoid replacing any class already loaded during bootstrap. Prefer the prepared release.
    if (!class_exists($class, false)) {
        require_once $overlay.'/'.$file;
    }
}
$kernel->registerCommand(new ProvisionErpNextDevSite());
config([
    'clubunio-erpnext.enabled' => true,
    'clubunio-erpnext-sites.enabled' => true,
    'clubunio-erpnext-sites.provisioning_enabled' => true,
]);
Http::preventStrayRequests();
Process::preventStrayProcesses();

$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$slug = 'erpnext-pilot-rollback-'.bin2hex(random_bytes(6));
$db->beginTransaction();
try {
    $operator = new Account;
    $admin = new Account;
    foreach (['operator' => $operator, 'admin' => $admin] as $role => $account) {
        $account->forceFill([
            'username' => $slug.'-'.$role.'@example.invalid', 'display_name' => 'Synthetic ERPNext DEV '.$role,
            'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'active' => true, 'api_only' => false,
        ])->save();
    }
    $db->table('clubunio.platform_admins')->insert(['account_id' => $operator->id]);
    $club = app(PlatformAdministrationService::class)->create($operator, [
        'name' => 'Synthetic ERPNext DEV rehearsal', 'slug' => $slug, 'username' => $admin->username,
        'reason' => 'Rollback-only ERPNext DEV provisioning rehearsal',
        'erpnext' => [
            'enabled' => '1', 'company_abbr' => 'PILOT', 'language' => 'en',
            'fiscal_year_start' => '2026-07-01', 'fiscal_year_end' => '2027-06-30',
            'street' => 'Teststrasse', 'house_number' => '1', 'postal_code' => '4410', 'city' => 'Liestal',
        ],
    ]);
    $requests = $db->table('clubunio.erpnext_site_requests')->where('tenant_id', $club->id);
    $row = (clone $requests)->sole();
    $expect($row->state === 'queued', 'New club did not enqueue one request');
    $origin = ErpNextSites::origin($row->id);
    $apiKey = bin2hex(random_bytes(12));
    $apiSecret = bin2hex(random_bytes(24));
    $bearer = bin2hex(random_bytes(32));
    $calls = 0;
    Process::fake(function ($process) use (&$calls, $expect, $row, $origin, $apiKey, $apiSecret, $bearer, $club) {
        $expect($process->command === ['/usr/local/libexec/clubunio-erpnext-dev-prepare'], 'Unexpected operator command');
        $instructions = json_decode($row->payload, true, 16, JSON_THROW_ON_ERROR);
        $expect($process->input === json_encode($instructions['request'], JSON_THROW_ON_ERROR), 'Site request changed across retries');
        if (++$calls === 1) {
            return Process::result(exitCode: 1);
        }
        return Process::result(json_encode([
            'manifest' => [
                'environment' => 'dev', 'site_uuid' => $row->id, 'origin' => $origin, 'company' => $club->name,
                'state' => 'awaiting_review', 'template_version' => 'ch-club-v1', 'connection' => [
                    'company' => $club->name, 'company_address' => 'Synthetic billing', 'territory' => 'Switzerland',
                    'customer_group' => 'Individual', 'item_code' => 'SYNTHETIC-DUES',
                    'income_account' => 'Synthetic dues', 'due_days' => 30,
                ],
            ],
            'api_key' => $apiKey, 'api_secret' => $apiSecret, 'authorization_bearer' => $bearer,
        ], JSON_THROW_ON_ERROR));
    });
    $expect(Artisan::call('clubunio:erpnext-provision-dev', ['--tenant' => $club->id]) === 1, 'Unbound site was not rejected');
    $expect($club->fresh()->accounting_provider === 'none' && (clone $requests)->value('failure_code') === 'operator_unavailable',
        'Failed binder activated the provider or failed to schedule a retry');

    Http::fake([$origin.'/api/method/clubunio_accounting.sso.health' => Http::response(['message' => [
        'environment' => 'dev', 'site_uuid' => $row->id, 'company' => $club->name,
        'site' => parse_url($origin, PHP_URL_HOST), 'reference_field' => true, 'sso' => true,
    ]])]);
    (clone $requests)->update(['available_at' => now()]);
    $expect(Artisan::call('clubunio:erpnext-provision-dev', ['--tenant' => $club->id]) === 0, 'Bound retry did not activate');
    $expect(Artisan::call('clubunio:erpnext-provision-dev', ['--tenant' => $club->id]) === 0, 'Completed request did not replay safely');
    $expect($calls === 2 && (clone $requests)->value('state') === 'complete', 'Completed request ran twice');
    $expect($club->fresh()->accounting_provider === 'erpnext' && app(ErpNextSites::class)->activeSite($club->id)?->id === $row->id,
        'Provider and site binding did not activate together');
} finally {
    while ($db->transactionLevel() > 0) {
        $db->rollBack();
    }
}
$expect(!$db->table('clubunio.tenants')->where('slug', $slug)->exists(), 'Synthetic club remained after rollback');
echo "{\"dev_native_postgres\":true,\"queued_after_club_create\":true,\"unbound_rejected\":true,\"repeat_safe\":true,\"rolled_back\":true,\"transport\":\"fixture\"}\n";
