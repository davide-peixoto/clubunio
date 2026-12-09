<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A request for human review. Never changes membership, identity or sessions. */
final class AccountDeletionRequests
{
    public function current(Account $actor, Tenant $tenant): ?array
    {
        $row = DB::connection('clubunio')->table('clubora.account_deletion_requests as r')
            ->join('clubora.support_tickets as t','t.id','=','r.ticket_id')
            ->where('r.tenant_id',$tenant->id)->where('r.account_id',$actor->id)
            ->first(['r.id','r.ticket_id','r.created_at','t.status']);
        return $row ? ['id'=>$row->id,'ticket_id'=>$row->ticket_id,'status'=>$row->status,'created_at'=>$row->created_at] : null;
    }
    public function submit(Account $actor, Tenant $tenant, \Closure $reauthorize): array
    {
        abort_unless(config('clubunio-support.enabled',false),503);
        return DB::connection('clubunio')->transaction(function () use ($actor,$tenant,$reauthorize) {
            Account::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $reauthorize();
            app(SupportAccess::class)->role(request(),$actor,$tenant);
            if ($existing=$this->current($actor,$tenant)) return $existing;
            $db=DB::connection('clubunio'); $id=(string)Str::uuid(); $ticket=(string)Str::uuid();
            $language=app(LanguagePreferences::class)->resolve($actor->preferred_locale,config('app.fallback_locale'));
            $db->table('clubora.support_tickets')->insert(['id'=>$ticket,'tenant_id'=>$tenant->id,
                'requester_id'=>$actor->id,'audience'=>'club','subject'=>trans('account_privacy.deletion_subject',[],$language)]);
            $post=$db->table('clubora.support_posts')->insertGetId(['ticket_id'=>$ticket,'author_id'=>$actor->id,
                'body'=>trans('account_privacy.deletion_body',[],$language),'internal'=>false]);
            $db->table('clubora.account_deletion_requests')->insert(['id'=>$id,'tenant_id'=>$tenant->id,
                'account_id'=>$actor->id,'ticket_id'=>$ticket,'created_at'=>now()]);
            $db->table('clubora.object_changes')->insert(['tenant_id'=>$tenant->id,'actor_id'=>$actor->id,
                'object_type'=>'account_deletion_requests','object_id'=>$actor->id,
                'after_value'=>json_encode(['request_id'=>$id,'ticket_id'=>$ticket,'membership_unchanged'=>true],JSON_THROW_ON_ERROR)]);
            foreach ($db->table('clubora.tenant_accounts as ta')->join('clubora.accounts as a','a.id','=','ta.account_id')
                ->where('ta.tenant_id',$tenant->id)->whereIn('ta.role',['admin','office'])->where('a.active',true)->where('a.api_only',false)
                ->get(['a.id','a.preferred_locale']) as $office) {
                $locale=app(LanguagePreferences::class)->resolve($office->preferred_locale,config('app.fallback_locale'));
                $db->table('clubora.notifications')->insert(['tenant_id'=>$tenant->id,'account_id'=>$office->id,
                    'title'=>trans('account_privacy.deletion_subject',[],$locale),'body'=>trans('account_privacy.office_notice',[],$locale),
                    'object_type'=>'support','object_id'=>$post]);
            }
            return $this->current($actor,$tenant);
        });
    }
}
