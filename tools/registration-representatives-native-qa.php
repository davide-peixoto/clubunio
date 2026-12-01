<?php
// Explicit native QA; no real registration is edited and every fixture rolls back.
if(PHP_SAPI!=='cli'||!in_array($argv[2]??'', ['dev','stage','prod'],true))exit(2);
$root=realpath($argv[1]??'');if(!$root||!is_file($root.'/vendor/autoload.php'))exit(2);
require $root.'/vendor/autoload.php';
if(isset($argv[3])) require $argv[3];
$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Registration,Tenant};
use App\ClubUnio\Services\{RegistrationRepresentativeMigration,RepresentativeService};
use Illuminate\Support\Facades\{Crypt,DB,Http,Mail,Notification,Queue};
$db=DB::connection('clubunio');$target=$argv[2];
if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!=='clubunio_'.$target||$db->selectOne('SELECT current_user AS role')->role!=='clubunio_'.$target.'_app'||(new Tenant)->getTable()!=='clubunio.tenants')exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();$checks=[];
$assert=function($ok,$label)use(&$checks){if(!$ok)throw new LogicException($label);$checks[]=$label;};
$db->beginTransaction();$failed=false;
try{
 $tenant=Tenant::create(['slug'=>'registration-qa-'.bin2hex(random_bytes(6)),'name'=>'Synthetic registration QA']);
 config(['cache.default'=>'array','clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[$tenant->id]]);
 $actor=new Account;$actor->forceFill(['username'=>'registration-qa-'.bin2hex(random_bytes(6)).'@example.invalid','display_name'=>'Synthetic office','password'=>bcrypt(bin2hex(random_bytes(20))),'active'=>true,'api_only'=>false])->save();
 $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$actor->id,'role'=>'admin','portal_enabled'=>true]);
 $relation=app(RepresentativeService::class)->saveRelation($actor,$tenant,null,['code'=>'mother','name_de'=>'Mutter','name_en'=>'Mother','active'=>true,'revision'=>0]);
 $recipient=$db->table('clubunio.billing_recipients')->insertGetId(['tenant_id'=>$tenant->id,'name'=>'Synthetic mother','code'=>'qa_mother','email_field'=>'mother_email','active'=>true]);
 $payload=['mother_name'=>'Synthetic Parent','mother_email'=>'synthetic@example.invalid','mother_mobile'=>'synthetic','billing_recipient_id'=>$recipient,'notes'=>'Preserve free text','ahv'=>'synthetic'];
 $ids=[];
 foreach(['convert','review','accepted']as$kind){$values=$payload;if($kind==='review')$values['mother_name']='';
  $row=new Registration;$row->forceFill(['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>$kind,'email'=>'child@example.invalid','city'=>'Synthetic','birth_date'=>'2018-01-01','active'=>true,'revision'=>1,'accepted_at'=>$kind==='accepted'?now():null,'applicant_encrypted'=>Crypt::encryptString(json_encode($values))])->save();$ids[$kind]=$row->id;
 }
 $service=app(RegistrationRepresentativeMigration::class);$before=$db->table('clubunio.registrations')->whereIn('id',$ids)->orderBy('id')->get();
 $plan=$service->run($actor,$tenant);$assert($plan['counts']['converted']===1&&$plan['counts']['review']===1,'preview_classifies');
 $assert($before==$db->table('clubunio.registrations')->whereIn('id',$ids)->orderBy('id')->get(),'preview_no_writes');
 $service->run($actor,$tenant,$plan['plan_hash']);
 $values=json_decode(Crypt::decryptString(Registration::findOrFail($ids['convert'])->applicant_encrypted),true);
 foreach($payload as$key=>$value)$assert($values[$key]===$value,'preserved_'.$key);
 $assert($values['representatives'][0]['login_enabled']===false&&$values['representatives'][0]['login_email']===null,'no_login_nomination');
 $assert(str_starts_with($values['billing_recipient_key'],'representative:'),'explicit_billing_preserved');
 $assert($db->table('clubunio.canonical_contacts')->where('tenant_id',$tenant->id)->count()===0&&$db->table('clubunio.member_representatives')->where('tenant_id',$tenant->id)->count()===0,'no_contact_or_authority_created');
 $schema=App\ClubUnio\Resources\RegistrationResource::infolist(Filament\Schemas\Schema::make());$assert($schema instanceof Filament\Schemas\Schema,'resource_schema_builds');
 $again=$service->run($actor,$tenant);$assert($again['counts']['converted']===0&&$again['counts']['review']===0,'idempotent');
 $assert($db->table('clubunio.registrations')->where('id',$ids['accepted'])->value('revision')===1,'accepted_untouched');
 try{$service->run($actor,$tenant,$plan['plan_hash']);$assert(false,'stale_rejected');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$assert($e->getStatusCode()===409,'stale_rejected');}
 $db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->update(['role'=>'member']);
 try{$service->run($actor,$tenant);$assert(false,'revocation');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$assert($e->getStatusCode()===403,'revocation');}
 $assert(Http::recorded()->isEmpty()&&Queue::pushedJobs()===[]&&Notification::sentNotifications()===[],'no_outbound');
}catch(Throwable$e){$failed=true;fwrite(STDERR,json_encode(['class'=>$e::class,'line'=>$e->getLine(),'sqlstate'=>$e instanceof Illuminate\Database\QueryException?($e->errorInfo[0]??null):null,'check'=>$e instanceof LogicException?$e->getMessage():null,'database_error'=>$e instanceof Illuminate\Database\QueryException?explode("\n",$e->getPrevious()->getMessage())[0]:null]).PHP_EOL);}
finally{while($db->transactionLevel())$db->rollBack();}
echo json_encode(['target'=>$target,'checks'=>$checks,'rollback'=>true,'failed'=>$failed,'outbound'=>0],JSON_THROW_ON_ERROR).PHP_EOL;exit($failed?1:0);
