<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Called after a verified, exactly bound OIDC identity; never an email-only login. */
final class AutomaticClubIdentity
{
    public function enabled(Tenant $tenant): bool
    {
        return in_array((int) $tenant->id, config('clubunio-verein-oidc.automatic_identity_tenant_ids', []), true);
    }

    private function normal(?string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value ?? '')) ?? '');
    }

    /** Lookup only: unknown/conflicting details must not create a provider identity. */
    public function candidates(Tenant $tenant, string $email, string $first, string $last): ?array
    {
        $email = $this->normal($email); $first = $this->normal($first); $last = $this->normal($last);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $first === '' || $last === '') return null;
        $members = app(MemberAccessService::class)->activeMembers($tenant);
        $own = (clone $members)->whereRaw('lower(trim(email)) = ?', [$email])->limit(52)->get(['id','first_name','last_name']);
        if ($own->count() > 51) return null;
        $db = DB::connection('clubunio'); $canonical = app(RepresentativeService::class)->enabled($tenant);
        $today = now('Europe/Zurich')->toDateString(); $children = [];
        $minor = fn ($birth) => $birth && $birth <= $today && CarbonImmutable::parse($birth)->addYearsNoOverflow(18)->toDateString() > $today;
        $legacy = (clone $members)->where(fn ($q) => $q->whereRaw('lower(trim(mother_email)) = ?', [$email])->orWhereRaw('lower(trim(father_email)) = ?', [$email]));
        if ($canonical) $legacy->whereNotExists(fn ($q) => $q->selectRaw('1')->from('clubora.member_representatives as r')
            ->whereColumn('r.tenant_id', 'clubora.members.tenant_id')->whereColumn('r.member_id', 'clubora.members.id'));
        $rows = $legacy->limit(51)->get(['id','birth_date','mother_email','mother_name','father_email','father_name']);
        if ($rows->count() > 50) return null;
        foreach ($rows as $row) {
            if (!$minor(substr((string) $row->birth_date, 0, 10))) continue;
            foreach (['mother','father'] as $parent) {
                if ($this->normal($row->{$parent.'_email'}) !== $email) continue;
                if (!in_array($this->normal($row->{$parent.'_name'}), ["$first $last", "$last $first"], true)) return null;
                $children[(int) $row->id] = (int) $row->id;
            }
        }
        if ($canonical) {
            $rows = $db->table('clubora.member_representatives as r')->join('clubora.canonical_contacts as c', fn ($q) => $q->on('c.id','r.contact_id')->on('c.tenant_id','r.tenant_id'))
                ->join('clubora.members as m', fn ($q) => $q->on('m.id','r.member_id')->on('m.tenant_id','r.tenant_id'))
                ->where('r.tenant_id',$tenant->id)->whereIn('r.member_id',(clone $members)->select('clubora.members.id'))
                ->where('r.state','approved')->whereNotNull('r.approved_by')->whereNotNull('r.approved_at')->where('r.login_enabled',true)
                ->tap(fn ($query) => app(ParentAccessPolicy::class)->scopeRepresentativeRights($query, 'view', 'm.birth_date'))
                ->where(fn ($q) => $q->whereNull('r.valid_from')->orWhere('r.valid_from','<=',$today))
                ->where(fn ($q) => $q->whereNull('r.valid_until')->orWhere('r.valid_until','>=',$today))
                ->where('c.login_email',$email)->where(fn ($q) => $q->where(fn ($q) => $q->where('c.kind','person')->whereColumn('c.email','c.login_email'))
                    ->orWhere(fn ($q) => $q->where('c.kind','organisation')->whereNotNull('c.contact_name')->where(fn ($q) => $q->whereNull('c.email')->orWhereColumn('c.email','!=','c.login_email'))))
                ->limit(51)->get(['r.member_id','r.is_legal','m.birth_date','c.kind','c.name','c.contact_name']);
            if ($rows->count() > 50) return null;
            $legalChildren = [];
            $fullLegalName = $shortLegalName = false;
            foreach ($rows->groupBy('member_id') as $group) {
                if ($group->count() !== 1) return null;
                $row = $group->first();
                if (!$minor(substr((string) $row->birth_date,0,10))) continue;
                $name = $row->kind === 'person' ? $row->name : $row->contact_name;
                $legal = $row->kind === 'person' && $row->is_legal;
                if (in_array($this->normal($name),["$first $last","$last $first"],true)) {
                    if ($legal) $fullLegalName = true;
                } elseif ($legal && $this->normal($name) === $first) {
                    $shortLegalName = true;
                } else {
                    return null;
                }
                if ($legal) $legalChildren[(int) $row->member_id] = true;
                $children[(int) $row->member_id] = (int) $row->member_id;
            }
            // A first name alone is never an identity proof. Require another
            // approved, current legal contact with the same address and full name.
            if ($shortLegalName && !$fullLegalName) return null;
            if ($fullLegalName) {
                foreach ($own as $member) {
                    if (isset($legalChildren[(int) $member->id])
                        && $this->normal($member->first_name) === $first && $this->normal($member->last_name) === $last) return null;
                }
                // A minor's shared contact address cannot confer self access.
                $own = $own->reject(fn ($member) => isset($legalChildren[(int) $member->id]))->values();
            }
        }
        if ($own->count() > 1 || ($own->isNotEmpty() && ($this->normal($own[0]->first_name) !== $first || $this->normal($own[0]->last_name) !== $last))) return null;
        $id = $own->isEmpty() ? null : (int) $own[0]->id;
        if (($id !== null && isset($children[$id])) || ($id === null && $children === [])) return null;
        sort($children);
        return ['member_id'=>$id,'child_ids'=>array_values($children)];
    }

    /** No adoption by email: the callback has already resolved this exact issuer/subject. */
    public function verifiedLogin(Account $actor, \stdClass $claims, ?Tenant $onlyTenant = null): void
    {
        if (config('clubunio-verein-oidc.automatic_identity_tenant_ids', []) === []) return;
        if (($claims->email_verified ?? null) !== true || ($claims->iss ?? null) !== config('clubunio-verein-oidc.issuer')
            || !is_string($claims->sub ?? null) || !is_string($claims->email ?? null)
            || $this->normal($actor->username) !== $this->normal($claims->email) || $actor->api_only
            || !KeycloakLogoutState::accepts($actor,$claims)) return;
        $db = DB::connection('clubunio');
        if (!$db->table('clubora.keycloak_account_links')->where('issuer',$claims->iss)->where('subject',$claims->sub)->where('account_id',$actor->id)->exists()) return;
        $ids = config('clubunio-verein-oidc.automatic_identity_tenant_ids', []);
        $tenants = Tenant::whereIn('id',$ids)->when($onlyTenant,fn ($q) => $q->whereKey($onlyTenant->id))->get();
        foreach ($tenants as $tenant) $db->transaction(function () use ($db,$actor,$tenant,$claims) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $account = Account::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if ($this->normal($account->username) !== $this->normal($claims->email) || !KeycloakLogoutState::accepts($account,$claims)
                || !$db->table('clubora.keycloak_account_links')->where('issuer',$claims->iss)->where('subject',$claims->sub)
                    // Identity links are append-only for the runtime role. The account
                    // and tenant above are already locked; a row lock here requires
                    // UPDATE privileges that this immutable mapping must not have.
                    ->where('account_id',$account->id)->first()) return;
            $membership = $db->table('clubora.tenant_accounts')->where('tenant_id',$tenant->id)->where('account_id',$account->id)->lockForUpdate()->first();
            if ($membership === null) {
                // A verified existing identity may join another explicitly enabled club,
                // but an inactive account must never be resurrected by that association.
                if (!$account->active || $account->api_only || $this->candidates($tenant,$claims->email,(string) ($claims->given_name ?? ''),(string) ($claims->family_name ?? '')) === null) return;
                $id = $db->table('clubora.tenant_accounts')->insertGetId(['tenant_id'=>$tenant->id,'account_id'=>$account->id,'role'=>'member','portal_enabled'=>true]);
                $this->audit($account,$tenant,'tenant_accounts',$id,['event'=>'automatic_verified_membership']);
                $membership = $db->table('clubora.tenant_accounts')->where('id',$id)->first();
            }
            // Administrative, clubhouse and profile permissions remain manual.
            if (!$membership || !in_array($membership->role,['member','trainer','technical_lead'],true) || $account->api_only) return;
            $audits = $db->table('clubora.object_changes')->where('tenant_id',$tenant->id)->where('object_type','accounts')->where('object_id',$account->id)->get(['after_value']);
            $initial = !$account->active && !$membership->portal_enabled && $audits->count() === 1 && (json_decode($audits[0]->after_value,true)['event'] ?? null) === 'keycloak_app_registration'
                && $db->table('clubora.mobile_identity_challenges')->where('tenant_id',$tenant->id)->where('account_id',$account->id)
                    ->where('purpose','register')->where('state','completed')->where('delivery_state','sent')->exists();
            // Explicit suspension after registration must never be silently undone.
            if ((!$account->active || !$membership->portal_enabled) && !$initial) return;
            $match = $this->candidates($tenant,$claims->email,(string) ($claims->given_name ?? ''),(string) ($claims->family_name ?? ''));
            $links = $db->table('clubora.account_member_links')->where('tenant_id',$tenant->id)->where('account_id',$account->id);
            foreach ((clone $links)->where('kind','self')->where('source','automatic_verified_identity')->where('state','approved')->get() as $link) {
                if ($match === null || (int) $link->member_id !== $match['member_id']) {
                    (clone $links)->where('id',$link->id)->update(['state'=>'revoked','source'=>'automatic_identity_removed','revision'=>$link->revision+1,'updated_at'=>now()]);
                    $this->audit($account,$tenant,'account_member_links',$link->id,['event'=>'automatic_member_link_revoked']);
                }
            }
            if ($match !== null) {
                $desired = array_merge($match['member_id'] === null ? [] : [$match['member_id']],$match['child_ids']);
                $blocked = (clone $links)->whereIn('member_id',$desired)->where(fn ($q) => $q
                    ->where(fn ($q) => $q->where('state','revoked')->where(fn ($q) => $q->where('source','!=','automatic_identity_removed')->orWhereNotNull('reviewed_by')))
                    ->orWhere(fn ($q) => $q->where('state','pending')->whereNotNull('reviewed_by')))->exists();
                if ($blocked) return;
                if (!$account->active && $initial) {
                    $account->forceFill(['active'=>true])->save();
                    $this->audit($account,$tenant,'accounts',$account->id,['event'=>'automatic_verified_activation']);
                }
                if ($initial && !$membership->portal_enabled) {
                    $db->table('clubora.tenant_accounts')->where('id',$membership->id)->update(['portal_enabled'=>true]);
                    $membership->portal_enabled = true;
                }
                if ($account->active && $membership->portal_enabled && $match['member_id'] !== null) {
                    $key = ['tenant_id'=>$tenant->id,'account_id'=>$account->id,'member_id'=>$match['member_id'],'kind'=>'self'];
                    $existing = $db->table('clubora.account_member_links')->where($key)->first();
                    if (!$existing) {
                        $id = $db->table('clubora.account_member_links')->insertGetId($key+['state'=>'approved','source'=>'automatic_verified_identity']);
                        $this->audit($account,$tenant,'account_member_links',$id,['event'=>'automatic_member_link']);
                    } elseif ($existing->reviewed_by === null && ($existing->state === 'pending' || ($existing->state === 'revoked' && $existing->source === 'automatic_identity_removed'))) {
                        $db->table('clubora.account_member_links')->where('id',$existing->id)->update(['state'=>'approved','source'=>'automatic_verified_identity','revision'=>$existing->revision+1,'updated_at'=>now()]);
                        $this->audit($account,$tenant,'account_member_links',$existing->id,['event'=>$existing->state === 'pending' ? 'automatic_member_link_approved' : 'automatic_member_link_restored']);
                    }
                }
                if ($account->active && $membership->portal_enabled) app(ParentAccessService::class)->verifiedLogin($account,$claims,$tenant);
            }
            if ($account->active) {
                $effective = app(KeycloakSportRole::class)->effective($account,$tenant,$membership);
                if ($effective->role !== $membership->role) {
                    $db->table('clubora.tenant_accounts')->where('id',$membership->id)->update(['role'=>$effective->role]);
                    $this->audit($account,$tenant,'tenant_accounts',$membership->id,['event'=>'automatic_sport_role','before'=>$membership->role,'after'=>$effective->role]);
                }
            }
        });
    }

    private function audit(Account $account,Tenant $tenant,string $type,int $id,array $event): void
    {
        DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$account->id,'object_type'=>$type,'object_id'=>$id,'after_value'=>json_encode($event,JSON_THROW_ON_ERROR)]);
    }
}
