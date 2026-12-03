<?php

// Operator-only synthetic fixture. No real tenant, identity, template or delivery is changed.
if (PHP_SAPI !== 'cli' || !in_array($argv[2] ?? '', ['stage','prod'], true)
    || !in_array($argv[3] ?? '', ['prepare','retire'], true)) exit(2);
$root=realpath($argv[1]);$env=$argv[2];$mode=$argv[3];$copy=$argv[4]??null;
if($root!=='/home/runcloud/webapps/ClubUnio'.ucfirst($env))exit(2);
if($copy!==null&&!preg_match('/^clubunio_browser_'.$env.'_[a-f0-9]{8}$/D',$copy))exit(2);
$home='/root/clubunio-releases/browser-acceptance-20261204';
$identities=json_decode(file_get_contents($home.'/identities-'.$env.'.json'),true,512,JSON_THROW_ON_ERROR);
$tenantId=$env==='stage'?99412041:99412042;$slug='qa-browser-'.$env.'-20261204';
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Member,Tenant};
use App\ClubUnio\Services\{RegistrationProcessService,RegistrationDataService};
use Illuminate\Support\Facades\{DB,Http,Mail,Notification,Queue};
if($copy){
 $path=getenv('CLUBUNIO_BROWSER_COPY_CREDENTIALS');if(!$path||!str_starts_with($path,$home.'/')||is_link($path)||fileowner($path)!==0||(fileperms($path)&0077))exit(2);
 $c=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
 if($c['database']!==$copy||!preg_match('/^qa_browser_'.$env.'_[a-f0-9]{8}$/D',$c['username']))exit(2);
 DB::purge('clubunio');config(['database.connections.clubunio'=>array_replace(config('database.connections.clubunio'),$c,['host'=>'clubunio.com','port'=>5432,'url'=>null])]);
}
$db=DB::connection('clubunio');
if($db->getDatabaseName()!==($copy??'clubunio_'.$env)||(new Tenant)->getTable()!=='clubunio.tenants')exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();config(['cache.default'=>'array']);
$prefix='qa-browser-'.$env.'-';$accounts=[];$result=[];
try{
 $result=$db->transaction(function()use($db,$env,$mode,$tenantId,$slug,$identities,$prefix,&$accounts){
  $table=fn($n)=>$db->table('clubunio.'.$n);
  if($mode==='retire'){
   $t=Tenant::whereKey($tenantId)->where('slug',$slug)->firstOrFail();
   foreach($identities['users'] as $role=>$u){
    $a=Account::where('username',$u['username'])->firstOrFail();
    if(!str_starts_with($a->username,$prefix)||$table('tenant_accounts')->where('account_id',$a->id)->count()!==1
     ||!$table('tenant_accounts')->where('account_id',$a->id)->where('tenant_id',$tenantId)->exists())throw new LogicException('Foreign identity rejected');
    if($a->active)$a->forceFill(['active'=>false])->save();$table('tenant_accounts')->where('account_id',$a->id)->where('tenant_id',$tenantId)->where('portal_enabled',true)->update(['portal_enabled'=>false]);
    $accounts[$role]=(int)$a->id;
   }
   $table('registration_process_policies')->where('tenant_id',$tenantId)->where('enabled',true)->update(['enabled'=>false]);
   $table('message_templates')->where('tenant_id',$tenantId)->where('active',true)->update(['active'=>false]);
   return ['tenant_id'=>$tenantId,'accounts'=>$accounts,'retired'=>true];
  }
  if(Tenant::whereKey($tenantId)->exists()||Tenant::where('slug',$slug)->exists())throw new LogicException('Do not reset an existing QA fixture');
  $t=new Tenant;$t->forceFill(['id'=>$tenantId,'slug'=>$slug,'name'=>'QA Browser '.strtoupper($env).' - SYNTHETIC ONLY'])->save();
  config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>array_values(array_unique([...config('clubunio-representatives.tenant_ids',[]),$tenantId]))]);
  foreach(['office'=>'office','lead'=>'technical_lead','coach'=>'trainer','parent'=>'member','child'=>'member'] as $key=>$role){
   $u=$identities['users'][$key];if(!str_starts_with($u['username'],$prefix)||!str_ends_with($u['username'],'@example.invalid'))throw new LogicException('Synthetic username required');
   $a=new Account;$a->forceFill(['username'=>$u['username'],'display_name'=>'QA '.ucfirst($key),'password'=>bcrypt(bin2hex(random_bytes(32))),'active'=>true,'api_only'=>false])->save();
   $table('tenant_accounts')->insert(['tenant_id'=>$tenantId,'account_id'=>$a->id,'role'=>$role,'portal_enabled'=>true]);
   $table('keycloak_account_links')->insert(['issuer'=>'https://auth.clubunio.com/realms/clubunio','subject'=>$u['subject'],'account_id'=>$a->id]);
   $accounts[$key]=(int)$a->id;
  }
  $office=Account::findOrFail($accounts['office']);
  $insert=fn($name,$values)=>$table($name)->insertGetId(['tenant_id'=>$tenantId,'active'=>true]+$values);
  $country=$insert('countries',['code'=>'CH','iso3'=>'CHE','name'=>'QA Switzerland']);
  $gender=$insert('genders',['code'=>'qa','name'=>'QA gender']);
  $type=$insert('member_types',['code'=>'qa','name'=>'QA member']);
  $status=$insert('member_statuses',['code'=>'qa','name'=>'QA active','restores_membership'=>true]);
  foreach(['submitted','review','trial','accepted','rejected','pool'] as $key)$insert('registration_statuses',['code'=>$key,'name'=>'QA '.$key,'workflow_key'=>$key]);
  $season=$insert('seasons',['name'=>'QA '.now('Europe/Zurich')->year,'starts_on'=>now('Europe/Zurich')->startOfYear()->toDateString(),'ends_on'=>now('Europe/Zurich')->endOfYear()->toDateString()]);
  $teamId=$insert('teams',['name'=>'QA Testteam']);$team=$insert('team_seasons',['team_id'=>$teamId,'season_id'=>$season,'label'=>'QA Testteam / QA season']);
  $members=[];
  foreach(['coach','lead','child'] as $key){
   $m=new Member;$m->forceFill(['tenant_id'=>$tenantId,'first_name'=>'QA','last_name'=>ucfirst($key),'birth_date'=>$key==='child'?'2018-02-01':'1990-01-01','status_id'=>$status,'type_id'=>$type,'mother_email'=>$key==='child'?$identities['users']['parent']['username']:null])->save();
   $members[$key]=(int)$m->id;
   $table('account_member_links')->insert(['tenant_id'=>$tenantId,'account_id'=>$accounts[$key],'member_id'=>$m->id,'kind'=>'self','state'=>'approved','source'=>'manual']);
  }
  $function=$insert('staff_functions',['code'=>'TRAINER','name'=>'QA Trainer']);
  $insert('team_staff',['team_season_id'=>$team,'member_id'=>$members['coach'],'staff_function_id'=>$function]);
  $insert('technical_leads',['team_season_id'=>$team,'member_id'=>$members['lead']]);
  $relation=$insert('representative_relation_types',['code'=>'qa_parent','name_de'=>'QA Eltern','name_en'=>'QA parent']);
  $contact=$table('canonical_contacts')->insertGetId(['tenant_id'=>$tenantId,'kind'=>'person','name'=>'QA Parent','email'=>$identities['users']['parent']['username'],'login_email'=>$identities['users']['parent']['username']]);
  $rep=$table('member_representatives')->insertGetId(['tenant_id'=>$tenantId,'member_id'=>$members['child'],'contact_id'=>$contact,'relation_type_id'=>$relation,'is_legal'=>true,'right_documents'=>true,'right_view'=>true,'login_enabled'=>true,'state'=>'approved','approved_by'=>$office->id,'approved_at'=>now()]);
  $table('account_parent_email_proofs')->insert(['account_id'=>$accounts['parent'],'email'=>$identities['users']['parent']['username'],'verified_at'=>now(),'issuer_hash'=>hash('sha256','https://auth.clubunio.com/realms/clubunio')]);
  $table('account_member_links')->insert(['tenant_id'=>$tenantId,'account_id'=>$accounts['parent'],'member_id'=>$members['child'],'kind'=>'parent','state'=>'approved','source'=>'canonical_representative_login','representative_id'=>$rep,'reviewed_by'=>$office->id,'revision'=>2]);
  app(RegistrationProcessService::class)->configure($office,$t,['revision'=>0,'enabled'=>true,'license_required'=>true]);
  // All channels OFF before any intake event can become visible to a worker.
  $table('message_templates')->where('tenant_id',$tenantId)->update(['active'=>false]);
  $registrations=[];
  foreach(['Adult','Waiting'] as $name){
   $r=app(RegistrationDataService::class)->save($office,$t,null,['first_name'=>'QA','last_name'=>$name,'birth_date'=>'2000-01-01','email'=>'qa-'.$name.'-'.$env.'@example.invalid','street'=>'QA Fixture','house_number'=>'1','postal_code'=>'0000','city'=>'QA Only','country_id'=>$country,'nationality_id'=>$country,'gender_id'=>$gender,'representatives'=>[],'billing_recipient_key'=>'self']);
   $registrations[$name]=(int)$r->id;
  }
  if($table('message_templates')->where('tenant_id',$tenantId)->where('active',true)->exists()
   ||$table('registration_events')->where('tenant_id',$tenantId)->where('delivery_state','ready')->exists()
   ||$table('platform_admins')->whereIn('account_id',$accounts)->exists())throw new LogicException('QA isolation/delivery guard');
  $table('object_changes')->insert(['tenant_id'=>$tenantId,'actor_id'=>$office->id,'object_type'=>'qa_browser_acceptance','object_id'=>$tenantId,'after_value'=>json_encode(['synthetic_only'=>true,'channels_disabled'=>true,'run'=>'20261204'])]);
  return ['tenant_id'=>$tenantId,'slug'=>$slug,'accounts'=>$accounts,'members'=>$members,'team_season_id'=>$team,'season_id'=>$season,'member_type_id'=>$type,'registrations'=>$registrations,'templates_active'=>0,'outbound'=>0];
 });
 file_put_contents($home.'/fixture-'.$env.($copy?'-copy':'').'-'.$mode.'.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,json_encode(['failed'=>true,'type'=>$e::class,'message'=>$e instanceof LogicException?$e->getMessage():null,'line'=>$e->getLine(),'sqlstate'=>$e instanceof Illuminate\Database\QueryException?$e->errorInfo[0]:null,'fields'=>$e instanceof Illuminate\Validation\ValidationException?array_keys($e->errors()):null,
 'driver_reason'=>$e instanceof PDOException?substr(preg_replace('/password=[^ ;]+/i','password=[redacted]',$e instanceof Illuminate\Database\QueryException?($e->errorInfo[2]??'SQL failure'):$e->getMessage()),0,380):null]).PHP_EOL);exit(1);}
