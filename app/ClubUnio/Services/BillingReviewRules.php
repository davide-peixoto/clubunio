<?php
namespace App\ClubUnio\Services;
use App\ClubUnio\Models\{Account,Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Explicit business rules approved 2026-12-02. No fabricated contact data or external work. */
final class BillingReviewRules
{
    public function decision(object $member, string $today): string
    {
        if($member->archived_at!==null)return 'ignored_inactive';
        if(trim((string)$member->company)!=='')return 'self_company';
        if($member->is_supplier??false)return 'self_supplier';
        if($member->is_sponsor??false)return 'self_sponsor';
        if(($member->exit_date!==null && $member->exit_date<=$today) || $member->ends_membership)return 'ignored_inactive';
        $birth=(string)$member->birth_date;$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$birth);
        if(!$date || $date->format('Y-m-d')!==$birth || $birth>$today)return 'manual';
        return CarbonImmutable::parse($birth,'Europe/Zurich')->addYearsNoOverflow(18)->toDateString()<=$today?'self_adult':'manual';
    }

    private function supplier(?object $row): bool
    {
        return $row && (in_array(strtolower((string)($row->code??'')),['supplier','lieferant'],true) || (($row->code??null)==='legacy_6'&&(int)($row->legacy_id??0)===6));
    }

    public function supplierMember(\App\ClubUnio\Models\Member $member): bool
    {
        foreach(['member_statuses'=>'status_id','member_types'=>'type_id']as$table=>$field){
            if($member->$field && $this->supplier(DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id',$member->tenant_id)->where('id',$member->$field)->first()))return true;
        }
        return false;
    }

    private function sponsor(?object $row,string $table): bool
    {
        if(!$row)return false;
        $legacy=$table==='member_statuses'?3:4;
        return strtolower((string)($row->code??''))==='sponsor'
            || (($row->code??null)==='legacy_'.$legacy && (int)($row->legacy_id??0)===$legacy);
    }

    public function sponsorMember(\App\ClubUnio\Models\Member $member): bool
    {
        foreach(['member_statuses'=>'status_id','member_types'=>'type_id']as$table=>$field){
            if($member->$field && $this->sponsor(DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id',$member->tenant_id)->where('id',$member->$field)->first(),$table))return true;
        }
        return false;
    }

    public function run(Account $actor,Tenant $tenant,?string $expected=null): array
    {
        return app(BackofficeReadContext::class)->withoutSnapshot(function()use($actor,$tenant,$expected){
            $db=DB::connection('clubunio');
            return $db->transaction(function()use($db,$actor,$tenant,$expected){
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $authorize=function()use($db,$actor,$tenant){
                    abort_unless(app(MigrationReviewList::class)->allowed($actor,$tenant,'members') && $db->table('clubora.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$actor->id)->whereIn('role',['admin','office'])->exists(),403);
                    abort_if(request()->attributes->has('clubunio_impersonation')||(request()->hasSession()&&request()->session()->has(ImpersonationService::KEY)),403);
                };$authorize();
                $query=$db->table('clubora.members')->where('tenant_id',$tenant->id)->where('billing_recipient_mode','legacy')->whereNull('billing_representative_id')
                    ->whereIn('id',$db->table('clubora.representative_billing_migrations')->where('tenant_id',$tenant->id)->where('state','review')->select('member_id'))->orderBy('id');
                if($expected!==null)$query->lockForUpdate();
                $members=$query->get();abort_if($members->count()>10000,422);
                $statuses=$db->table('clubora.member_statuses')->where('tenant_id',$tenant->id);
                if($expected!==null)$statuses->sharedLock();$statuses=$statuses->orderBy('id')->get()->keyBy('id');
                $types=$db->table('clubora.member_types')->where('tenant_id',$tenant->id);if($expected!==null)$types->sharedLock();$types=$types->orderBy('id')->get()->keyBy('id');
                $today=now('Europe/Zurich')->toDateString();$counts=array_fill_keys(['self_company','self_supplier','self_sponsor','self_adult','ignored_inactive','manual'],0);$plans=[];
                foreach($members as$member){$member->is_sponsor=$this->sponsor($statuses->get($member->status_id),'member_statuses')||$this->sponsor($types->get($member->type_id),'member_types');$member->is_supplier=$this->supplier($statuses->get($member->status_id))||$this->supplier($types->get($member->type_id));$member->ends_membership=(bool)($statuses->get($member->status_id)?->ends_membership??false);$rule=$this->decision($member,$today);$counts[$rule]++;$plans[]=[$member,$rule];}
                $hash=hash_hmac('sha256',json_encode([$tenant->id,$actor->id,$today,$members,$statuses->all(),$types->all(),$counts],JSON_THROW_ON_ERROR),(string)config('app.key'));
                $changed=0;
                if($expected!==null){abort_unless(preg_match('/^[a-f0-9]{64}$/D',$expected)&&hash_equals($hash,$expected),409);
                    foreach($plans as[$member,$rule]){
                        if(!in_array($rule,['self_company','self_supplier','self_sponsor','self_adult'],true))continue;
                        $before=['billing_recipient_mode'=>$member->billing_recipient_mode,'billing_representative_id'=>$member->billing_representative_id,'billing_recipient_revision'=>(int)$member->billing_recipient_revision];
                        $after=['billing_recipient_mode'=>'self','billing_representative_id'=>null,'billing_recipient_revision'=>(int)$member->billing_recipient_revision+1];
                        $changedRows=$db->table('clubora.members')->where('tenant_id',$tenant->id)->where('id',$member->id)->where('billing_recipient_mode','legacy')->whereNull('billing_representative_id')->where('billing_recipient_revision',$member->billing_recipient_revision)->update($after);abort_unless($changedRows===1,409);
                        $db->table('clubora.object_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$actor->id,'object_type'=>'members','object_id'=>$member->id,'before_value'=>json_encode($before,JSON_THROW_ON_ERROR),'after_value'=>json_encode($after+['operation'=>'billing_review_rules_20261202','rule'=>$rule],JSON_THROW_ON_ERROR)]);$changed++;
                    }
                    $authorize();abort_unless(now('Europe/Zurich')->toDateString()===$today,409);
                }
                return ['tenant_id'=>(int)$tenant->id,'counts'=>$counts,'changed'=>$changed,'applied'=>$expected!==null,'plan_hash'=>$hash,'ledger_rewritten'=>false,'external_work_created'=>false];
            });
        });
    }
}
