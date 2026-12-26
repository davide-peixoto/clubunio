<?php
// Pilot only. Verify that an unpublished guide cannot reappear via the old FAQ.
use App\ClubUnio\Services\{HelpLibrary, SupportKnowledge};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error) {
    fwrite(STDERR, get_class($error).' '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
});
function ensure(bool $valid): void {
    if (!$valid) throw new LogicException('Library rollback probe failed');
}
$env = $argv[1];
$db = DB::connection('clubunio');
ensure(in_array($env,['dev','stage'],true));
ensure($db->selectOne('select current_database() as db')->db === 'clubunio_'.$env);
$service = app(SupportKnowledge::class);
$library = app(HelpLibrary::class);
$count = 0;
foreach (['de','en'] as $locale) {
    foreach (['web','app'] as $surface) {
        $row = $db->table('clubunio.help_library')->where(compact('locale','surface'))
            ->where(['guide_key'=>'login','revision'=>1,'state'=>'published']);
        $before = $service->articles($locale,$surface);
        ensure(isset($before['login']));
        $db->beginTransaction();
        try {
            $db->statement("SET LOCAL lock_timeout = '1s'");
            ensure((clone $row)->update(['state'=>'withdrawn']) === 1);
            $remaining = $before;
            unset($remaining['login']);
            ensure($service->articles($locale,$surface) === $remaining);
            ensure(!isset($service->articles($locale,$surface,$before['login']['title'])['login']));
            ensure(array_keys($library->published($locale,$surface)) === array_keys($remaining));
        } finally {
            $db->rollBack();
        }
        ensure($row->count() === 1 && $service->articles($locale,$surface) === $before);
        $count++;
    }
}
echo json_encode(['status'=>'ok','env'=>$env,'rollbacks'=>$count], JSON_THROW_ON_ERROR);
