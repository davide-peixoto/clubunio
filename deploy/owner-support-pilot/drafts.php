<?php

// CLI-only pilot. The runner supplies a reviewed base64 JSON catalogue on stdin.
use App\ClubUnio\Services\{OwnerErpNextClient, SupportAccess};
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') exit(1);
function pilotCheck(bool $ok, string $reason): void
{
    if (!$ok) throw new LogicException($reason);
}

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, get_class($e).' at line '.$e->getLine().PHP_EOL);
    exit(1);
});
[, $env, $mode] = $argv;
pilotCheck(in_array($env, ['dev','stage'], true) && in_array($mode, ['check','rehearse','apply','verify'], true), 'target');
$db = DB::connection('clubunio');
pilotCheck($db->selectOne('select current_database() n')->n === 'clubunio_'.$env, 'database');
$client = app(OwnerErpNextClient::class);
pilotCheck($client->enabled() && $client->origin() === 'https://erp-dev.clubunio.com'
    && config('clubunio-owner-erpnext.namespace') === 'clubunio-'.$env, 'owner');
pilotCheck(config('clubunio-support.enabled') && array_keys(config('clubunio-languages.enabled')) === ['de','en'], 'languages');
$catalogue = json_decode(base64_decode('PILOT_ARTICLES', true), true, 16, JSON_THROW_ON_ERROR);
$access = app(SupportAccess::class);
$inserted = $missing = $hidden = 0;
$seen = [];
$db->beginTransaction();
try {
    $db->statement('SET LOCAL lock_timeout = \'2s\'');
    if (in_array($mode, ['apply','rehearse'], true)) {
        $db->statement('LOCK TABLE clubunio.support_articles IN SHARE ROW EXCLUSIVE MODE');
    }
    foreach ($catalogue as $article) {
        ['key'=>$key, 'locale'=>$locale, 'audience'=>$scope, 'title'=>$title, 'body'=>$body] = $article;
        pilotCheck(in_array($locale, ['de','en'], true) && !isset($seen[$key][$locale])
            && ($key === 'owner_issue_reply' ? $scope === 'platform' : ($key === 'club_escalation' && $scope === 'club_staff'))
            && trim($title) !== '' && mb_strlen($title) <= 160 && trim($body) !== '' && mb_strlen($body) <= 10000, 'catalogue');
        $seen[$key][$locale] = true;
        if ($scope !== 'platform') continue;
        $lookup = fn () => $db->table('clubunio.support_articles')->whereNull('tenant_id')
            ->where('locale', $locale)->where('title', $title);
        if (!$lookup()->exists()) {
            ++$missing;
            pilotCheck($mode !== 'verify', 'missing');
            if ($mode === 'check') continue;
            $db->table('clubunio.support_articles')->insert(compact('locale','title','body')
                + ['audience'=>'platform','tenant_id'=>null,'published'=>false]);
            ++$inserted;
        }
        $row = $lookup()->sole();
        pilotCheck($row->body === $body && !$row->published && $row->audience === 'platform' && $row->video_url === null, 'conflict');
        foreach ([[null,false,false],[null,false,true],[0,false,false],[0,true,false]] as [$club,$staff,$platform]) {
            pilotCheck(!$access->articles($club, $staff, $platform, $locale)->where('id', $row->id)->exists(), 'exposure');
            ++$hidden;
        }
    }
    pilotCheck(count($catalogue) === 4 && count($seen) === 2, 'language pairs');
    if ($mode === 'apply') $db->commit();
    else $db->rollBack();
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
echo json_encode(compact('env','mode','missing','inserted','hidden')), PHP_EOL;
