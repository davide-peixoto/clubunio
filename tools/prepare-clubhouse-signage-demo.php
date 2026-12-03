<?php
// Prepare only the three user-authorized SV Sissach DEV demo cards; never publish them.
use App\ClubUnio\Models\{Account,Tenant,Setting};
use App\ClubUnio\Services\{ClubhouseMenus,ClubhouseSignage};
use Illuminate\Support\Facades\{DB,Http,Mail,Queue,Notification};
if(PHP_SAPI!=='cli'||($argv[1]??'')!=='--apply')exit(2);
require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection('clubunio');abort_unless(gethostname()==='svs-pi-server'&&$db->getDatabaseName()==='clubunio_dev',403);
Http::preventStrayRequests();Mail::fake();Queue::fake();Notification::fake();
$tenant=Tenant::whereKey(4)->where('slug','sv-sissach')->sole();$actor=Account::findOrFail(3);
$menus=app(ClubhouseMenus::class);$signage=app(ClubhouseSignage::class);
$marker=getcwd().'/storage/app/private/clubhouse-signage-demo-20261203.json';
if(is_file($marker)){
    $saved=json_decode(file_get_contents($marker),true,512,JSON_THROW_ON_ERROR);
    foreach($saved['after'] as $id=>$sha)abort_unless(hash('sha256',json_encode($menus->query($tenant)->where('id',$id)->first(),JSON_THROW_ON_ERROR))===$sha,409);
    echo json_encode(['verified'=>true,'created'=>0,'updated'=>0,'public_enabled'=>$signage->settings($tenant)['enabled']])."\n";exit;
}
$result=$db->transaction(function()use($tenant,$actor,$menus,$signage,$db,$marker){
    Tenant::whereKey(4)->lockForUpdate()->firstOrFail();
    $rows=$menus->query($tenant)->whereIn('id',[21,22,23])->orderBy('id')->get();abort_unless($rows->count()===3,409);
    $before=$rows->all();$other=$menus->query($tenant)->whereNotIn('id',[21,22,23])->orderBy('id')->get()->toJson();
    $setting=Setting::where('tenant_id',4)->where('area','signage')->where('key',ClubhouseSignage::KEY)->first();
    abort_if($setting,409);
    $titles=[21=>'DEMO · Softdrinks · Clubhaus',22=>'DEMO · Biere · Clubhaus',23=>'DEMO · Kleine Clubhausküche · Clubhaus'];
    foreach($rows as $row)abort_unless($row->title_de===$titles[$row->id]&&$row->status==='draft'&&$row->revision===1&&$row->published_snapshot===null&&json_decode($row->channels,true)===[],409);
    $backup=$marker.'.before';abort_if(is_file($backup),409);umask(0077);
    abort_unless(file_put_contents($backup,json_encode(['menus'=>$before,'setting'=>null],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==false,500);
    foreach($rows as $row){
        abort_unless($row->title_de===$titles[$row->id]&&$row->status==='draft'&&$row->revision===1&&$row->published_snapshot===null&&json_decode($row->channels,true)===[],409);
        $data=$menus->row($row);$content=$data['structured_content'];
        foreach($content['sections'] as &$section){
            $section['title_en']=[21=>'Soft drinks',22=>'Beers',23=>'Clubhouse food'][$row->id];
            $section['title']=explode(' / ',$section['title'])[0];
            $section['category']=[21=>'softdrinks',22=>'beer',23=>'food'][$row->id];
            foreach($section['items'] as &$item){
                $item['name_en']=$item['description'];$item['description']=null;$item['description_en']=null;
                foreach(['allergens','dietary'] as $key){
                    $original=$item[$key];$item[$key]=array_map(fn($s)=>explode(' / ',$s)[0],$original);
                    $item[$key.'_en']=array_map(fn($s)=>explode(' / ',$s)[1]??$s,$original);
                }
            }
            unset($item);
        }
        unset($section);
        $data['structured_content']=$content;
        $menus->save($actor,$tenant,$row->id,collect($data)->only(['title_de','title_en','body_de','body_en','valid_from','valid_until','channels','revision','structured_content'])->all());
    }
    $signage->save($actor,$tenant,['enabled'=>false,'featured'=>'23:0:2','image'=>'/images/clubhouse/demo-bratwurst.png','sponsors'=>
        array_map(fn($i)=>['name'=>'DEMO Partner '.$i,'logo'=>'/brand/blue-v1/clubunio-logo-horizontal.svg'],range(1,4)),
        'version'=>$signage->version($tenant)]);
    abort_unless($other===$menus->query($tenant)->whereNotIn('id',[21,22,23])->orderBy('id')->get()->toJson(),409);
    $after=[];foreach($menus->query($tenant)->whereIn('id',[21,22,23])->get() as $row)$after[$row->id]=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    foreach(['de','en'] as $locale){app()->setLocale($locale);$preview=$signage->display($tenant,now('Europe/Zurich')->toDateString(),$actor,true);
        abort_unless(array_sum(array_map(fn($s)=>count($s['items']),$preview['sections']))===20&&$preview['featured']['price_chf']==='14.50'&&count($preview['sponsors'])===4,409);
        abort_unless(count($signage->display($tenant,now('Europe/Zurich')->toDateString())['sections'])===0,409);
    }
    return ['before'=>$before,'after'=>$after,'menu_ids'=>[21,22,23],'items'=>20,'public_enabled'=>false,'published'=>false,'other_menus_unchanged'=>true];
});
umask(0077);abort_unless(file_put_contents($marker,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==false,500);
echo json_encode(collect($result)->except(['before','after'])->all(),JSON_THROW_ON_ERROR)."\n";
