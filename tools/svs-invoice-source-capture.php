<?php

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\BexioConnectionService;
use App\ClubUnio\Services\BexioInvoiceImportClient;
use App\ClubUnio\Services\BexioSandboxFixtureService;
use App\ClubUnio\Services\ModulePermissionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Explicit one-off operator read: no invoice mutations, messages, or scheduled work. */
umask(0077);
$root = '/home/runcloud/webapps/ClubUnioProd';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, $e::class.' code '.$e->getCode().'; private capture stopped'.PHP_EOL);
    exit(1);
});
abort_unless(PHP_SAPI === 'cli' && posix_geteuid() === 0, 403);
$home = '/root/clubunio-releases/invoice-reconciliation-20261208/source';
abort_if(is_dir($home), 409);
mkdir($home, 0700, true);
mkdir($home.'/reads', 0700);
$db = DB::connection('clubunio');
abort_unless($db->getDatabaseName() === 'clubunio_prod' && $db->transactionLevel() === 0, 409);
$t = Tenant::where('slug', 'sv-sissach')->sole();
abort_unless((int) $t->id === 12, 409);
$a = Account::findOrFail(2);
abort_unless(BexioConnectionService::canManage($a, $t), 403);
app(ModulePermissionService::class)->authorize($a, $t, 'invoices', 'sync');
$connection = app(BexioConnectionService::class);
$identity = app(BexioSandboxFixtureService::class);
$hash = $identity->connectionHash($t);
$client = app(BexioInvoiceImportClient::class);
$all = [];
$last = 0;
for ($page = 0; $page < 100; $page++) {
    $rows = $client->invoices($t, $hash, $page * 100, 100);
    foreach ($rows as $row) {
        $id = BexioInvoiceImportClient::id($row['id']);
        abort_unless((int) $id > $last && ! isset($all[$id]), 409);
        $all[$id] = $row;
        $last = (int) $id;
    }
    if (count($rows) < 100) {
        break;
    }
    abort_if($page === 99, 422);
}
file_put_contents($home.'/remote-invoices.enc', Crypt::encryptString(json_encode($all, JSON_THROW_ON_ERROR)));
$contacts = array_values(array_unique(array_column($all, 'contact_id')));
$currencies = array_values(array_unique(array_column($all, 'currency_id')));
$paths = [];
foreach (array_keys($all) as $id) {
    $paths[] = '2.0/kb_invoice/'.$id;
}
foreach ($contacts as $id) {
    $paths[] = '2.0/contact/'.BexioInvoiceImportClient::id($id).'?show_archived=1';
}
foreach ($currencies as $id) {
    $paths[] = '3.0/currencies/'.BexioInvoiceImportClient::id($id);
}
$manifest = ['connection_hash' => $hash, 'invoices' => count($all), 'total' => count($paths), 'completed' => 0, 'started_at' => gmdate('c'), 'complete' => false, 'business_methods' => ['GET']];
$save = function () use (&$manifest, $home) {
    $manifest['updated_at'] = gmdate('c');
    file_put_contents($home.'/capture.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX);
};
$save();
$lastOutput = time();
foreach (array_chunk($paths, 5) as $chunk) {
    abort_unless(hash_equals($hash, $identity->connectionHash($t)) && $db->transactionLevel() === 0, 409);
    $token = $connection->accessToken($t);
    $responses = Http::pool(function (Pool $pool) use ($chunk, $token) {
        $out = [];
        foreach ($chunk as $path) {
            $out[] = $pool->as($path)->withToken($token)->acceptJson()->connectTimeout(5)->timeout(30)->withoutRedirecting()->get('https://api.bexio.com/'.$path);
        }

return $out;
    });
    abort_unless(hash_equals($hash, $identity->connectionHash($t)), 409);
    foreach ($chunk as $path) {
        $res = $responses[$path] ?? null;
        $missing = $res instanceof Response && $res->status() === 404 && str_starts_with($path, '2.0/contact/');
        if (! $res instanceof Response || (! $res->successful() && ! $missing)) {
            throw new RuntimeException('Provider read failed', $res instanceof Response ? $res->status() : 502);
        }
        $body = $missing ? '{}' : $res->body();
        abort_unless(strlen($body) <= 8_000_000 && is_array(json_decode($body, true, 512, JSON_THROW_ON_ERROR)), 502);
        $record = ['path' => $path, 'status' => $res->status(), 'body' => $body, 'read_at' => gmdate('c'), 'connection_hash' => $hash];
        file_put_contents($home.'/reads/'.hash('sha256', $path).'.enc', Crypt::encryptString(json_encode($record, JSON_THROW_ON_ERROR)), LOCK_EX);
        $manifest['completed']++;
    }
    $save();
    if (time() - $lastOutput >= 20) {
        echo json_encode(['completed' => $manifest['completed'], 'total' => $manifest['total']]).PHP_EOL;
        flush();
        $lastOutput = time();
    }
    usleep(300000);
}
$manifest['complete'] = true;
$save();
echo json_encode(['complete' => true, 'invoices' => count($all), 'completed' => $manifest['completed'], 'business_methods' => ['GET']]).PHP_EOL;
