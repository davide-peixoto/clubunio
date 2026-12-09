<?php
// Real DEV database/storage, fake image provider, full data rollback and file cleanup.
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{ClubhouseMenus,ClubhouseMenuImages,TenantAiConfiguration};
use Illuminate\Support\Facades\{DB,Http,Crypt,Storage,Mail,Queue,Notification};
use Illuminate\Support\Str;
if(PHP_SAPI!=='cli'||!in_array($argv[1]??'',['stage','prod'],true))exit(2);
$target=$argv[1];
require getcwd().'/vendor/autoload.php';$app=require getcwd().'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=DB::connection('clubunio');abort_unless(in_array(gethostname(),['vps','vps.clubunio.com'],true)&&$db->getDatabaseName()==='clubunio_'.$target,403);
config(['clubunio-tenant-ai.enabled'=>true]);Mail::fake();Queue::fake();Notification::fake();
$image=imagecreatetruecolor(1024,1024);ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
Http::fake(['api.openai.com/v1/images/generations'=>Http::response(['data'=>[['b64_json'=>base64_encode($png)]],'usage'=>['input_tokens'=>20,'output_tokens'=>100]])]);
$tenant=Tenant::where('slug','sv-sissach')->sole();$membership=$db->table('clubunio.tenant_accounts as ta')->join('clubunio.accounts as a','a.id','=','ta.account_id')->where('ta.tenant_id',$tenant->id)->where('ta.role','admin')->where('a.active',true)->where('a.api_only',false)->orderBy('a.id')->first(['a.id']);abort_unless($membership,403);$actor=Account::findOrFail($membership->id);$menus=app(ClubhouseMenus::class);$images=app(ClubhouseMenuImages::class);
$before=$menus->query($tenant)->orderBy('id')->get()->toJson();$count=$db->table('clubunio.tenant_ai_usage')->count();$id=null;$checks=0;
$check=function($condition)use(&$checks){if(!$condition)throw new RuntimeException('Image QA check failed: '.($checks+1));$checks++;};
$db->beginTransaction();
try{
    $key=hash('sha256','synthetic-image-key');$project='proj_image_qa_'.bin2hex(random_bytes(6));
    $db->table('clubunio.tenant_ai_connections')->updateOrInsert(['tenant_id'=>$tenant->id],['mode'=>'own','project_id'=>$project,'encrypted_key'=>Crypt::encryptString('synthetic-image-key'),
        'key_hash'=>$key,'enabled'=>true,'privacy_reviewed'=>true,'verified_fingerprint'=>hash('sha256',$project.'|'.$key),'revision'=>1,'monthly_limit_microusd'=>1_000_000_000]);
    $date=now('Europe/Zurich')->toDateString();
    $menu=$menus->save($actor,$tenant,null,['title_de'=>'QA Bild','title_en'=>'QA image','body_de'=>null,'body_en'=>null,'valid_from'=>$date,'valid_until'=>$date,'channels'=>['signage'],
        'structured_content'=>['version'=>1,'sections'=>[['title'=>'QA','items'=>[['name'=>'Bratwurst','description'=>'With fries','price_chf'=>'14.50','allergens'=>[],'dietary'=>[]]]]]]]);
    $input=['request_id'=>(string)Str::uuid(),'revision'=>1,'item'=>'0:0','cost_consent'=>true];
    $id=$images->generate($actor,$tenant,$menu,$input);$check($images->generate($actor,$tenant,$menu,$input)===$id);$check(Http::recorded()->count()===1);
    $check($images->preview($actor,$tenant,$id)['state']==='preview');$check(str_starts_with($images->bytes($tenant,$id),"\x89PNG"));
    try{$images->publicBytes($tenant,$id);throw new RuntimeException('Private image exposed');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$check($e->getStatusCode()===404);}
    $images->accept($actor,$tenant,$id);$row=$menus->get($actor,$tenant,$menu);$check($row['status']==='draft'&&$row['revision']===2);
    $menus->transition($actor,$tenant,$menu,2,'publish');$check($images->publicBytes($tenant,$id)===$png);
    $check((int)$db->table('clubunio.tenant_ai_usage')->where('id',$id)->value('actual_microusd')===3160);
    $check(app('router')->getRoutes()->getByName('clubunio.clubhouse.image-preview')!==null);
}finally{$db->rollBack();if($id)Storage::disk('local')->delete('clubhouse-images/'.$tenant->id.'/'.$id.'.png');}
$check($before===$menus->query($tenant)->orderBy('id')->get()->toJson());$check($count===$db->table('clubunio.tenant_ai_usage')->count());
echo json_encode(['checks'=>$checks,'rollback'=>true,'provider_fake'=>true,'paid_calls'=>0,'files_cleaned'=>true],JSON_THROW_ON_ERROR)."\n";

