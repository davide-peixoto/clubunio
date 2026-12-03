<?php
// Explicit user approval: publish only the existing three SV Sissach DEV demo cards to signage.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{ClubhouseMenus,ClubhouseSignage,PublicWebService};
use Illuminate\Support\Facades\{DB,Http,Mail,Queue,Notification};
if(PHP_SAPI!=='cli'||!in_array($argv[1]??'',['--inspect','--apply'],true))exit(2);
require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection('clubunio');abort_unless(gethostname()==='svs-pi-server'&&$db->getDatabaseName()==='clubunio_dev',403);
Http::preventStrayRequests();Mail::fake();Queue::fake();Notification::fake();
$tenant=Tenant::whereKey(4)->where('slug','sv-sissach')->sole();$actor=Account::findOrFail(3);
app(PublicWebService::class)->authorize($tenant,'signage');
$menus=app(ClubhouseMenus::class);$signage=app(ClubhouseSignage::class);
$private=getcwd().'/storage/app/private/';$marker=$private.'clubhouse-signage-public-demo-20261203.json';
if(is_file($marker)){
    $saved=json_decode(file_get_contents($marker),true,512,JSON_THROW_ON_ERROR);
    foreach($saved['after'] as $id=>$sha)abort_unless(hash('sha256',json_encode($menus->query($tenant)->where('id',$id)->first(),JSON_THROW_ON_ERROR))===$sha,409);
    echo json_encode(['verified'=>true,'updated'=>0,'published_cards'=>3])."\n";exit;
}
$prepared=json_decode(file_get_contents($private.'clubhouse-signage-demo-20261203.json'),true,512,JSON_THROW_ON_ERROR);
$result=$db->transaction(function()use($db,$menus,$signage,$tenant,$actor,$prepared,$marker){
    Tenant::whereKey(4)->lockForUpdate()->firstOrFail();
    $rows=$menus->query($tenant)->whereIn('id',[21,22,23])->orderBy('id')->get();abort_unless($rows->count()===3,409);
    foreach($rows as $row)abort_unless($row->status==='draft'&&$row->revision===2&&$row->published_snapshot===null
        &&hash('sha256',json_encode($row,JSON_THROW_ON_ERROR))===($prepared['after'][$row->id]??null),409);
    if(($GLOBALS['argv'][1]??'')==='--inspect')return ['ready'=>true,'tenant_id'=>4,'menu_ids'=>[21,22,23],'items'=>20];
    $before=$rows->all();$other=$menus->query($tenant)->whereNotIn('id',[21,22,23])->orderBy('id')->get()->toJson();
    $backup=$marker.'.before';abort_if(is_file($backup),409);umask(0077);
    abort_unless(file_put_contents($backup,json_encode($before,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==false,500);
    foreach($rows as $row){
        $data=$menus->row($row);$data['channels']=['signage'];
        $menus->save($actor,$tenant,$row->id,collect($data)->only(['title_de','title_en','body_de','body_en','valid_from','valid_until','channels','revision','structured_content'])->all());
        $menus->transition($actor,$tenant,$row->id,3,'publish');
    }
    abort_unless($other===$menus->query($tenant)->whereNotIn('id',[21,22,23])->orderBy('id')->get()->toJson(),409);
    foreach(['de','en'] as $locale){app()->setLocale($locale);$data=$signage->display($tenant,now('Europe/Zurich')->toDateString());
        abort_unless(array_sum(array_map(fn($s)=>count($s['items']),$data['sections']))===20&&count($data['sponsors'])===4&&$data['featured']['price_chf']==='14.50',409);
        abort_unless(collect($menus->published($tenant,'web'))->whereIn('id',[21,22,23])->isEmpty()
            &&collect($menus->published($tenant,'app'))->whereIn('id',[21,22,23])->isEmpty(),409);
    }
    $after=[];foreach($menus->query($tenant)->whereIn('id',[21,22,23])->get() as $row)$after[$row->id]=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    return ['tenant_id'=>4,'published_cards'=>3,'items'=>20,'sponsors'=>4,'channel'=>'signage','other_menus_unchanged'=>true,'after'=>$after];
});
if($argv[1]==='--apply'){umask(0077);abort_unless(file_put_contents($marker,json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR))!==false,500);}
echo json_encode(collect($result)->except('after')->all(),JSON_THROW_ON_ERROR)."\n";
