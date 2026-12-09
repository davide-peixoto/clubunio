<?php
// Disposable PostgreSQL clone only; never executes a real provider request.
if (PHP_SAPI!=='cli') exit(2);
[$script,$root,$home,$database]=$argv;
if (!preg_match('/^clubunio_owner_qa_[a-f0-9]{12}$/D',$database)) exit(3);
$loader=require $root.'/vendor/autoload.php';
$classmap=[];
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home.'/files/app',FilesystemIterator::SKIP_DOTS))as$file){
 if($file->getExtension()!=='php')continue;$source=file_get_contents($file->getPathname());
 if(preg_match('/namespace\s+([^;]+);/',$source,$ns)&&preg_match('/(?:final\s+)?class\s+(\w+)/',$source,$cl))$classmap[$ns[1].'\\'.$cl[1]]=$file->getPathname();
}
$loader->addClassMap($classmap);
$app=require $root.'/bootstrap/app.php';
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,function()use($database,$home,$root){
 $connection=config('clubunio.connection');$connection['database']=$database;
 config(['clubunio.connection'=>$connection,'database.connections.clubunio'=>$connection,'clubunio.outbound_enabled'=>false,
  'clubunio-support.triage_enabled'=>false,'mail.default'=>'array','session.driver'=>'array','view.compiled'=>$home.'/compiled',
  'view.paths'=>[$home.'/files/resources/views',$root.'/resources/views'],'clubunio-owner-erpnext'=>[
   'enabled'=>true,'origin'=>'https://erp-qa.example.invalid','namespace'=>'native-qa','api_key'=>'synthetic_key','api_secret'=>'synthetic_secret',
   'platform_origin'=>'https://app.clubunio.com','customer_group'=>'Commercial','territory'=>'Switzerland','timezone'=>'Europe/Zurich']]);
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $error)use($home){file_put_contents($home.'/native-app-error.log',(string)$error);fwrite(STDERR,"Native application check failed; see private log.\n");exit(1);});
use Illuminate\Support\Facades\{DB,Http,View,Route};
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\{OwnerErpNextCustomers,ErpNextSupport,OwnerErpNextClient};
$db=DB::connection('clubunio');if($db->selectOne('select current_database() as n')->n!==$database)exit(4);
if(!is_dir($home.'/compiled'))mkdir($home.'/compiled',0700);
View::share('errors',new Illuminate\Support\ViewErrorBag());
$app['view']->addNamespace('ownerqa',$home.'/files/resources/views');
$app['translation.loader']->addPath($home.'/files/lang');
// Register the reviewed new route without replacing unrelated native routes.
Route::match(['get','post'],'/platform/erpnext',App\ClubUnio\Http\PlatformErpNextController::class)->name('clubunio.platform.erpnext');
Http::preventStrayRequests();$remote=[];
Http::fake(function($request)use(&$remote){
 $url=parse_url($request->url());$parts=explode('/',trim($url['path'],'/'));$type=rawurldecode($parts[2]);$id=isset($parts[3])?rawurldecode($parts[3]):null;
 if($request->method()==='POST'){$id=$type.'-'.(count($remote[$type]??[])+1);$data=['name'=>$id]+$request->data();$remote[$type][$id]=$data;return Http::response(['data'=>$data]);}
 if($id!==null)return Http::response(['data'=>$remote[$type][$id]]);
 parse_str($url['query']??'',$query);$filters=json_decode($query['filters']??'[]',true);
 $rows=array_values(array_filter($remote[$type]??[],function($r)use($filters){foreach($filters as[$k,$op,$v])if(($r[$k]??null)!=$v)return false;return true;}));
 return Http::response(['data'=>$rows]);
});
$checks=0;$check=function($ok)use(&$checks){if(!$ok)throw new RuntimeException('Owner native check failed at '.($checks+1));$checks++;};
$db->beginTransaction();
try{
 $ownerId=$db->table('clubunio.platform_admins as p')->join('clubunio.accounts as a','a.id','=','p.account_id')->where('p.active',true)->where('a.active',true)->where('a.api_only',false)->value('a.id');
 $actor=Account::findOrFail($ownerId);$tenant=random_int(1800000000,2000000000);
 $db->table('clubunio.tenants')->insert(['id'=>$tenant,'name'=>'Synthetic owner support QA','slug'=>'owner-support-qa-'.$tenant]);
 $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$tenant,'account_id'=>$actor->id,'role'=>'office']);
 app(OwnerErpNextCustomers::class)->ensure($actor,$tenant,'Synthetic native owner interface check');$check(count($remote['Customer'])===1);
 $source=(string)Illuminate\Support\Str::uuid();$ticket=(string)Illuminate\Support\Str::uuid();
 $db->table('clubunio.support_tickets')->insert([
  ['id'=>$source,'tenant_id'=>$tenant,'requester_id'=>$actor->id,'audience'=>'club','source_id'=>null,'subject'=>'Synthetic private source','status'=>'open'],
  ['id'=>$ticket,'tenant_id'=>$tenant,'requester_id'=>$actor->id,'audience'=>'platform','source_id'=>$source,'subject'=>'Synthetic approved escalation','status'=>'open']]);
 foreach([[$source,'Never export original club content',false],[$ticket,'Never export internal content',true],[$ticket,'Approved synthetic summary',false]]as[$id,$body,$internal])$db->table('clubunio.support_posts')->insert(['ticket_id'=>$id,'author_id'=>$actor->id,'body'=>$body,'internal'=>$internal]);
 $service=app(ErpNextSupport::class);$check($service->sync($actor,$ticket));$check($service->sync($actor,$ticket));
 $check(count($remote['Issue'])===1&&count($remote['Comment'])===1);$check(!str_contains(json_encode($remote),'Never export'));
 $remote['ClubUnio Support Reply']['published']=['name'=>'published','issue'=>'Issue-1','docstatus'=>1,'visible_to_club'=>1,'body'=>'Published synthetic answer','owner'=>'qa@example.invalid','creation'=>'2026-12-04 12:00:00'];
 $remote['Issue']['Issue-1']['status']='Resolved';$check($service->sync($actor,$ticket));$check($service->sync($actor,$ticket));
 $check($service->replies($ticket)->count()===1);$check($db->table('clubunio.notifications')->where('tenant_id',$tenant)->count()===1);
 $check($db->table('clubunio.support_tickets')->where('id',$source)->value('status')==='open');
 foreach(['de','en']as$language){
  app()->setLocale($language);$actor->preferred_locale=$language;
  $request=Illuminate\Http\Request::create('https://app.clubunio.com/platform/erpnext');$request->setUserResolver(fn()=>$actor);
  $response=app(App\ClubUnio\Http\PlatformErpNextController::class)($request,app(OwnerErpNextClient::class),app(OwnerErpNextCustomers::class));
  $check($response->getStatusCode()===200);$check(!str_contains($response->getContent(),'synthetic_secret'));
 }
 $check($db->selectOne('select current_database() as n')->n===$database);
}finally{$db->rollBack();}
echo json_encode(['native_checks'=>$checks,'rolled_back'=>true,'provider_mocked'=>true,'sql_role'=>$db->selectOne('select current_user as n')->n,'source_rows_preserved'=>true]).PHP_EOL;
