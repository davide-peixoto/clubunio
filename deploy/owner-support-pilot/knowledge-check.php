<?php
use App\ClubUnio\Services\{ClubKnowledge,ClubKnowledgeAnswer};
use Illuminate\Support\Facades\DB;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){fwrite(STDERR,get_class($e).' at '.$e->getLine().PHP_EOL);exit(1);});
function confirmGuide($ok): void { if (!$ok) throw new LogicException('KB check failed'); }
$env=$argv[1];
$tenant=match($env){'dev'=>4,'stage'=>3};
$db=DB::connection('clubunio');
$cfg=config('clubunio-platform-oidc');
confirmGuide($db->selectOne('select current_database() n')->n === 'clubunio_'.$env && $cfg['client']==='clubunio-platform-'.$env);
$kb=app(ClubKnowledge::class);
$bot=app(ClubKnowledgeAnswer::class);
$actor=App\ClubUnio\Models\Account::findOrFail(array_values($cfg['subjects'])[0]);
$clubName='SV Sissach';
$seen=0;
$rows=$db->table('clubunio.club_knowledge_articles')->where('tenant_id',$tenant)->whereNotNull('release_ref');
confirmGuide($rows->count()===6);
$live=(clone $rows)->where('state','published')->count();
confirmGuide(in_array($live,[0,6],true));
$db->beginTransaction();
try {
    foreach (['de','en'] as $language) {
        app()->setLocale($language);
        $categories=$db->table('clubunio.club_knowledge_categories')->where(['tenant_id'=>$tenant,'locale'=>$language])->get();
        $entries=(clone $rows)->where('locale',$language)->get();
        foreach($entries as $item) $item->category=$categories->firstWhere('id',$item->category_id)->name;
        $html=view('clubunio.support.club-knowledge',compact('categories','entries','language','clubName','actor'))->render();
        confirmGuide(!str_contains($html,'club_knowledge.') && str_contains($html,e($entries[0]->title)));
        confirmGuide($kb->published($tenant,$language)->count()===($live ? 3 : 0));
    }
    // Simulate visibility only in this uncommitted transaction. No reviewer account or login.
    if (!$live) (clone $rows)->where('state','pending')->update(['state'=>'published']);
    foreach(['de','en'] as $language) {
        foreach($kb->published($tenant,$language) as $page) {
            $answer=$bot->answer($page->title,$tenant,true,false,$language);
            confirmGuide($answer['text']===$page->body && $answer['article']['id']==='kb-'.$page->id
                && !$bot->answer($page->title,$tenant,false,false,$language)
                && !$bot->answer($page->title,$tenant+1,true,false,$language));
            $seen++;
        }
    }
    confirmGuide($seen===6);
    (clone $rows)->update(['state'=>'withdrawn']);
    confirmGuide(!$bot->answer($page->title,$tenant,true,false,$language));
} finally { $db->rollBack(); }
confirmGuide((clone $rows)->where('state','published')->count()===$live);
echo json_encode(['env'=>$env,'languages'=>2,'published'=>$live,'tested'=>$seen,'withdrawal'=>true]),PHP_EOL;
