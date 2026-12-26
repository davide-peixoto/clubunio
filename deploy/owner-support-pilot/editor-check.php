<?php
use App\ClubUnio\Services\{PlatformAdministrationService, PlatformSupportMetrics, PlatformWikiReader, PlatformWikiEditor};
use Illuminate\Support\Facades\DB;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){fwrite(STDERR, get_class($e).' at '.$e->getLine().PHP_EOL);exit(1);});
function checkWiki($ok): void { if (!$ok) throw new LogicException('Wiki verification failed'); }
$env = $argv[1];
$cfg = config('clubunio-platform-oidc');
$db = DB::connection('clubunio');
checkWiki(in_array($env, ['dev','stage'], true) && $cfg['client'] === 'clubunio-platform-'.$env
    && $cfg['issuer'] === 'https://auth.clubunio.com/realms/clubunio'
    && $db->selectOne('select current_database() n')->n === 'clubunio_'.$env
    && App\ClubUnio\Http\PlatformOidcController::required()
    && config('clubunio-owner-erpnext.origin') === 'https://erp-dev.clubunio.com');
$editors = 0;
$editor = app(PlatformWikiEditor::class);
$wikiEditor = $editor->available($env);
checkWiki($wikiEditor);
foreach ($cfg['subjects'] as $subject => $id) {
    $actor = App\ClubUnio\Models\Account::find($id);
    if (!app(PlatformAdministrationService::class)->allowed($actor)) continue;
    foreach (['de','en'] as $wikiLocale) {
        app()->setLocale($wikiLocale);
        $wikiDrafts = app(PlatformWikiReader::class)->fetch($env, $wikiLocale, $subject);
        checkWiki(array_keys($wikiDrafts) === ['platform','club_staff']);
        $html = view('clubunio.support.platform-wiki',compact('wikiDrafts','wikiEditor','wikiLocale'))->render();
        checkWiki(substr_count($html,'value="wiki_draft"') === 2 && !str_contains($html,'platform_wiki.'));
        $draft = ['scope'=>'platform', 'locale'=>$wikiLocale, 'version'=>str_repeat('0',64)] + $wikiDrafts['platform'];
        checkWiki($editor->save($env,$subject,$draft) === 'conflict');
    }
    $editors++;
}
checkWiki($editors > 0);
$metrics = app(PlatformSupportMetrics::class)->dashboard();
$panel = view('clubunio.support.platform-dashboard',compact('metrics'))->render();
checkWiki(!str_contains($panel,'support_metrics.'));
echo json_encode(['env'=>$env,'editors'=>$editors,'locales'=>2,'conflicts_denied'=>2*$editors,
    'cases'=>$metrics['counts']['total']]),PHP_EOL;
