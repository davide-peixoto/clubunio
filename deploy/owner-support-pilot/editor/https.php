<?php
// Native smoke check against the encrypted HTTPS endpoints. Saves identical content only.
use App\ClubUnio\Services\PlatformWikiReader;
use Illuminate\Support\Facades\Http;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) { fwrite(STDERR, get_class($e).' at '.$e->getLine().PHP_EOL); exit(1); });
$env = $argv[1];
$cfg = config('clubunio-platform-oidc');
if (!in_array($env, ['dev','stage'], true) || $cfg['client'] !== 'clubunio-platform-'.$env
    || $cfg['issuer'] !== 'https://auth.clubunio.com/realms/clubunio'
    || !App\ClubUnio\Http\PlatformOidcController::required()) exit(1);
$key = file_get_contents(storage_path("app/private/owner-wiki-editor-$env.key"));
$seen = 0;
foreach ($cfg['subjects'] as $subject => $id) {
    $actor = App\ClubUnio\Models\Account::find($id);
    if (!$actor || !$actor->active || $actor->api_only
        || !app(App\ClubUnio\Services\PlatformAdministrationService::class)->allowed($actor)) continue;
    $page = app(PlatformWikiReader::class)->fetch($env, 'en', $subject)['club_staff'] ?? null;
    if (!$page) exit(2);
    $fields = ['id'=>bin2hex(random_bytes(16)), 'env'=>$env, 'scope'=>'club_staff', 'locale'=>'en',
        'version'=>hash('sha256', $page['title']."\0".$page['body'])];
    $req = $fields + $page + ['editor'=>hash_hmac('sha256', "editor:$env:$subject", $key), 'time'=>time()];
    $nonce = random_bytes(24);
    $raw = $nonce.sodium_crypto_secretbox(json_encode($req, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $nonce, $key);
    $res = Http::withoutRedirecting()->connectTimeout(3)->timeout(12)->withBody($raw, 'application/octet-stream')
        ->post('https://erp-dev.clubunio.com/clubunio-kb/edit-'.$env);
    if (!$res->ok()) exit(3);
    $buf = $res->body();
    $response = json_decode(sodium_crypto_secretbox_open(substr($buf, 24), substr($buf, 0, 24), $key), true, 8, JSON_THROW_ON_ERROR);
    ksort($fields);
    ksort($response);
    if ($fields !== $response) exit(4);
    $seen++;
}
if (!$seen) exit(5);
echo $env.' verified HTTPS 200 for '.$seen.' editors'.PHP_EOL;
