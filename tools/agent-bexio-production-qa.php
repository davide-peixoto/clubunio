<?php

// Read-only provider acceptance after a gated release. No invoice POST, mail or payment.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '/home/runcloud/webapps/ClubUnioProd') exit(2);
$root = $argv[1];
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, json_encode(['failed' => true, 'class' => get_class($e),
        'status' => method_exists($e, 'getStatusCode') ? $e->getStatusCode() : (int) $e->getCode()])."\n"); exit(1);
});
$db = Illuminate\Support\Facades\DB::connection('clubunio');
abort_unless(config('app.url') === 'https://app.clubunio.com' && $db->getDriverName() === 'pgsql'
    && $db->getDatabaseName() === 'clubunio_prod'
    && $db->selectOne('select current_user as name')->name === 'clubunio_prod_app', 403);
$tenant = App\ClubUnio\Models\Tenant::where('slug', 'sv-sissach')->sole();
abort_unless((int) $tenant->id === 12 && $tenant->accounting_provider === 'bexio', 409);
$gate = app(App\ClubUnio\Assistant\AssistantBexioEnvironment::class);
abort_unless($gate->allows($tenant) && ! $gate->allows((new App\ClubUnio\Models\Tenant)->forceFill(['id' => 0])), 409);
$token = app(App\ClubUnio\Services\BexioConnectionService::class)->accessToken($tenant);
$client = $gate->client($tenant);
abort_unless($client instanceof App\ClubUnio\Assistant\AssistantBexioCompanyClient, 409);
$client->verify($token);
echo json_encode(['target' => 'prod', 'tenant_id' => 12, 'read_only' => true, 'failed' => false,
    'checks' => ['native_runtime_role', 'exact_prod_environment', 'only_pinned_club_enabled',
        'independent_connection_binding', 'live_company_profile_pin'], 'invoice_posts' => 0, 'outbound_delivery' => 0])."\n";
