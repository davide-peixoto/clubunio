<?php
namespace App\ClubUnio\Services;
use App\ClubUnio\Models\{Account,Tenant};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Approved parent fallback for remaining active legacy review cases; original evidence stays immutable. */
final class MemberParentReviewMigration
{
    /** Omit unusable optional parent rows only in the draft; never edit the original member fields. */
    public function parentDraft(array $original): array
    {
        $values=$original;$omitted=[];
        foreach(['mother','father']as$side){
            $name=trim((string)($values[$side.'_name']??''));$email=trim((string)($values[$side.'_email']??''));$mobile=trim((string)($values[$side.'_mobile']??''));
            if($name===''&&$email===''&&$mobile==='')continue;
            if($name===''||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))){
                $omitted[]=$side;foreach(['name','email','mobile']as$field)$values[$side.'_'.$field]=null;
            }
        }
        return ['values'=>$values,'omitted'=>$omitted];
    }

    public function run(Account $actor,Tenant $tenant,?string $expected=null): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function()use($actor,$tenant,$expected){
            $db=DB::connection('clubunio');return $db->transaction(function()use($db,$actor,$tenant,$expected){
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $authorize=function()use($actor,$tenant){abort_unless($actor->fresh()?->hasUnrestrictedBackofficeAccess($tenant)&&app(MigrationReviewList::class)->allowed($actor,$tenant,'members'),403);abort_if(request()->attributes->has('clubunio_impersonation')||(request()->hasSession()&&request()->session()->has(ImpersonationService::KEY)),403);};$authorize();
                $query=$db->table('clubora.members')->where('tenant_id',$tenant->id)->where('billing_recipient_mode','legacy')->whereNull('billing_representative_id')
                    ->whereIn('id',app(MemberAccessService::class)->activeMembers($tenant)->select('clubora.members.id'))
                    ->whereIn('id',$db->table('clubora.representative_billing_migrations')->where('tenant_id',$tenant->id)->where('state','review')->select('member_id'))->orderBy('id');
                if($expected!==null)$query->lockForUpdate();$members=$query->get();abort_if($members->count()>10000,422);
                $lookup=function($table)use($db,$tenant,$expected){$q=$db->table('clubora.'.$table)->where('tenant_id',$tenant->id)->orderBy('id');if($expected!==null)$q->sharedLock();return $q->get();};
                $types=$lookup('representative_relation_types');$relations=$types->where('active',true)->whereIn('code',['mother','father'])->pluck('id','code')->all();
                $recipients=$lookup('billing_recipients');$fields=$recipients->where('active',true)->pluck('email_field','id')->all();
                $reps=$db->table('clubora.member_representatives')->where('tenant_id',$tenant->id)->whereIn('member_id',$members->pluck('id'))->orderBy('id')->get();
                $counts=['eligible'=>0,'manual'=>0,'preserved_existing'=>0];$plans=[];
                foreach($members as$m){
                    if($reps->where('member_id',$m->id)->isNotEmpty()){$counts['preserved_existing']++;continue;}
                    $draft=$this->parentDraft((array)$m);
                    $plan=app(RegistrationRepresentativeMigration::class)->candidate($draft['values'],(int)$tenant->id,(int)$m->id,$relations,$fields[$m->billing_recipient_id]??null);
                    if($plan['action']!=='convert'){$counts['manual']++;continue;}
                    try{$rows=app(RepresentativeService::class)->intake($tenant,$plan['values']);$selection=app(MemberBillingRecipientService::class)->validateIntake($tenant,$plan['values'],$rows);}
                    catch(ValidationException){$counts['manual']++;continue;}
                    if(!str_starts_with($selection,'representative:')){$counts['manual']++;continue;}
                    $counts['eligible']++;$plans[]=[$m,$rows,substr($selection,strlen('representative:')),$draft['omitted']];
                }
                $today=now('Europe/Zurich')->toDateString();$hash=hash_hmac('sha256',json_encode([$tenant->id,$actor->id,$today,$members,$types,$recipients,$reps,$counts],JSON_THROW_ON_ERROR),(string)config('app.key'));
                $changed=0;$contacts=0;
                if($expected!==null){abort_unless(preg_match('/^[a-f0-9]{64}$/D',$expected)&&hash_equals($hash,$expected),409);
                    $audit=function($type,$id,$after,$before=null)use($db,$tenant,$actor){$db->table('clubora.object_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$actor->id,'object_type'=>$type,'object_id'=>$id,'before_value'=>$before===null?null:json_encode($before,JSON_THROW_ON_ERROR),'after_value'=>json_encode($after+['operation'=>'parent_contact_fallback_20261202'],JSON_THROW_ON_ERROR)]);};
                    $rights=array_fill_keys(array_values(array_filter($db->getSchemaBuilder()->getColumnListing('clubora.member_representatives'),fn($column)=>str_starts_with($column,'right_'))),false);
                    foreach($plans as[$m,$rows,$selectedKey,$omitted]){$ids=[];$now=now()->toIso8601String();
                        foreach($rows as$row){
                            $contact=$db->table('clubora.canonical_contacts')->insertGetId(['tenant_id'=>$tenant->id,'kind'=>'person','name'=>$row['name'],'contact_name'=>null,'email'=>$row['email']??null,'mobile'=>$row['mobile']??null,'login_email'=>null,'revision'=>1,'created_at'=>$now,'updated_at'=>$now]);
                            $rep=$db->table('clubora.member_representatives')->insertGetId($rights+['tenant_id'=>$tenant->id,'member_id'=>$m->id,'contact_id'=>$contact,'relation_type_id'=>$row['relation_type_id'],'is_legal'=>true,'login_enabled'=>false,'state'=>'approved','valid_from'=>null,'valid_until'=>null,'approved_by'=>$actor->id,'approved_at'=>$now,'revision'=>1,'created_at'=>$now,'updated_at'=>$now]);
                            $ids[$row['client_key']]=$rep;$contacts++;$audit('canonical_contacts',$contact,['revision'=>1]);$audit('member_representatives',$rep,['member_id'=>$m->id,'contact_id'=>$contact,'login_enabled'=>false,'rights'=>$rights,'revision'=>1]);
                        }
                        $before=['billing_recipient_mode'=>'legacy','billing_representative_id'=>null,'billing_recipient_revision'=>(int)$m->billing_recipient_revision];$after=['billing_recipient_mode'=>'representative','billing_representative_id'=>$ids[$selectedKey],'billing_recipient_revision'=>(int)$m->billing_recipient_revision+1];
                        $n=$db->table('clubora.members')->where('tenant_id',$tenant->id)->where('id',$m->id)->where('billing_recipient_mode','legacy')->whereNull('billing_representative_id')->where('billing_recipient_revision',$m->billing_recipient_revision)->update($after);abort_unless($n===1,409);$audit('members',$m->id,$after+['unmigrated_legacy_parent_sides'=>$omitted],$before);$changed++;
                    }
                    $authorize();abort_unless(now('Europe/Zurich')->toDateString()===$today,409);
                }
                return ['tenant_id'=>(int)$tenant->id,'counts'=>$counts,'changed'=>$changed,'contacts_created'=>$contacts,'applied'=>$expected!==null,'plan_hash'=>$hash,'ledger_rewritten'=>false,'login_grants'=>false,'external_work_created'=>false];
            });
        });
    }
}
