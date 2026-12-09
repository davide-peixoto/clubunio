<?php
// Synthetic PostgreSQL privacy acceptance; all writes are rolled back.
if (PHP_SAPI !== 'cli' || !in_array($argv[2] ?? '', ['dev','stage','prod','qa'], true)) exit(2);
$root=realpath($argv[1] ?? '');$target=$argv[2];if(!$root||!is_file($root.'/bootstrap/app.php'))exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
if($target==='qa'){
    $path=getenv('CLUBUNIO_ISOLATED_PG_CONFIG');if(!$path||!is_file($path))exit(2);
    $c=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    if(($c['host']??'')!=='127.0.0.1'||(int)($c['port']??0)!==16483||($c['username']??'')!=='clubunio_qa')exit(2);
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,fn()=>config(['clubunio.connection'=>$c]));
}
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Member,Tenant};
use App\ClubUnio\Services\{AccountDeletionRequests,ChatParentalConsent};
use Illuminate\Support\Facades\{DB,Http,Mail,Notification,Queue};
$db=DB::connection('clubunio');$schema=$target==='qa'?'clubora':'clubunio';
if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!==($target==='qa'?'db_acdf8d_dclubora':'clubunio_'.$target))exit(2);
if($target==='qa'&&$db->table('public.clubunio_qa_marker')->value('id')!=='acceptance-20261203')exit(2);
if($target!=='qa'&&$db->selectOne('SELECT current_user AS name')->name!=='clubunio_'.$target.'_app')exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();config(['cache.default'=>'array']);
$checks=[];$failed=false;$ok=function($test,$name)use(&$checks){if(!$test)throw new LogicException($name);$checks[]=$name;};
$deny=function($call,$status,$name)use($ok){try{$call();}catch(Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){$ok($e->getStatusCode()===$status,$name);return;}$ok(false,$name);};
$table=fn($name)=>$db->table($schema.'.'.$name);$db->beginTransaction();
try{
 $t=Tenant::create(['slug'=>'privacy-qa-'.bin2hex(random_bytes(6)),'name'=>'Synthetic privacy QA']);
 $other=Tenant::create(['slug'=>'privacy-other-'.bin2hex(random_bytes(6)),'name'=>'Synthetic foreign tenant']);
 config(['clubunio-support.enabled'=>true,'clubunio-parent-access.enabled'=>true,'clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[$t->id]]);
 $actor=function($role)use($t,$table){$a=new Account;$a->forceFill(['username'=>bin2hex(random_bytes(8)).'@example.invalid','display_name'=>'Synthetic '.$role,'password'=>bcrypt(bin2hex(random_bytes(16))),'active'=>true,'api_only'=>false])->save();$table('tenant_accounts')->insert(['tenant_id'=>$t->id,'account_id'=>$a->id,'role'=>$role,'portal_enabled'=>true]);return $a;};
 $office=$actor('office');$parent=$actor('member');$child=$actor('member');
 $id=$table('members')->insertGetId(['tenant_id'=>$t->id,'first_name'=>'Synthetic','last_name'=>'Child','birth_date'=>'2018-02-01','mother_email'=>$parent->username]);
 $table('account_member_links')->insert(['tenant_id'=>$t->id,'account_id'=>$child->id,'member_id'=>$id,'kind'=>'self','state'=>'approved','source'=>'manual']);
 $link=$table('account_member_links')->insertGetId(['tenant_id'=>$t->id,'account_id'=>$parent->id,'member_id'=>$id,'kind'=>'parent','state'=>'approved','source'=>'backoffice_review','reviewed_by'=>$office->id]);
 $request=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/privacy-qa','POST');$app->instance('request',$request);
 $s=app(ChatParentalConsent::class);$auth=fn()=>abort_unless($parent->fresh()?->active,403);
 $ok(!$s->allows($child,$t),'child_blocked_without_consent');
 $s->decide($parent,$t,$id,0,true,$auth);$ok($s->allows($child,$t),'reviewed_parent_explicit_grant');
 $deny(fn()=>$s->decide($parent,$t,$id,0,false,$auth),409,'stale_revision_rejected');
 $s->decide($parent,$t,$id,1,false,$auth);$ok(!$s->allows($child,$t),'revocation_immediate');
 $type=$table('representative_relation_types')->insertGetId(['tenant_id'=>$t->id,'code'=>'qa','name_de'=>'Synthetic','name_en'=>'Synthetic']);
 $contact=$table('canonical_contacts')->insertGetId(['tenant_id'=>$t->id,'kind'=>'person','name'=>'Synthetic parent','email'=>$parent->username,'login_email'=>$parent->username]);
 $rep=$table('member_representatives')->insertGetId(['tenant_id'=>$t->id,'member_id'=>$id,'contact_id'=>$contact,'relation_type_id'=>$type,'is_legal'=>true,'right_documents'=>true,'login_enabled'=>true,'state'=>'approved','approved_by'=>$office->id,'approved_at'=>now()]);
 $table('account_parent_email_proofs')->insert(['account_id'=>$parent->id,'email'=>$parent->username,'verified_at'=>now(),'issuer_hash'=>hash('sha256','synthetic-issuer')]);
 $table('account_member_links')->where('id',$link)->update(['source'=>'canonical_representative_login','representative_id'=>$rep,'revision'=>2]);
 $s->decide($parent,$t,$id,2,true,$auth);$ok($s->allows($child,$t),'canonical_legal_parent_grant');
 $table('member_representatives')->where('id',$rep)->update(['is_legal'=>false]);$ok(!$s->allows($child,$t),'legal_authority_rechecked');
 $deny(fn()=>$s->decide($parent,$t,$id,3,false,$auth),403,'contact_cannot_decide');
 $table('member_representatives')->where('id',$rep)->update(['is_legal'=>true,'right_documents'=>false]);$ok(!$s->allows($child,$t),'document_authority_rechecked');
 $table('member_representatives')->where('id',$rep)->update(['right_documents'=>true]);
 $table('member_representatives')->where('id',$rep)->update(['valid_until'=>now('Europe/Zurich')->subDay()->toDateString()]);
 $ok(!$s->allows($child,$t),'expired_guardian_consent_invalidated');
 $table('member_representatives')->where('id',$rep)->update(['valid_until'=>null,'login_enabled'=>false]);
 $ok(!$s->allows($child,$t),'disabled_guardian_login_invalidates_consent');
 $table('member_representatives')->where('id',$rep)->update(['login_enabled'=>true]);
 $ok($s->allows($child,$t),'restored_current_guardian_evidence');
 $fingerprint=function($n)use($table,$t,$office,$parent,$child){$q=$table($n);if($n==='accounts')$q->whereIn('id',[$office->id,$parent->id,$child->id]);else $q->where('tenant_id',$t->id);return hash('sha256',$q->orderBy('id')->get()->toJson());};
 $before=[];foreach(['accounts','members','account_member_links','tenant_accounts']as$n)$before[$n]=$fingerprint($n);
 $d=app(AccountDeletionRequests::class);$first=$d->submit($parent,$t,$auth);$again=$d->submit($parent,$t,$auth);
 $ok($first['id']===$again['id']&&$table('account_deletion_requests')->where('tenant_id',$t->id)->count()===1,'deletion_request_idempotent');
 $ok($table('support_tickets')->where('tenant_id',$t->id)->count()===1,'single_support_ticket');
 $ok($d->current($parent,$other)===null&&$d->current($child,$t)===null,'request_tenant_actor_isolation');
 $support=function($actor,$club)use($app,$first){
  $request=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/support/club/'.$club->id,'POST',['operation'=>'close','ticket'=>$first['ticket_id']]);
  $request->headers->set('Accept','application/json');$request->attributes->set('mobile.actor',$actor);$app->instance('request',$request);
  return app(\App\ClubUnio\Http\SupportCenterController::class)($request,$club->id);
 };
 $deny(fn()=>$support($parent,$t),403,'requester_cannot_close_deletion_ticket');
 $deny(fn()=>$support($office,$other),403,'office_cannot_close_foreign_tenant_ticket');
 $ok($support($office,$t)->getStatusCode()===201&&$d->current($parent,$t)['status']==='closed','office_closes_request_without_deleting_account');
 foreach($before as$n=>$hash)$ok($fingerprint($n)===$hash,'deletion_preserves_'.$n);
 $deny(fn()=>$s->decide($child,$t,$id,3,true,fn()=>null),403,'child_cannot_self_approve');
 $table('members')->where('id',$id)->update(['birth_date'=>null]);$ok(!$s->allows($child,$t),'unknown_age_fails_closed');
 $table('accounts')->where('id',$parent->id)->update(['active'=>false]);$deny(fn()=>$d->submit($parent,$t,$auth),403,'idempotent_request_reauthenticates');
 $ok(Http::recorded()->isEmpty(),'zero_provider_http');
}catch(Throwable $e){$failed=true;fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'check'=>$e instanceof LogicException?$e->getMessage():null]).PHP_EOL);}
finally{while($db->transactionLevel())$db->rollBack();}
$persisted=isset($t)?$table('tenants')->whereIn('id',array_filter([$t->id,$other->id??null]))->count():0;
if(isset($t))foreach(['members','account_member_links','tenant_accounts','account_deletion_requests','support_tickets','notifications','chat_parental_consents']as$name)$persisted+=$table($name)->where('tenant_id',$t->id)->count();
if($persisted)$failed=true;else$checks[]='rollback_leaves_no_durable_fixture';
echo json_encode(['target'=>$target,'checks'=>count($checks),'cases'=>$checks,'failed'=>$failed,'rollback'=>true,'persistent_fixture_rows'=>$persisted,'outbound'=>0]).PHP_EOL;exit($failed?1:0);
