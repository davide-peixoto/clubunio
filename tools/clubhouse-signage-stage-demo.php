<?php
// Stage-only sample data. This helper refuses PROD and never overwrites existing menus.
use App\ClubUnio\Models\{Account,Tenant,Setting};
use App\ClubUnio\Services\{ClubhouseMenus,ClubhouseSignage,PublicWebService};
use Illuminate\Support\Facades\{DB,Http,Mail,Queue,Notification};
if(PHP_SAPI!=='cli'||count($argv)!==3)exit(2);
$root='/home/runcloud/webapps/ClubUnioStage';require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection('clubunio');abort_unless(in_array(gethostname(),['vps','vps.clubunio.com'],true)&&$db->getDatabaseName()==='clubunio_stage',403);
$raw=file_get_contents($argv[1]);abort_unless(hash_equals(hash('sha256',$raw),$argv[2]),409);
$data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);abort_unless(count($data['menus'])===3,409);
Http::preventStrayRequests();Mail::fake();Queue::fake();Notification::fake();
$tenant=Tenant::where('slug','sv-sissach')->sole();$menus=app(ClubhouseMenus::class);$signage=app(ClubhouseSignage::class);
app(PublicWebService::class)->authorize($tenant,'signage');
$membership=$db->table('clubunio.tenant_accounts as ta')->join('clubunio.accounts as a','a.id','=','ta.account_id')->where('ta.tenant_id',$tenant->id)->where('ta.role','admin')->where('a.active',true)->where('a.api_only',false)->orderBy('a.id')->first(['a.id']);abort_unless($membership,403);$actor=Account::findOrFail($membership->id);
$marker=$root.'/storage/app/private/clubhouse-signage-stage-demo-20261203.json';
if(is_file($marker)){
    $saved=json_decode(file_get_contents($marker),true,512,JSON_THROW_ON_ERROR);
    foreach($saved['hashes'] as $id=>$hash)abort_unless(hash('sha256',json_encode($menus->query($tenant)->where('id',$id)->first(),JSON_THROW_ON_ERROR))===$hash,409);
    echo json_encode(['target'=>'stage','verified'=>true,'updates'=>0,'menu_ids'=>$saved['menu_ids']])."\n";exit;
}
$result=$db->transaction(function()use($db,$data,$menus,$signage,$tenant,$actor,$marker){
    Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
    $before=$menus->query($tenant)->orderBy('id')->get()->toJson();
    abort_if(Setting::where('tenant_id',$tenant->id)->where('area','signage')->where('key',ClubhouseSignage::KEY)->exists(),409);
    $ids=[];$map=[];
    foreach($data['menus'] as $source){
        abort_unless(str_starts_with($source['title_de'],'DEMO · ')&&$source['channels']===['signage'],409);
        abort_if($menus->query($tenant)->where('title_de',$source['title_de'])->exists(),409);
        $input=collect($source)->only(['title_de','title_en','body_de','body_en','valid_from','valid_until','channels','structured_content'])->all();
        $id=$menus->save($actor,$tenant,null,$input);$menus->transition($actor,$tenant,$id,1,'publish');
        $ids[]=$id;$map[$source['id']]=$id;
    }
    [$old,$s,$i]=explode(':',$data['settings']['featured']);$config=$data['settings'];$config['featured']=$map[$old].':'.$s.':'.$i;$config['version']=$signage->version($tenant);
    $signage->save($actor,$tenant,$config);
    abort_unless($before===$menus->query($tenant)->whereNotIn('id',$ids)->orderBy('id')->get()->toJson(),409);
    foreach(['de','en'] as $locale){app()->setLocale($locale);$display=$signage->display($tenant,now('Europe/Zurich')->toDateString());
        abort_unless(array_sum(array_map(fn($s)=>count($s['items']),$display['sections']))===20&&count($display['sponsors'])===4&&$display['featured']['price_chf']==='14.50',409);
    }
    $hashes=[];foreach($menus->query($tenant)->whereIn('id',$ids)->get() as $row)$hashes[$row->id]=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    return ['target'=>'stage','menu_ids'=>$ids,'items'=>20,'sponsors'=>4,'existing_preserved'=>true,'hashes'=>$hashes];
});
umask(0077);file_put_contents($marker,json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(collect($result)->except('hashes')->all(),JSON_THROW_ON_ERROR)."\n";
