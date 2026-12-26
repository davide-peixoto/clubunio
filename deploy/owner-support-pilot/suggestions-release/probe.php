<?php
use App\ClubUnio\Services\HelpSuggestions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error) {
    fwrite(STDERR,get_class($error).' '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
});
function ensure(bool $valid): void {
    if (!$valid) throw new LogicException('Guide suggestion verification failed');
}

$env = $argv[1];
ensure(in_array($env,['dev','stage','prod'],true));
$db = DB::connection('clubunio');
ensure($db->selectOne('select current_database() as db')->db === 'clubunio_'.$env);
$service = app(HelpSuggestions::class);
$titles = $answers = $sources = $noMatch = 0;
$db->beginTransaction();
try {
    $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);
        $current = [];
        foreach ($db->table('clubunio.help_library')->where('locale',$locale)->where('state','published')->get() as $row) {
            $guide = json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR);
            $current[$row->surface][$row->guide_key] = [
                'key'=>$row->guide_key,'surface'=>$row->surface,
                'title'=>$guide['title'],'revision'=>(int)$row->revision,'intro'=>$guide['intro'],
                'url'=>'/help?tab=knowledge&surface='.$row->surface.'#faq-'.$row->guide_key,
            ];
        }
        foreach (['web'=>82,'app'=>46] as $surface=>$expected) {
            ensure(count($current[$surface]) === $expected);
            foreach ($current[$surface] as $key=>$item) {
                $matches = $service->suggest($item['title'],$locale,$surface);
                ensure(array_is_list($matches) && count($matches)>0 && count($matches)<=3);
                ensure($matches[0]['key'] === $key && $matches[0]['surface'] === $surface);
                $titles++;
                foreach ($matches as $match) {
                    $published = $current[$match['surface']][$match['key']] ?? null;
                    ensure($published && $match == $published);
                    $sources++;
                }
                $answer = $service->answer($item['title'],$locale,$surface);
                ensure(is_array($answer) && $answer['guide'] === $matches[0]);
                ensure($answer['source'] === null && $answer['ai'] === false);
                ensure(is_string($answer['text']) && trim($answer['text']) !== '');
                $answers++;
            }
            ensure($service->suggest('zxqv987654321',$locale,$surface) === []);
            $handoff = $service->answer('zxqv987654321',$locale,$surface);
            ensure($handoff === ['text'=>trans('support.handoff',locale:$locale),'source'=>null,'ai'=>false]);
            $first = reset($current[$surface]);
            $follow = $service->answer($locale==='de' ? 'Wie weiter?' : 'What next?', $locale, $surface,
                                       $surface.':'.$first['key']);
            ensure($follow['guide'] == $first);
            $noMatch++;
        }
    }
} finally {
    $db->rollBack();
}
echo json_encode(['status'=>'ok']+compact('env','titles','answers','sources','noMatch'), JSON_THROW_ON_ERROR);
