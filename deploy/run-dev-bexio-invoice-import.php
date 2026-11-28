<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioInvoiceImportWorkService;
use App\ClubUnio\Services\SyncWorkService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Psr\Http\Message\RequestInterface;

// Explicit bounded DEV import acceptance: provider GET only, no real sends.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--read-only-page') {
    exit(1);
}
$root = realpath('/var/www/svs-laravel/current');
if ($root !== '/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1') {
    exit(1);
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error): void {
    fwrite(STDERR, 'DEV invoice acceptance failed ['.get_class($error).'; code='.(int) $error->getCode().']'.PHP_EOL);
    exit(1);
});
$db = DB::connection('clubunio');
abort_unless($db->getDatabaseName() === 'clubunio_dev' && config('app.url') === 'https://dev.clubunio.ch', 409);
Mail::fake();
Queue::fake();
Notification::fake();
Http::globalRequestMiddleware(function (RequestInterface $request) {
    abort_unless($request->getMethod() === 'GET' && $request->getUri()->getScheme() === 'https'
        && $request->getUri()->getHost() === 'api.bexio.com'
        && preg_match('~^/(?:2\.0/(?:company_profile|kb_invoice(?:/[1-9][0-9]*)?|contact/[1-9][0-9]*)|3\.0/currencies/[1-9][0-9]*)$~D', $request->getUri()->getPath()), 403);

    return $request;
});
$tenant = Tenant::where('slug', 'sv-sissach')->sole();
$service = app(BexioConnectionService::class);
$connection = $service->connection($tenant);
$actor = Account::findOrFail($connection['connected_by'] ?? 0);
$token = $service->accessToken($tenant);
$profile = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(25)->withoutRedirecting()
    ->get('https://api.bexio.com/2.0/company_profile');
abort_unless($profile->successful() && count($profile->json()) === 1 && $profile->json('0.name') === 'SVS Api Test', 409);
$id = app(BexioInvoiceImportWorkService::class)->request($actor, $tenant);
$result = app(SyncWorkService::class)->runInvoiceImport($actor, $tenant, $id);
echo json_encode(['work_item_id' => $id, 'result' => $result], JSON_THROW_ON_ERROR).PHP_EOL;
exit($result['error_code'] === null ? 0 : 1);
