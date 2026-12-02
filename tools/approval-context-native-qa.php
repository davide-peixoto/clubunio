<?php

// Read-only check of actual allowed queues; never select or apply a decision.
if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['dev','stage','prod'],true)) exit(2);
$root = realpath($argv[1]); chdir($root); require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection('clubunio');
if ($db->getDatabaseName() !== 'clubunio_'.$argv[2]) exit(2);
$actor = App\ClubUnio\Models\Account::where('username','davide.peixoto@svsissach.ch')->where('active',true)->sole();
$tenant = App\ClubUnio\Models\Tenant::where('slug','sv-sissach')->sole();
Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('clubunio'));
Filament\Facades\Filament::setTenant($tenant,isQuiet:true); Filament\Facades\Filament::auth()->setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests(); Illuminate\Support\Facades\Mail::fake();
$db->beginTransaction(); $db->statement('SET TRANSACTION READ ONLY'); $results = [];
try {
    $queue = app(App\ClubUnio\Services\ApprovalQueue::class);
    foreach (['de','en'] as $locale) {
        app()->setLocale($locale);
        foreach ($queue->kinds($actor,$tenant) as $kind => $label) {
            $list = $queue->rows($actor,$tenant,$kind,1);
            foreach ($list['rows'] as $row) {
                if (! filled($row['title']) || count($row['facts']) < 3) throw new LogicException('Missing business context');
                $html = view('clubunio.workspace.approval-entry',compact('row','kind'))->render();
                if (str_contains($html,'workspace.') || ! str_contains($html,'cu-approval-entry-facts')) throw new LogicException('Invalid entry rendering');
            }
            if ($list['rows']) {
                $first = $list['rows'][0]; $preview = $queue->preview($actor,$tenant,$kind,$first['id']);
                if ($preview['title'] !== $first['title'] || array_slice($preview['facts'],0,count($first['facts'])) !== $first['facts']) throw new LogicException('List/preview drift');
            }
            $results[$locale][$kind] = ['total'=>$list['count'],'rendered'=>count($list['rows']),'preview'=>! empty($list['rows'])];
        }
    }
    $db->rollBack(); echo json_encode(['target'=>$argv[2],'passed'=>true,'read_only'=>true,'queues'=>$results],JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    while ($db->transactionLevel()) $db->rollBack();
    fwrite(STDERR,json_encode(['failed'=>true,'class'=>$e::class,'reason'=>$e instanceof LogicException?$e->getMessage():null]).PHP_EOL); exit(1);
}
