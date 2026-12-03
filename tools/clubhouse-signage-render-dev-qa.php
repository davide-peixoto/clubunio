<?php
// Authenticated component renders with an ephemeral in-memory CLI session; no browser login claimed.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Pages\SignagePreview;
use App\ClubUnio\Services\ActiveTenant;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\{DB,Http,Mail,Queue,Notification};
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='dev')exit(2);
require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
abort_unless(gethostname()==='svs-pi-server'&&DB::connection('clubunio')->getDatabaseName()==='clubunio_dev',403);
Http::preventStrayRequests();Mail::fake();Queue::fake();Notification::fake();
$actor=Account::findOrFail(3);$tenant=Tenant::whereKey(4)->where('slug','sv-sissach')->sole();
Filament::setCurrentPanel(Filament::getPanel('clubunio'));
Filament::auth()->setUser($actor);Filament::setTenant($tenant,isQuiet:true);
$session=$app['session']->driver('array');$session->start();
$request=Illuminate\Http\Request::create('https://dev.clubunio.ch/signage-preview?displayMode=clubhouse&previewDrafts=1');
$request->setLaravelSession($session);$app->instance('request',$request);$request->setUserResolver(fn()=>$actor);
app(ActiveTenant::class)->select($request,$tenant);view()->share('errors',new Illuminate\Support\ViewErrorBag);
$results=[];
foreach(['de','en'] as $locale){
    app()->setLocale($locale);$start=microtime(true);
    $html=(string)Livewire\Livewire::mount(SignagePreview::class);
    abort_unless(str_contains($html,'data-clubhouse-signage')&&substr_count($html,'class="chs-menu-row"')===20&&substr_count($html,'class="chs-sponsor"')===4,500);
    abort_unless(str_contains($html,$locale==='en'?'Bratwurst with fries':'Bratwurst mit Pommes frites'),500);
    $results[$locale]=['items'=>20,'sponsors'=>4,'seconds'=>round(microtime(true)-$start,3)];
}
echo json_encode(['target'=>'dev','authenticated_component_renders'=>$results,'persistent_session'=>false,'provider_calls'=>false],JSON_THROW_ON_ERROR)."\n";
