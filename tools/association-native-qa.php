<?php
// Synthetic records only; every DB write rolls back. No personal payload in output.
if(PHP_SAPI!=='cli'||count($argv)!==3||!in_array($argv[2],['dev','stage','prod'],true))exit(2);
$env=$argv[2];$root=realpath($argv[1]);$expected=$env==='dev'?realpath('/var/www/svs-laravel/current'):'/home/runcloud/webapps/ClubUnio'.ucfirst($env);if(!$root||$root!==$expected)exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Member,Tenant};
use App\ClubUnio\Services\{AssociationMemberImport,SfvMemberService};
use Illuminate\Support\Facades\{DB,Http,Crypt,Mail,Queue,Notification};
$db=DB::connection('clubunio');if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!=='clubunio_'.$env||$db->selectOne('select current_user as role')->role!=='clubunio_'.$env.'_app')exit(2);
Http::preventStrayRequests();Mail::fake();Queue::fake();Notification::fake();$checks=[];$failed=false;
$ok=function($value,$label)use(&$checks){if(!$value)throw new LogicException($label);$checks[]=$label;};
$db->beginTransaction();
try{
 $tenant=Tenant::create(['slug'=>'association-qa-'.bin2hex(random_bytes(6)),'name'=>'Synthetic association']);
 $other=Tenant::create(['slug'=>'association-other-'.bin2hex(random_bytes(6)),'name'=>'Synthetic other']);
 $actor=new Account;$actor->forceFill(['username'=>'association-'.bin2hex(random_bytes(6)),'display_name'=>'Synthetic office','password'=>bcrypt(bin2hex(random_bytes(20))),'active'=>true,'api_only'=>false])->save();
 $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$actor->id,'role'=>'office','portal_enabled'=>true]);
 $id=$db->table('clubunio.members')->insertGetId(['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Association','birth_date'=>'2000-01-01','sfv_person_id'=>'123','js_number'=>'456']);
 $member=Member::findOrFail($id);$ok(!array_key_exists('sfv_person_id',$member->toArray())&&!array_key_exists('js_number',$member->toArray()),'identifiers_hidden_default_serialization');
 foreach(['SFV_API_BASE_URL'=>'https://stg-club-api-services.football.ch','SFV_APPLICATION_KEY'=>'synthetic-key','SFV_APPLICATION_PASS'=>'synthetic-pass','SFV_CLUB_ID'=>'321']as$key=>$value){$db->table('clubunio.tenant_settings')->insert(['tenant_id'=>$tenant->id,'key'=>$key,'area'=>'sfv','label'=>'Synthetic setting','value_type'=>'string','encrypted_value'=>Crypt::encryptString($value),'enabled'=>true]);}
 Http::fake(['*/api/token'=>Http::response('"synthetic-token"'),'*/api/club/321/players'=>Http::response([['personId'=>123,'playerId'=>987,'clubOwnerName'=>'Synthetic club','qualificationTypeText'=>'Synthetic qualification']]),'*/api/club/321/picture/987'=>Http::response('',204)]);
 $service=app(SfvMemberService::class);$ok($service->allowed($actor,$tenant),'office_allowed');$result=$service->read($actor,$tenant,$id,true);$ok($result['found']&&$result['photo']===null,'person_to_distinct_player_mapping');
 $ok(Http::recorded(fn($r)=>str_ends_with($r->url(),'/picture/987'))->count()===1,'photo_uses_player_id');
 foreach(['de','en']as$lang){app()->setLocale($lang);$html=view('clubunio.members.sfv',['details'=>$result,'memberId'=>$id])->render();$ok(!str_contains($html,'association.')&&str_contains($html,'Synthetic club'),'localized_render_'.$lang);}
 try{$service->read($actor,$other,$id);throw new LogicException('cross_tenant_not_denied');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$ok($e->getStatusCode()===403,'cross_tenant_denied');}
 $db->table('clubunio.members')->where('id',$id)->update(['archived_at'=>now()]);try{$service->read($actor,$tenant,$id);throw new LogicException('archived_not_denied');}catch(Illuminate\Database\Eloquent\ModelNotFoundException $e){$ok(true,'archived_denied');}
 $db->table('clubunio.members')->where('id',$id)->update(['archived_at'=>null]);
 Http::fake(function($request)use($db,$tenant,$actor){if(str_ends_with($request->url(),'/api/token'))return Http::response('"synthetic-token"');$db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->update(['role'=>'member']);return Http::response([['personId'=>123,'playerId'=>987]]);});
 try{$service->read($actor,$tenant,$id);throw new LogicException('revocation_not_denied');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$ok($e->getStatusCode()===403,'revocation_during_http_denied');}
 $ok(!$service->allowed($actor,$tenant),'revoked_office_denied');
 $db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->update(['role'=>'office']);
 if($env==='prod'){
  $row=$db->table('clubunio.members')->where('id',$id)->first();$plan=['target'=>'prod','tenant_id'=>$tenant->id,'source_sha256'=>['players'=>str_repeat('a',64),'directory'=>str_repeat('b',64)],'plan'=>[['member_id'=>$id,'row_version'=>hash_hmac('sha256',json_encode((array)$row,JSON_THROW_ON_ERROR),(string)config('app.key')),'method'=>'name_and_birth_date','fill'=>['pass_number'=>'789','ahv'=>'7560000000002']]]];
  $import=app(AssociationMemberImport::class);$applied=$import->apply($actor,$tenant,$plan);$ok($applied['changed_members']===1&&$applied['overwrites']===0,'fill_only_import');
  $stored=$db->table('clubunio.members')->where('id',$id)->first();$ok($stored->ahv_encrypted!=='7560000000002'&&Crypt::decryptString($stored->ahv_encrypted)==='7560000000002','ahv_encrypted_at_rest');
  try{$import->apply($actor,$tenant,$plan);throw new LogicException('stale_not_denied');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$ok($e->getStatusCode()===409,'stale_import_denied');}
  $row=$db->table('clubunio.members')->where('id',$id)->first();$plan['plan'][0]['row_version']=hash_hmac('sha256',json_encode((array)$row,JSON_THROW_ON_ERROR),(string)config('app.key'));$plan['plan'][0]['fill']=['pass_number'=>'999'];
  try{$import->apply($actor,$tenant,$plan);throw new LogicException('overwrite_not_denied');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$ok($e->getStatusCode()===409,'existing_identifier_preserved');}
 }
}catch(Throwable $e){$failed=true;fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'status'=>method_exists($e,'getStatusCode')?$e->getStatusCode():null,'frames'=>array_values(array_map(fn($f)=>basename($f['file']??'').':'.($f['line']??0),array_filter($e->getTrace(),fn($f)=>str_contains($f['file']??'','AssociationMemberImport')||str_contains($f['file']??'','association-native-qa')))),'check'=>$e instanceof LogicException?$e->getMessage():null]).PHP_EOL);}
finally{while($db->transactionLevel()>0)$db->rollBack();}
echo json_encode(['target'=>$env,'checks'=>count($checks),'failed'=>$failed,'rollback'=>true,'real_provider_calls'=>0]).PHP_EOL;exit($failed?1:0);
