<?php
// Synthetic-only permissions/read/render checks; no personal values in diagnostics; always rollback.
if(PHP_SAPI!=='cli'||!in_array($argv[2]??'', ['dev','stage','prod'],true))exit(2);
$root=realpath($argv[1]??'');if(!$root||!is_file($root.'/bootstrap/app.php'))exit(2);
require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\ClubUnio\Models\{Account,Member,Tenant};
use App\ClubUnio\Services\MemberAhvAccess;
use Illuminate\Support\Facades\{DB,Crypt,Http,Mail,Notification,Queue};
$env=$argv[2];$db=DB::connection('clubunio');if($db->getDatabaseName()!=='clubunio_'.$env||$db->selectOne('select current_user as r')->r!=='clubunio_'.$env.'_app')exit(2);
Http::preventStrayRequests();Mail::fake();Notification::fake();Queue::fake();$checks=[];$failed=false;
$ok=function($yes,$label)use(&$checks){if(!$yes)throw new LogicException($label);$checks[]=$label;};$db->beginTransaction();
try{
 $t=Tenant::create(['name'=>'Synthetic AHV','slug'=>'ahv-qa-'.bin2hex(random_bytes(6))]);$other=Tenant::create(['name'=>'Synthetic other','slug'=>'ahv-other-'.bin2hex(random_bytes(6))]);
 $insert=fn($table,$row)=>$db->table('clubunio.'.$table)->insertGetId($row+['tenant_id'=>$t->id]);$actors=[];$selves=[];
 foreach(['office'=>'office','trainer'=>'trainer','parent'=>'member','self'=>'member','outside'=>'member']as$key=>$role){
  $a=new Account;$a->forceFill(['username'=>'ahv-'.bin2hex(random_bytes(6)).'@example.invalid','display_name'=>'Synthetic '.$key,'password'=>bcrypt(bin2hex(random_bytes(16))),'active'=>true,'api_only'=>false])->save();$actors[$key]=$a;
  $insert('tenant_accounts',['account_id'=>$a->id,'role'=>$role,'portal_enabled'=>true]);
  $selves[$key]=$insert('members',['first_name'=>'Synthetic','last_name'=>$key,'birth_date'=>'1980-01-01','ahv_encrypted'=>Crypt::encryptString('7560000000002')]);
  $insert('account_member_links',['account_id'=>$a->id,'member_id'=>$selves[$key],'kind'=>'self','state'=>'approved','source'=>'synthetic-test']);
 }
 config(['clubunio-representatives.enabled'=>true,'clubunio-representatives.tenant_ids'=>[$t->id],'clubunio-parent-access.enabled'=>true,'clubunio-verein-oidc.invites_enabled'=>false]);
 $child=$insert('members',['first_name'=>'Synthetic','last_name'=>'Child','birth_date'=>now()->subYears(12)->toDateString(),'ahv_encrypted'=>Crypt::encryptString('7560000000002')]);
 $stranger=$insert('members',['first_name'=>'Synthetic','last_name'=>'Unrelated','birth_date'=>'2000-01-01','ahv_encrypted'=>Crypt::encryptString('7560000000002')]);
 $season=$insert('seasons',['name'=>'Synthetic current','starts_on'=>now()->subMonth()->toDateString(),'ends_on'=>now()->addMonth()->toDateString()]);
 $past=$insert('seasons',['name'=>'Synthetic previous','starts_on'=>'2020-01-01','ends_on'=>'2020-12-31']);
 $setting=$insert('tenant_settings',['area'=>'general','key'=>'SaisonID','label'=>'Synthetic season','value_type'=>'integer','encrypted_value'=>Crypt::encryptString((string)$season)]);
 $team=$insert('team_seasons',['season_id'=>$season,'team_id'=>$insert('teams',['name'=>'Synthetic team']),'label'=>'Synthetic team']);
 $function=$insert('staff_functions',['code'=>'TRAINER','name'=>'Synthetic trainer']);
 $assignment=$insert('team_staff',['team_season_id'=>$team,'member_id'=>$selves['trainer'],'staff_function_id'=>$function]);$player=$insert('team_players',['team_season_id'=>$team,'member_id'=>$child]);
 $contact=$insert('canonical_contacts',['kind'=>'person','name'=>'Synthetic parent','email'=>$actors['parent']->username,'login_email'=>$actors['parent']->username]);
 $relation=$insert('representative_relation_types',['code'=>'synthetic-parent','name_de'=>'Synthetic parent','name_en'=>'Synthetic parent']);
 $rep=$insert('member_representatives',['member_id'=>$child,'contact_id'=>$contact,'relation_type_id'=>$relation,'is_legal'=>true,'state'=>'approved','approved_by'=>$actors['office']->id,'approved_at'=>now(),'login_enabled'=>true,'right_view'=>true]);
 $db->table('clubunio.account_parent_email_proofs')->insert(['account_id'=>$actors['parent']->id,'email'=>$actors['parent']->username,'verified_at'=>now(),'issuer_hash'=>hash('sha256','synthetic-issuer')]);
 $parentLink=$insert('account_member_links',['account_id'=>$actors['parent']->id,'member_id'=>$child,'kind'=>'parent','state'=>'approved','source'=>'canonical_representative_login','representative_id'=>$rep]);
 $s=app(MemberAhvAccess::class);$full='756.0000.0000.02';
 $ok($s->values($actors['office'],$t,[$child])[$child]===$full,'office_full_number');
 $ok($s->values($actors['self'],$t,[$selves['self']])[$selves['self']]===$full,'self_full_number');
 $ok($s->values($actors['parent'],$t,[$child])[$child]===$full,'canonical_view_parent_full_number');
 $ok($s->values($actors['trainer'],$t,[$child])[$child]===$full,'assigned_trainer_full_number');
 $ok($s->values($actors['outside'],$t,[$child])===[],'unrelated_club_member_denied');
 $ok($s->values($actors['trainer'],$t,[$stranger])===[],'foreign_team_member_denied');
 $ok($s->values($actors['office'],$other,[$child])===[],'other_tenant_denied');
 $actors['self']->forceFill(['active'=>false])->save();$ok($s->values($actors['self'],$t,[$selves['self']])===[],'account_revocation_fresh');$actors['self']->forceFill(['active'=>true])->save();
 $actors['office']->forceFill(['api_only'=>true])->save();$ok($s->values($actors['office'],$t,[$child])===[],'technical_account_denied');$actors['office']->forceFill(['api_only'=>false])->save();
 $db->table('clubunio.member_representatives')->where('id',$rep)->update(['right_view'=>false]);$ok($s->values($actors['parent'],$t,[$child])===[],'canonical_view_revocation_fresh');$db->table('clubunio.member_representatives')->where('id',$rep)->update(['right_view'=>true]);
 $db->table('clubunio.team_staff')->where('id',$assignment)->update(['active'=>false]);$ok($s->values($actors['trainer'],$t,[$child])===[],'trainer_assignment_revocation_fresh');$db->table('clubunio.team_staff')->where('id',$assignment)->update(['active'=>true]);
 $db->table('clubunio.staff_functions')->where('id',$function)->update(['code'=>'HELPER','name'=>'Synthetic helper']);$ok($s->values($actors['trainer'],$t,[$child])===[],'helper_function_not_trainer');$db->table('clubunio.staff_functions')->where('id',$function)->update(['code'=>'ASSISTANT_TRAINER']);$ok($s->values($actors['trainer'],$t,[$child])[$child]===$full,'assistant_trainer_allowed');
 $db->table('clubunio.tenant_settings')->where('id',$setting)->update(['encrypted_value'=>Crypt::encryptString((string)$past)]);$ok($s->values($actors['trainer'],$t,[$child])===[],'season_change_fresh');$db->table('clubunio.tenant_settings')->where('id',$setting)->update(['encrypted_value'=>Crypt::encryptString((string)$season)]);
 $db->table('clubunio.account_member_links')->where('id',$parentLink)->update(['state'=>'pending']);$ok($s->values($actors['parent'],$t,[$child])===[],'parent_link_revocation_fresh');$db->table('clubunio.account_member_links')->where('id',$parentLink)->update(['state'=>'approved']);
 request()->attributes->set('clubunio_impersonation',true);$ok($s->values($actors['office'],$t,[$child])===[],'impersonation_denied');request()->attributes->remove('clubunio_impersonation');
 $ok(!array_key_exists('ahv_encrypted',Member::findOrFail($child)->toArray()),'cipher_hidden_in_model_json');
 $mobile=app(App\ClubUnio\Mobile\MobileMemberData::class);
 $ok(($mobile->details($actors['parent'],$t,$child)['AHVNummer']??null)===$full,'mobile_parent_full_number');
 $ok(($mobile->details($actors['self'],$t,$selves['self'])['AHVNummer']??null)===$full,'mobile_self_full_number');
 $ok(($mobile->details($actors['trainer'],$t,$child,$team)['AHVNummer']??null)===$full,'mobile_trainer_dossier_full_number');
 $ok(!array_key_exists('AHVNummer',$mobile->details($actors['trainer'],$t,$child)),'mobile_contact_only_not_expanded');
 Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('clubunio'));Filament\Facades\Filament::auth()->setUser($actors['office']);Filament\Facades\Filament::setTenant($t,isQuiet:true);
 $record=Member::findOrFail($child);$page=new App\ClubUnio\Resources\MemberResource\Pages\ViewMember;$page->record=$record;
 $schema=App\ClubUnio\Resources\MemberResource::infolist(Filament\Schemas\Schema::make($page)->record($record));
 $entry=$schema->getComponent(fn($c)=>$c instanceof Filament\Infolists\Components\TextEntry&&$c->getName()==='association_ahv_status',withHidden:true);
 $ok($entry->getState()===$full,'backoffice_infolist_full_number');
 auth('portal')->setUser($actors['parent']);
 foreach(['de','en']as$locale){app()->setLocale($locale);$data=$s->dossier($actors['parent'],$t,$child);$html=view('clubunio.portal.member-association',$data+['tenant'=>$t])->render();$ok(str_contains($html,$full)&&!str_contains($html,'association.'),'render_full_number_'.$locale);}
 $ok(Http::recorded()->isEmpty(),'zero_provider_http');
}catch(Throwable $e){$failed=true;fwrite(STDERR,json_encode(['type'=>$e::class,'line'=>$e->getLine(),'binding'=>$e instanceof Illuminate\Contracts\Container\BindingResolutionException?$e->getMessage():null,'frames'=>array_map(fn($f)=>['file'=>$f['file']??null,'line'=>$f['line']??null],array_slice($e->getTrace(),0,12)),'check'=>$e instanceof LogicException?$e->getMessage():null,'sqlstate'=>$e instanceof Illuminate\Database\QueryException?($e->errorInfo[0]??null):null,'query_shape'=>$e instanceof Illuminate\Database\QueryException?$e->getSql():null]).PHP_EOL);}
finally{while($db->transactionLevel()>0)$db->rollBack();}
echo json_encode(['target'=>$env,'checks'=>count($checks),'failed'=>$failed,'rollback'=>true,'outbound'=>0]).PHP_EOL;exit($failed?1:0);
