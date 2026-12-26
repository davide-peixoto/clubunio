<?php
// Runs only as the application OS identity over stdin. Outputs pseudonyms to the provisioning process.
use Illuminate\Support\Facades\DB;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$env = $argv[1];
$cfg = config('clubunio-platform-oidc');
$db = DB::connection('clubunio');
if (!in_array($env, ['dev','stage'], true) || $cfg['client'] !== 'clubunio-platform-'.$env
    || $cfg['issuer'] !== 'https://auth.clubunio.com/realms/clubunio'
    || $db->selectOne('select current_database() n')->n !== 'clubunio_'.$env
    || !App\ClubUnio\Http\PlatformOidcController::required()) exit(1);
$key = file_get_contents(storage_path("app/private/owner-wiki-editor-$env.key"));
if (strlen($key) !== 32) exit(2);
$editors = [];
foreach ($cfg['subjects'] as $subject => $id) {
    if (!is_int($id) || !is_string($subject) || !$subject || count(array_keys($cfg['subjects'], $id, true)) !== 1) exit(3);
    $actor = App\ClubUnio\Models\Account::find($id);
    if ($actor && $actor->active && !$actor->api_only && app(App\ClubUnio\Services\PlatformAdministrationService::class)->allowed($actor)) {
        $editors[] = hash_hmac('sha256', "editor:$env:$subject", $key);
    }
}
echo json_encode($editors, JSON_THROW_ON_ERROR);
