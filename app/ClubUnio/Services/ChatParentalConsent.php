<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Member, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Schema};

/** Independent from permission to view a child's member dossier. */
final class ChatParentalConsent
{
    private function db() { return DB::connection('clubunio'); }
    public function ready(): bool { return Schema::connection('clubunio')->hasTable('clubora.chat_parental_consents'); }
    public function needsConsent(object $member): bool
    {
        if (!$member->birth_date) return true;
        try { $birth=CarbonImmutable::parse($member->birth_date,'Europe/Zurich')->startOfDay(); }
        catch (\Throwable) { return true; }
        $today=CarbonImmutable::now('Europe/Zurich')->startOfDay();
        return $birth->gt($today) || $birth->addYearsNoOverflow(13)->gt($today);
    }
    private function knownChild(Account $actor, Tenant $tenant): bool
    {
        return $this->own($actor,$tenant)->contains(function ($member) {
            if (!$member->birth_date) return true;
            try { return CarbonImmutable::parse($member->birth_date,'Europe/Zurich')->addYearsNoOverflow(18)->gt(CarbonImmutable::now('Europe/Zurich')); }
            catch (\Throwable) { return true; }
        });
    }
    private function own(Account $actor, Tenant $tenant)
    {
        // Production requires the canonical schema. Only minimal SQLite policy fixtures
        // may omit personal-member tables; never turn a broken live schema into a grant.
        if ($this->db()->getDriverName()==='sqlite' && (!Schema::connection('clubunio')->hasTable('clubora.account_member_links')
            || !Schema::connection('clubunio')->hasTable('clubora.members'))) return collect();
        return $this->db()->table('clubora.account_member_links as l')
            ->join('clubora.members as m',fn($j)=>$j->on('m.id','=','l.member_id')->on('m.tenant_id','=','l.tenant_id'))
            ->where('l.tenant_id',$tenant->id)->where('l.account_id',$actor->id)
            ->where('l.kind','self')->where('l.state','approved')->get(['m.id','m.tenant_id','m.birth_date','m.mother_email','m.father_email']);
    }
    private function legal(Account $parent, Tenant $tenant, object $link, object $member): bool
    {
        return (int)$link->account_id===(int)$parent->id && (int)$link->tenant_id===(int)$tenant->id
            && (int)$link->member_id===(int)$member->id && (bool)$parent->fresh()?->active && !$parent->api_only
            && !$this->knownChild($parent,$tenant)
            && app(ParentAccessPolicy::class)->effectiveDocumentSigning($link,$member);
    }
    public function memberAllowed(Tenant $tenant, object $member): bool
    {
        if (!$this->needsConsent($member)) return true;
        if (!$member->birth_date || !$this->ready()) return false;
        $row=$this->db()->table('clubora.chat_parental_consents')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->first();
        if (!$row || !$row->allowed) return false;
        $link=$this->db()->table('clubora.account_member_links')->where('id',$row->parent_link_id)->first();
        $parent=Account::find($row->decided_by);
        return $link && $parent && (int)$link->revision===(int)$row->parent_link_revision
            && $this->legal($parent,$tenant,$link,$member);
    }
    public function needsSafetyNotice(Account $actor, Tenant $tenant): bool
    {
        return $this->own($actor,$tenant)->contains(fn($member)=>$this->needsConsent($member));
    }
    public function allows(Account $actor, Tenant $tenant): bool
    {
        foreach ($this->own($actor,$tenant) as $member) if (!$this->memberAllowed($tenant,$member)) return false;
        return true;
    }
    public function authorize(Account $actor, Tenant $tenant): void
    {
        abort_unless($this->allows($actor,$tenant),403,trans('account_privacy.chat_locked'));
    }
    public function profile(Account $actor, Tenant $tenant): array
    {
        $rows=[];
        if ($this->ready()) {
            foreach ($this->db()->table('clubora.account_member_links')->where('tenant_id',$tenant->id)
                ->where('account_id',$actor->id)->where('kind','parent')->where('state','approved')->orderBy('id')->get() as $link) {
                $member=app(MemberAccessService::class)->activeMembers($tenant)->find($link->member_id);
                if (!$member || !$this->needsConsent($member) || !$this->legal($actor,$tenant,$link,$member)) continue;
                $decision=$this->db()->table('clubora.chat_parental_consents')->where('tenant_id',$tenant->id)->where('member_id',$member->id)->first();
                $rows[]=['MemberID'=>(int)$member->id,'Name'=>trim($member->first_name.' '.$member->last_name),
                    'Allowed'=>$this->memberAllowed($tenant,$member),'Revision'=>(int)($decision->revision??0)];
            }
        }
        return ['ChatAllowed'=>$this->allows($actor,$tenant),'Children'=>$rows];
    }
    public function decide(Account $actor,Tenant $tenant,int $memberId,int $revision,bool $allowed,\Closure $reauthorize): void
    {
        abort_unless($this->ready(),503);
        $this->db()->transaction(function () use($actor,$tenant,$memberId,$revision,$allowed,$reauthorize) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail(); $reauthorize();
            app(SupportAccess::class)->realAccount(request(),$actor);
            $member=app(MemberAccessService::class)->activeMembers($tenant)->lockForUpdate()->findOrFail($memberId);
            abort_unless($member->birth_date && $this->needsConsent($member),422);
            $links=$this->db()->table('clubora.account_member_links')->where('tenant_id',$tenant->id)->where('member_id',$memberId)
                ->where('account_id',$actor->id)->where('kind','parent')->where('state','approved')->lockForUpdate()->get();
            $link=$links->first(fn($link)=>$this->legal($actor,$tenant,$link,$member));
            abort_unless($link,403);
            $old=$this->db()->table('clubora.chat_parental_consents')->where('tenant_id',$tenant->id)->where('member_id',$memberId)->lockForUpdate()->first();
            abort_unless((int)($old->revision??0)===$revision,409);
            $values=['parent_link_id'=>$link->id,'parent_link_revision'=>$link->revision,'allowed'=>$allowed,
                'revision'=>$revision+1,'decided_by'=>$actor->id,'decided_at'=>now()];
            $this->db()->table('clubora.chat_parental_consents')->updateOrInsert(['tenant_id'=>$tenant->id,'member_id'=>$memberId],$values);
            $this->db()->table('clubora.object_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$actor->id,
                'object_type'=>'chat_parental_consents','object_id'=>$memberId,
                'before_value'=>$old?json_encode(['allowed'=>(bool)$old->allowed,'revision'=>$old->revision]):null,
                'after_value'=>json_encode($values,JSON_THROW_ON_ERROR)]);
        });
    }
}
