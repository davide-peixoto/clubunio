<?php
// Stage/PROD business checks; every test record is rolled back.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{ClubhouseAccess,ClubhouseMenus,ClubhouseSignage,SignageService};
use Illuminate\Support\Facades\{DB,Http,Mail,Queue,Notification};
if(PHP_SAPI!=='cli'||!in_array($argv[1]??'',['stage','prod'],true))exit(2);
$target=$argv[1];
require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection('clubunio');abort_unless(in_array(gethostname(),['vps','vps.clubunio.com'],true)&&$db->getDatabaseName()==='clubunio_'.$target,403);
Http::preventStrayRequests();Mail::fake();Queue::fake();Notification::fake();
$tenant=Tenant::where('slug','sv-sissach')->sole();
$membership=$db->table('clubora.tenant_accounts as ta')->join('clubora.accounts as a','a.id','=','ta.account_id')->where('ta.tenant_id',$tenant->id)->where('ta.role','admin')->where('a.active',true)->where('a.api_only',false)->orderBy('a.id')->first(['a.id']);
abort_unless($membership,403);$actor=Account::findOrFail($membership->id);$s=app(ClubhouseSignage::class);$menus=app(ClubhouseMenus::class);
$checks=0;$check=function($condition)use(&$checks){if(!$condition)throw new RuntimeException('Native check '.($checks+1).' failed');$checks++;};
$before=$menus->query($tenant)->orderBy('id')->get()->toJson();$beforeConfig=$s->settings($tenant);
$db->beginTransaction();
try{
    $date=now('Europe/Zurich')->toDateString();
    $content=['version'=>1,'sections'=>[['title'=>'Testküche','title_en'=>'Test kitchen','category'=>'food','items'=>[
        ['name'=>'QA Angebot','name_en'=>'QA special','description'=>null,'price_chf'=>'14.50','allergens'=>[],'dietary'=>[]],
        ['name'=>'QA ausverkauft','description'=>null,'price_chf'=>'6.00','allergens'=>[],'dietary'=>[],'sold_out'=>true],
    ]]]];
    $id=$menus->save($actor,$tenant,null,['title_de'=>'QA Signage Entwurf','title_en'=>'QA signage draft','body_de'=>null,'body_en'=>null,
        'valid_from'=>$date,'valid_until'=>$date,'channels'=>['signage'],'structured_content'=>$content]);
    $check(!collect($s->display($tenant,$date)['sections'])->pluck('title')->contains('Testküche'));
    $check(collect($s->display($tenant,$date,$actor,true)['sections'])->pluck('title')->contains('Testküche'));
    $input=['enabled'=>false,'featured'=>$id.':0:0','image'=>'/brand/blue-v1/clubunio-symbol.svg','sponsors'=>[
        ['name'=>'QA Partner','logo'=>'/brand/blue-v1/clubunio-logo-horizontal.svg','ends_on'=>$date],
        ['name'=>'QA Future','logo'=>'/brand/blue-v1/clubunio-logo-horizontal.svg','starts_on'=>now()->addYear()->toDateString()],
    ],'version'=>$s->version($tenant)];
    $s->save($actor,$tenant,$input);$preview=$s->display($tenant,$date,$actor,true);
    $check($preview['featured']['name']==='QA Angebot');$check(count($preview['sponsors'])===1);
    try{$s->save($actor,$tenant,$input);throw new RuntimeException('Stale accepted');}catch(\Illuminate\Validation\ValidationException){$checks++;}
    $menus->transition($actor,$tenant,$id,1,'publish');
    $check(collect($s->display($tenant,$date)['sections'])->pluck('title')->contains('Testküche'));
    foreach(['de','en'] as $locale){app()->setLocale($locale);$data=$s->display($tenant,$date);
        $check($data['featured']['name']===($locale==='en'?'QA special':'QA Angebot'));
        $check(count(collect($data['sections'])->firstWhere('title',$locale==='en'?'Test kitchen':'Testküche')['items'])===1);
        $games=app(SignageService::class)->preview($actor,$tenant,['date'=>$date,'period_id'=>null]);
        $html=view('clubunio.public.clubhouse-signage',$games+['tenant'=>$tenant,'clubhouse'=>$data])->render();
        $check(str_contains($html,'data-clubhouse-signage')&&!str_contains($html,'clubhouse_signage.'));
    }
    $menus->transition($actor,$tenant,$id,2,'withdraw');$check($s->display($tenant,$date)['featured']===null);
}finally{$db->rollBack();app()->setLocale('de');}
$check($before===$menus->query($tenant)->orderBy('id')->get()->toJson());$check($beforeConfig===$s->settings($tenant));
echo json_encode(['target'=>$target,'checks'=>$checks,'rollback'=>true,'menus_unchanged'=>true,'settings_unchanged'=>true],JSON_THROW_ON_ERROR)."\n";

