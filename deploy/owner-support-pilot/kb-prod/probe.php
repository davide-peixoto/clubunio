<?php
// Read-only verification on the active PROD instance. No actor impersonation or login.
use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Services\{ClubKnowledge,ClubKnowledgeAnswer,KeycloakWebAssurance};
use Illuminate\Support\Facades\DB;
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){fwrite(STDERR,get_class($e).' at '.$e->getLine().PHP_EOL);exit(1);});
function ensureKb($ok): void { if (!$ok) throw new LogicException('KB check failed'); }
$cfg = config('clubunio-platform-oidc');
$db = DB::connection('clubunio');
$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION READ ONLY');
    ensureKb($db->selectOne('select current_database() n')->n === 'clubunio_prod'
        && $cfg['client']==='clubunio-platform-prod' && $cfg['origin']==='https://app.clubunio.com'
        && $cfg['issuer']==='https://auth.clubunio.com/realms/clubunio'
        && PlatformOidcController::required() && KeycloakWebAssurance::level(true)
        && config('clubunio-support.enabled'));
    $service=app(ClubKnowledge::class);
    $assistant=app(ClubKnowledgeAnswer::class);
    $checks=0;
    foreach (['de','en'] as $language) {
        app()->setLocale($language);
        $rows=$db->table('clubunio.club_knowledge_articles')->where(['tenant_id'=>12,'locale'=>$language])
            ->whereNotNull('release_ref')->get();
        $live=$service->published(12,$language);
        ensureKb($rows->count()===3 && $rows->where('state',$argv[1])->count()===3
            && $live->count()===($argv[1]==='published'?3:0) && $service->published(0,$language)->isEmpty());
        foreach ($rows as $row) {
            $result=$assistant->answer($row->title,12,true,false,$language);
            if ($argv[1]==='published') {
                $published=$live->where('id',$row->id)->sole();
                ensureKb($published->body===$row->body && $result['text']===$row->body
                    && $result['article']['id']==='kb-'.$row->id && $result['article']['revision']===(int)$row->revision);
            } else ensureKb($result===null);
            ensureKb($assistant->answer($row->title,13,true,false,$language)===null
                && $assistant->answer($row->title,12,false,false,$language)===null
                && $assistant->answer($row->title,12,true,true,$language)===null);
            $checks++;
        }
    }
    echo json_encode(['status'=>'ok','state'=>$argv[1],'articles'=>$checks,'denied'=>$checks*3]),PHP_EOL;
} finally {
    $db->rollBack();
}
