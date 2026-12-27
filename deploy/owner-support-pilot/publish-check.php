<?php
use App\ClubUnio\Services\{SupportPilotAssignment,SupportWikiReleases,PlatformWikiReader,PlatformWikiEditor};
use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){fwrite(STDERR,get_class($e).' at '.$e->getLine().PHP_EOL);exit(1);});
function expectWiki($ok): void { if (!$ok) throw new LogicException('Native check failed'); }
$env=$argv[1];
$tenant=match($env){'dev'=>4,'stage'=>3};
$db=DB::connection('clubunio');
$cfg=config('clubunio-platform-oidc');
expectWiki($db->selectOne('select current_database() n')->n === 'clubunio_'.$env && $cfg['client']==='clubunio-platform-'.$env);
$service=app(SupportWikiReleases::class);
$id=app(SupportPilotAssignment::class)->defaultEditor($tenant);
expectWiki($id && !app(SupportPilotAssignment::class)->defaultEditor($tenant+1));
$actor=Account::findOrFail($id);
$subject=array_search($id,$cfg['subjects'],true);
$wikiEditor=true;
foreach(['de','en'] as $wikiLocale) {
    app()->setLocale($wikiLocale);
    $wikiDrafts=app(PlatformWikiReader::class)->fetch($env,$wikiLocale,$subject);
    $wikiReleases=$service->listing($wikiLocale);
    expectWiki(isset($wikiReleases[$tenant],$wikiDrafts['club_staff']));
    $html=view('clubunio.support.platform-wiki',compact('wikiDrafts','wikiReleases','wikiEditor','wikiLocale','actor'))->render();
    expectWiki(str_contains($html,'wiki_release') && !str_contains($html,'platform_wiki.'));
    $page=$wikiDrafts['club_staff'];
    $hash=PlatformWikiEditor::version($page['title'],$page['body']);
    $status=app(PlatformWikiEditor::class)->save($env,$subject,['scope'=>'club_staff','locale'=>$wikiLocale,'version'=>$hash,'action'=>'review']);
    expectWiki($status==='saved');
}
echo json_encode(['env'=>$env,'languages'=>2,'assignment'=>true,'form'=>true,'review'=>$status]),PHP_EOL;
