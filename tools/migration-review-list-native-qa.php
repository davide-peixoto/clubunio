<?php
// Native PostgreSQL and DE/EN render check; synthetic data only, always rolled back.
if(PHP_SAPI!=='cli'||count($argv)!==3||!in_array($argv[2],['dev','stage','prod'],true))exit(2);
$target=$argv[2];$root=realpath($argv[1]);$expected=$target==='dev'?realpath('/var/www/svs-laravel/current'):'/home/runcloud/webapps/ClubUnio'.ucfirst($target);
if(!$root||$root!==$expected)exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Member,Registration,Tenant};
use App\ClubUnio\Services\MigrationReviewList;
use Illuminate\Support\Facades\{DB,Crypt,Http,Mail,Notification,Queue,Blade};
use Filament\Facades\Filament;
$db=DB::connection('clubunio');if($db->getDriverName()!=='pgsql'||$db->getDatabaseName()!=='clubunio_'.$target||$db->selectOne('SELECT current_user AS role')->role!=='clubunio_'.$target.'_app')exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();$checks=[];$ok=function($yes,$label)use(&$checks){if(!$yes)throw new LogicException($label);$checks[]=$label;};
$db->beginTransaction();$failed=false;
try{
 $tenant=Tenant::create(['name'=>'Synthetic migration queue','slug'=>'migration-list-qa-'.bin2hex(random_bytes(6))]);
 $actor=new Account;$actor->forceFill(['username'=>'migration-list-'.bin2hex(random_bytes(6)).'@example.invalid','display_name'=>'Synthetic office','password'=>bcrypt(bin2hex(random_bytes(20))),'active'=>true,'api_only'=>false])->save();
 $db->table('clubunio.tenant_accounts')->insert(['tenant_id'=>$tenant->id,'account_id'=>$actor->id,'role'=>'office','portal_enabled'=>true]);
 config(['cache.default'=>'array','clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[$tenant->id]]);
 $id=$db->table('clubunio.members')->insertGetId(['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Queue','birth_date'=>'2000-01-01','email'=>'synthetic@example.invalid']);
 $db->table('clubunio.representative_billing_migrations')->insert(['tenant_id'=>$tenant->id,'member_id'=>$id,'actor_id'=>$actor->id,'source_hash'=>str_repeat('0',64),'state'=>'review','reason'=>'missing_name']);
 $service=app(MigrationReviewList::class);$report=$service->report($actor,$tenant,'members');$ok($report['total']===1,'member_open');
 $ok($service->report($actor,$tenant,'members',search:'Queue')['total']===1,'search_name');$ok($service->report($actor,$tenant,'members',search:'%')['total']===0,'search_literal_wildcard');
 $db->table('clubunio.members')->where('id',$id)->update(['billing_recipient_mode'=>'self']);
 $ok($service->report($actor,$tenant,'members')['total']===0,'manual_nomination_leaves_open');$ok($service->report($actor,$tenant,'members','resolved')['total']===1,'manual_nomination_resolved');
 $ok($db->table('clubunio.representative_billing_migrations')->where('tenant_id',$tenant->id)->value('state')==='review','ledger_immutable');

 $db->table('clubunio.members')->where('id',$id)->update(['billing_recipient_mode'=>'legacy','email'=>null]);
 $rules=app(App\ClubUnio\Services\BillingReviewRules::class);$plan=$rules->run($actor,$tenant);$ok($plan['counts']['self_adult']===1,'adult_rule_preview');
 $applied=$rules->run($actor,$tenant,$plan['plan_hash']);$ok($applied['changed']===1,'adult_rule_apply');
 $ok($db->table('clubunio.members')->where('id',$id)->value('email')===null,'missing_contact_preserved');
 $company=$db->table('clubunio.members')->insertGetId(['tenant_id'=>$tenant->id,'company'=>'Synthetic sponsor','first_name'=>'Synthetic','last_name'=>'Sponsor']);
 $db->table('clubunio.representative_billing_migrations')->insert(['tenant_id'=>$tenant->id,'member_id'=>$company,'actor_id'=>$actor->id,'source_hash'=>str_repeat('1',64),'state'=>'review','reason'=>'invalid_birth_date']);
 $plan=$rules->run($actor,$tenant);$ok($plan['counts']['self_company']===1,'company_rule_preview');$ok($rules->run($actor,$tenant,$plan['plan_hash'])['changed']===1,'company_rule_apply');

 $supplierStatus=$db->table('clubunio.member_statuses')->insertGetId(['tenant_id'=>$tenant->id,'code'=>'supplier','name'=>'Synthetic supplier','active'=>true]);
 $supplierType=$db->table('clubunio.member_types')->insertGetId(['tenant_id'=>$tenant->id,'code'=>'supplier','name'=>'Synthetic supplier','active'=>true]);
 $supplierIds=[];foreach([['status_id'=>$supplierStatus],['type_id'=>$supplierType]]as$lookup){$supplier=$db->table('clubunio.members')->insertGetId($lookup+['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Supplier']);$supplierIds[]=$supplier;$db->table('clubunio.representative_billing_migrations')->insert(['tenant_id'=>$tenant->id,'member_id'=>$supplier,'actor_id'=>$actor->id,'source_hash'=>str_repeat('3',64),'state'=>'review','reason'=>'invalid_birth_date']);}
 $plan=$rules->run($actor,$tenant);$ok($plan['counts']['self_supplier']===2,'supplier_status_or_type');$ok($rules->run($actor,$tenant,$plan['plan_hash'])['changed']===2,'supplier_rule_apply');foreach($supplierIds as$supplierId)$ok(array_key_exists('self',app(App\ClubUnio\Services\MemberBillingRecipientService::class)->options(Member::findOrFail($supplierId))),'supplier_self_option_'.$supplierId);

 $sponsorStatus=$db->table('clubunio.member_statuses')->insertGetId(['tenant_id'=>$tenant->id,'code'=>'sponsor','name'=>'Synthetic sponsor','active'=>true]);
 $sponsorType=$db->table('clubunio.member_types')->insertGetId(['tenant_id'=>$tenant->id,'code'=>'sponsor','name'=>'Synthetic sponsor','active'=>true]);
 $sponsorIds=[];foreach([['status_id'=>$sponsorStatus],['type_id'=>$sponsorType]]as$lookup){$sponsor=$db->table('clubunio.members')->insertGetId($lookup+['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Sponsor']);$sponsorIds[]=$sponsor;$db->table('clubunio.representative_billing_migrations')->insert(['tenant_id'=>$tenant->id,'member_id'=>$sponsor,'actor_id'=>$actor->id,'source_hash'=>str_repeat('5',64),'state'=>'review','reason'=>'invalid_birth_date']);}
 $plan=$rules->run($actor,$tenant);$ok($plan['counts']['self_sponsor']===2,'sponsor_status_or_type');$ok($rules->run($actor,$tenant,$plan['plan_hash'])['changed']===2,'sponsor_rule_apply');
 foreach($sponsorIds as$sponsorId)$ok(array_key_exists('self',app(App\ClubUnio\Services\MemberBillingRecipientService::class)->options(Member::findOrFail($sponsorId))),'sponsor_self_option_'.$sponsorId);
 $relations=[];foreach(['mother','father']as$side)$relations[$side]=app(App\ClubUnio\Services\RepresentativeService::class)->saveRelation($actor,$tenant,null,['code'=>$side,'name_de'=>$side,'name_en'=>$side,'active'=>true,'revision'=>0])->id;
 $motherRecipient=$db->table('clubunio.billing_recipients')->insertGetId(['tenant_id'=>$tenant->id,'code'=>'qa_mother','name'=>'Synthetic mother','active'=>true,'email_field'=>'mother_email']);
 $children=[];$cases=[['billing_recipient_id'=>null],['billing_recipient_id'=>$motherRecipient],['billing_recipient_id'=>$motherRecipient,'mother_email'=>'invalid-address'],['billing_recipient_id'=>null,'father_name'=>null]];
 foreach($cases as$case){$child=$db->table('clubunio.members')->insertGetId($case+['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Child','birth_date'=>'2018-01-01','mother_name'=>'Synthetic mother','mother_email'=>'mother@example.invalid','father_name'=>'Synthetic father','father_email'=>'father@example.invalid']);$children[]=$child;$db->table('clubunio.representative_billing_migrations')->insert(['tenant_id'=>$tenant->id,'member_id'=>$child,'actor_id'=>$actor->id,'source_hash'=>str_repeat('4',64),'state'=>'review','reason'=>'invalid_email']);}
 $parents=app(App\ClubUnio\Services\MemberParentReviewMigration::class);$parentPlan=$parents->run($actor,$tenant);$ok($parentPlan['counts']['eligible']===4,'parent_contacts_preview');$parentApplied=$parents->run($actor,$tenant,$parentPlan['plan_hash']);$ok($parentApplied['changed']===4&&$parentApplied['contacts_created']===6,'usable_parent_contacts_copied');
 foreach($children as$index=>$child){$selected=$db->table('clubunio.members as m')->join('clubunio.member_representatives as r','r.id','=','m.billing_representative_id')->where('m.id',$child)->value('r.relation_type_id');$ok((int)$selected===(int)$relations[in_array($index,[0,2],true)?'father':'mother'],'parent_recipient_priority_'.$index);}
 $ok($db->table('clubunio.members')->where('id',$children[2])->value('mother_email')==='invalid-address','invalid_original_email_preserved');
 $ok($db->table('clubunio.members')->where('id',$children[3])->value('father_email')==='father@example.invalid','unnamed_parent_original_preserved');
 $ok($db->table('clubunio.member_representatives')->where('tenant_id',$tenant->id)->where('login_enabled',true)->count()===0,'no_parent_login_grants');
 foreach(App\ClubUnio\Services\RepresentativeService::RIGHTS as$right)$ok($db->table('clubunio.member_representatives')->where('tenant_id',$tenant->id)->where('right_'.$right,true)->count()===0,'no_parent_right_'.$right);
 $ok($parents->run($actor,$tenant)['counts']['eligible']===0,'parent_migration_idempotent');
 $former=$db->table('clubunio.members')->insertGetId(['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Former','exit_date'=>'2000-01-01']);
 $db->table('clubunio.representative_billing_migrations')->insert(['tenant_id'=>$tenant->id,'member_id'=>$former,'actor_id'=>$actor->id,'source_hash'=>str_repeat('2',64),'state'=>'review','reason'=>'invalid_birth_date']);
 $plan=$rules->run($actor,$tenant);$ok($plan['counts']['ignored_inactive']===1,'inactive_rule_preview');$ok($service->report($actor,$tenant,'members','ignored')['total']===1,'inactive_separate_list');
 $ok($service->report($actor,$tenant,'members')['total']===0,'inactive_not_open');$ok($plan['counts']['self_company']+$plan['counts']['self_adult']===0,'rules_idempotent');
 $registration=new Registration;$registration->forceFill(['tenant_id'=>$tenant->id,'first_name'=>'Synthetic','last_name'=>'Applicant','birth_date'=>'2010-01-01','active'=>true,'applicant_encrypted'=>Crypt::encryptString(json_encode(['representatives_migration'=>['state'=>'review','reasons'=>['billing_recipient_key']]]))])->save();
 $ok($service->report($actor,$tenant,'registrations')['total']===1,'application_review');
 Filament::setCurrentPanel(Filament::getPanel('clubunio'));Filament::setTenant($tenant,isQuiet:true);auth('clubunio')->setUser($actor);
 $template=file_get_contents($root.'/resources/views/clubunio/workspace/migration-reviews.blade.php');$template=str_replace(['<x-filament-panels::page>','</x-filament-panels::page>'],['<div>','</div>'],$template);
 foreach(['de','en']as$locale){app()->setLocale($locale);foreach(['members','registrations']as$kind){$report=$service->report($actor,$tenant,$kind,$kind==='members'?'resolved':'open');$html=Blade::render($template,['report'=>$report,'kind'=>$kind,'reviewPage'=>1,'kinds'=>['members','registrations'],'tenant'=>$tenant]);$ok(str_contains($html,'Synthetic')&&!str_contains($html,'migration_review.'),'render_'.$kind.'_'.$locale);}}
 $registration->forceFill(['applicant_encrypted'=>Crypt::encryptString(json_encode(['representatives_migration'=>['state'=>'resolved','reasons'=>[]]]))])->save();
 $ok($service->report($actor,$tenant,'registrations')['total']===0,'application_resolved_leaves_open');$ok($service->report($actor,$tenant,'registrations','resolved')['total']===1,'application_resolution_visible');
 $registration->forceFill(['accepted_at'=>now()])->save();$ok($service->report($actor,$tenant,'registrations','resolved')['total']===0,'accepted_excluded');
 $db->table('clubunio.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->update(['role'=>'member']);$ok(!$service->allowed($actor,$tenant,'members'),'revocation');
 $ok(Http::recorded()->isEmpty(),'zero_http');
}catch(Throwable $e){$failed=true;fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'check'=>$e instanceof LogicException?$e->getMessage():null,'sqlstate'=>$e instanceof Illuminate\Database\QueryException?($e->errorInfo[0]??null):null,'query_shape'=>$e instanceof Illuminate\Database\QueryException?$e->getSql():null,'database_error'=>$e instanceof Illuminate\Database\QueryException?substr($e->getPrevious()?->getMessage()??'',0,300):null]).PHP_EOL);}
finally{while($db->transactionLevel()>0)$db->rollBack();}
echo json_encode(['target'=>$target,'checks'=>$checks,'failed'=>$failed,'rollback'=>true,'outbound'=>0],JSON_THROW_ON_ERROR).PHP_EOL;exit($failed?1:0);
