<?php
namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Member, Registration, Tenant};
use Illuminate\Support\Facades\DB;

/** Live work queue. Reading never replays a migration or edits its immutable ledger. */
final class MigrationReviewList
{
    public function allowed(?Account $actor, ?Tenant $tenant, string $kind): bool
    {
        if (!$actor || !$tenant || !in_array($kind,['members','registrations'],true)) return false;
        $fresh=$actor->fresh();
        return $fresh && $fresh->active && !$fresh->api_only
            && app(RepresentativeService::class)->enabled($tenant)
            && app(ModulePermissionService::class)->allows($fresh,$tenant,$kind,'view')
            && app(ModulePermissionService::class)->allows($fresh,$tenant,$kind,'update');
    }

    public function report(Account $actor, Tenant $tenant, string $kind, string $state='open', string $search='', string $reason='', int $page=1): array
    {
        abort_unless($this->allowed($actor,$tenant,$kind),403);
        abort_unless(in_array($state,['open','resolved','ignored'],true) && mb_strlen($search)<=100 && mb_strlen($reason)<=80,422);
        $page=max(1,min($page,10000));$search=trim($search);
        if($kind==='members') {
            $query=Member::withoutGlobalScopes()->where('clubora.members.tenant_id',$tenant->id)->whereNull('archived_at')
                ->join('clubora.representative_billing_migrations as review',function($join){$join->on('review.member_id','=','clubora.members.id')->on('review.tenant_id','=','clubora.members.tenant_id');})
                ->where('review.state','review');
            $current=app(MemberAccessService::class)->activeMembers($tenant)->select('clubora.members.id');
            $active=fn()=> (clone $query)->whereIn('clubora.members.id',clone $current);
            $counts=['open'=>$active()->where('billing_recipient_mode','legacy')->count(),
                'resolved'=>$active()->whereIn('billing_recipient_mode',['self','representative'])->count(),
                'ignored'=>(clone $query)->whereNotIn('clubora.members.id',clone $current)->count()];
            if($state==='ignored')$query->whereNotIn('clubora.members.id',clone $current);
            else $query->whereIn('clubora.members.id',clone $current)->whereIn('billing_recipient_mode',$state==='open'?['legacy']:['self','representative']);
            $reasons=(clone $query)->distinct()->pluck('review.reason')->all();
            if($reason!=='')$query->where('review.reason',$reason);
            if($search!=='')$query->where(function($q)use($search){
                $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($search)).'%';
                $q->whereRaw("lower(first_name) like ? ESCAPE '!'",[$pattern])->orWhereRaw("lower(last_name) like ? ESCAPE '!'",[$pattern])->orWhereRaw("lower(company) like ? ESCAPE '!'",[$pattern]);
                if(ctype_digit($search))$q->orWhere('clubora.members.id',(int)$search);
            });
            $total=$query->count();$page=min($page,max(1,(int)ceil($total/50)));
            $rows=$query->select('clubora.members.*','review.reason as review_reason')->orderBy('last_name')->orderBy('first_name')->orderBy('clubora.members.id')->offset(($page-1)*50)->limit(50)->get();
        }else{
            abort_unless($state!=='ignored',422);
            // Markers are encrypted. Restrict to this tenant and active application workflow before decrypting.
            $query=Registration::withoutGlobalScopes()->where('tenant_id',$tenant->id)->where('active',true)->whereNull('accepted_at')
                ->whereDoesntHave('status',fn($q)=>$q->whereIn('workflow_key',['accepted','rejected']));
            abort_if((clone $query)->count()>10000,422);
            $all=$query->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()->filter(function($r){
                $values=app(RegistrationDataService::class)->values($r);
                $marker=$values['representatives_migration']??null;
                if(!is_array($marker)||!in_array($marker['state']??null,['review','resolved'],true))return false;
                $r->setAttribute('review_state',$marker['state']==='resolved'?'resolved':'open');
                $r->setAttribute('review_reasons',$marker['reasons']??[]);
                $r->setAttribute('review_contacts',array_intersect_key($values,array_flip(['mother_name','mother_email','mother_mobile','father_name','father_email','father_mobile'])));
                return true;
            });
            $counts=['open'=>$all->where('review_state','open')->count(),'resolved'=>$all->where('review_state','resolved')->count()];
            $filtered=$all->where('review_state',$state);$reasons=$filtered->flatMap(fn($r)=>$r->review_reasons)->unique()->values()->all();
            $filtered=$filtered->filter(fn($r)=>($reason===''||in_array($reason,$r->review_reasons,true))&&($search===''||(ctype_digit($search)&&(int)$search===$r->id)||str_contains(mb_strtolower($r->first_name.' '.$r->last_name),mb_strtolower($search))));
            $total=$filtered->count();$page=min($page,max(1,(int)ceil($total/50)));$rows=$filtered->slice(($page-1)*50,50)->values();
        }
        return compact('rows','counts','reasons','total','page','kind','state');
    }

    public function reason(string $kind,string $code): string
    {
        $key=$kind==='members'?'billing_recipients.migration.reason.'.$code:'migration_review.registration_reason.'.$code;
        $label=trans($key);return $label===$key?trans('migration_review.check_details'):$label;
    }
}
