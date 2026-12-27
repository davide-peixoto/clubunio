<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;

final class ErpNextSupport
{
    public function __construct(private OwnerErpNextClient $client, private OwnerErpNextCustomers $customers) {}
    private function db() { return DB::connection('clubunio'); }
    public function enabled(): bool { return $this->client->enabled() && $this->customers->ready() && $this->db()->getSchemaBuilder()->hasTable('clubora.support_erpnext_links'); }
    public function linked(string $id): bool { return $this->db()->getSchemaBuilder()->hasTable('clubora.support_erpnext_links') && $this->db()->table('clubora.support_erpnext_links')->where('ticket_id',$id)->whereNotNull('issue_id')->exists(); }

    public function detail(string $id): array
    {
        $ticket=$this->ticket($id); $customer=$this->customers->row((int)$ticket->tenant_id);
        $row=$this->enabled() ? $this->db()->table('clubora.support_erpnext_links')->where('ticket_id',$id)->first() : null;
        $same=$row && $row->origin===$this->client->origin() && $row->reference===$this->client->reference('ticket',$id);
        return ['enabled'=>$this->enabled(),'customer_ready'=>$customer?->status==='linked','tenant_id'=>(int)$ticket->tenant_id,
            'status'=>$row?->status,'last_sync_at'=>$row?->last_sync_at,'url'=>$same && $row->issue_id ? $this->client->documentUrl('Issue',$row->issue_id) : null];
    }

    public function queue(string $id): void
    {
        if (!$this->enabled()) return;
        $ticket=$this->ticket($id);$customer=$this->customers->row((int)$ticket->tenant_id);
        if (!$customer || $customer->status!=='linked') return;
        abort_unless($customer->origin===$this->client->origin() && $customer->reference===$this->client->reference('tenant',$ticket->tenant_id),409,trans('owner_erpnext.target_changed'));
        $this->db()->table('clubora.support_erpnext_links')->insertOrIgnore(['ticket_id'=>$id,'tenant_id'=>$ticket->tenant_id,
            'origin'=>$customer->origin,'reference'=>$this->client->reference('ticket',$id),'customer_id'=>$customer->customer_id]);
    }

    public function sync(Account $actor,string $id): bool
    {
        app(PlatformAdministrationService::class)->authorize($actor);
        $this->queue($id);
        return $this->process($id);
    }

    /** Called by the bounded console worker or after explicit owner authorization. */
    public function process(string $id): bool
    {
        abort_unless($this->enabled(),503,trans('owner_erpnext.unavailable'));
        $ticket=$this->ticket($id);$lease=(string)Str::uuid();
        $row=$this->db()->transaction(function () use ($id,$lease,$ticket) {
            $q=$this->db()->table('clubora.support_erpnext_links')->where('ticket_id',$id);
            $row=(clone $q)->lockForUpdate()->first();
            abort_unless($row && (int)$row->tenant_id===(int)$ticket->tenant_id,409,trans('owner_erpnext.customer_required'));
            abort_unless($row->origin===$this->client->origin() && $row->reference===$this->client->reference('ticket',$id),409,trans('owner_erpnext.target_changed'));
            if ($row->busy_until && CarbonImmutable::parse($row->busy_until)->isFuture()) return null;
            $q->update(['lease_id'=>$lease,'busy_until'=>now()->addMinutes(5),'last_attempt_at'=>now()]);
            return $row;
        });
        if (!$row) return false;
        try {
            $customer=$this->client->get('Customer',$row->customer_id);
            abort_unless(($customer['custom_clubunio_owner_reference']??null)===$this->client->reference('tenant',$ticket->tenant_id),409,trans('owner_erpnext.review'));
            $public=$this->db()->table('clubora.support_posts')->where('ticket_id',$id)->where('internal',false)->orderBy('id');
            $summary=(clone $public)->first();abort_unless($summary,409,trans('owner_erpnext.review'));
            if ($row->issue_id) $issue=$this->client->get('Issue',$row->issue_id);
            else {
                $found=$this->client->find('Issue',[['custom_clubunio_owner_reference','=',$row->reference]],
                    ['name','customer','custom_clubunio_owner_reference','custom_clubunio_tenant_reference','status']);
                abort_if(count($found)>1,409,trans('owner_erpnext.review'));
                $issue=$found[0] ?? $this->client->create('Issue',['subject'=>$ticket->subject,'customer'=>$row->customer_id,
                    'description'=>nl2br(e($summary->body),false),'status'=>'Open',
                    'custom_clubunio_platform_url'=>rtrim((string)config('clubunio-owner-erpnext.platform_origin'),'/').'/platform/support?'.http_build_query(['ticket'=>$id]),
                    'custom_clubunio_owner_reference'=>$row->reference,'custom_clubunio_tenant_reference'=>$this->client->reference('tenant',$ticket->tenant_id)]);
            }
            $this->verifyIssue($issue,$row);
            $this->lease($id,$lease)->update(['issue_id'=>$issue['name']]);
            foreach ((clone $public)->where('id','>',$row->last_post_id)->limit(10)->get() as $post) {
                $ref=$this->client->reference('post',$post->id);
                $found=$this->client->find('Comment',[['custom_clubunio_owner_reference','=',$ref]],
                    ['name','reference_doctype','reference_name','custom_clubunio_owner_reference']);
                abort_if(count($found)>1,409,trans('owner_erpnext.review'));
                $comment=$found[0] ?? $this->client->create('Comment',['comment_type'=>'Comment','reference_doctype'=>'Issue','reference_name'=>$issue['name'],
                    'content'=>nl2br(e($post->body),false).$this->attachmentLinks($id,(int)$post->id), 'custom_clubunio_owner_reference'=>$ref]);
                abort_unless(is_string($comment['name']??null) && $comment['name']!=='' && ($comment['reference_doctype']??null)==='Issue' && ($comment['reference_name']??null)===$issue['name']
                    && ($comment['custom_clubunio_owner_reference']??null)===$ref,409,trans('owner_erpnext.review'));
                $this->lease($id,$lease)->update(['last_post_id'=>$post->id]);
            }
            // Only explicitly published, immutable, club-visible reply documents cross back.
            $issue=$this->client->get('Issue',$issue['name']);$this->verifyIssue($issue,$row);
            for ($offset=0; ; $offset+=100) {
                abort_if($offset>=5000,409,trans('owner_erpnext.review'));
                $replies=$this->client->find('ClubUnio Support Reply',[['issue','=',$issue['name']],['docstatus','=',1],['visible_to_club','=',1]],
                    ['name','issue','body','visible_to_club','docstatus','owner','creation','modified'],$offset);
                $fresh=$this->client->get('Issue',$issue['name']);$this->verifyIssue($fresh,$row);
                foreach ($replies as $reply) $this->importReply($row,$issue,$reply);
                $this->lease($id,$lease)->update(['busy_until'=>now()->addMinutes(5)]);
                $issue=$fresh;
                if (count($replies)<100) break;
            }
            $state=match($issue['status']??null) { 'Open'=>'open','Replied','Hold','On Hold'=>'waiting','Resolved','Closed'=>'closed',default=>null };
            abort_unless($state,409,trans('owner_erpnext.review'));
            $this->db()->transaction(function () use ($id,$lease,$state) {
                abort_unless($this->lease($id,$lease)->lockForUpdate()->first(),409);
                $this->db()->table('clubora.support_tickets')->where('id',$id)->where('audience','platform')->update(['status'=>$state]);
                $this->lease($id,$lease)->update(['status'=>'linked','last_sync_at'=>now(),'updated_at'=>now()]);
            });
            return true;
        } catch (\Throwable) {
            $this->lease($id,$lease)->update(['status'=>'attention','updated_at'=>now()]);
            return false;
        } finally {
            $this->lease($id,$lease)->update(['lease_id'=>null,'busy_until'=>null]);
        }
    }

    public function replies(string $ticketId)
    {
        if (!$this->db()->getSchemaBuilder()->hasTable('clubora.support_erpnext_replies')) return collect();
        return $this->db()->table('clubora.support_erpnext_replies')->where('ticket_id',$ticketId)->orderBy('id')->get()
            ->map(fn($r)=>(object)['id'=>-(int)$r->id,'body'=>$r->body,'internal'=>false,'created_at'=>$r->created_at,'attachments'=>collect()]);
    }

    private function importReply(object $row,array $issue,array $reply): void
    {
        abort_unless(($reply['issue']??null)===$issue['name'] && (int)($reply['docstatus']??0)===1 && (int)($reply['visible_to_club']??0)===1
            && is_string($reply['name']??null) && mb_strlen($reply['name'])<=140 && is_string($reply['body']??null)
            && mb_strlen(trim($reply['body']))>=1 && mb_strlen($reply['body'])<=10000,409,trans('owner_erpnext.review'));
        $date=CarbonImmutable::parse($reply['modified']??$reply['creation'],config('clubunio-owner-erpnext.timezone'))->utc();
        $this->db()->transaction(function () use ($row,$reply,$date) {
            $existing=$this->db()->table('clubora.support_erpnext_replies')->where('origin',$row->origin)->where('remote_id',$reply['name'])->first();
            abort_if($existing && ($existing->ticket_id!==$row->ticket_id || $existing->body!==$reply['body']),409,trans('owner_erpnext.review'));
            $inserted=$this->db()->table('clubora.support_erpnext_replies')->insertOrIgnore(['ticket_id'=>$row->ticket_id,'origin'=>$row->origin,'remote_id'=>$reply['name'],
                'body'=>$reply['body'],'remote_author'=>(string)($reply['owner']??''),'created_at'=>$date]);
            $stored=$this->db()->table('clubora.support_erpnext_replies')->where('origin',$row->origin)->where('remote_id',$reply['name'])->first();
            abort_unless($stored && $stored->ticket_id===$row->ticket_id && $stored->body===$reply['body'],409,trans('owner_erpnext.review'));
            if ($inserted) $this->notifyClubStaff($row);
        });
    }

    private function notifyClubStaff(object $row): void
    {
        $ticket=$this->ticket($row->ticket_id);
        $person=$this->db()->table('clubora.tenant_accounts as membership')->join('clubora.accounts as account','account.id','=','membership.account_id')
            ->where('membership.tenant_id',$ticket->tenant_id)->where('account.id',$ticket->requester_id)
            ->whereIn('membership.role',SupportAccess::STAFF_ROLES)->where('account.active',true)->where('account.api_only',false)
            ->first(['account.id','account.preferred_locale']);
        $post=$this->db()->table('clubora.support_posts')->where('ticket_id',$ticket->source_id)->where('internal',false)->orderBy('id')->value('id');
        if (!$person || !$post) return;
        $locale=app(LanguagePreferences::class)->resolve($person->preferred_locale,config('app.fallback_locale'));
        $this->db()->table('clubora.notifications')->insert(['tenant_id'=>$ticket->tenant_id,'account_id'=>$person->id,
            'title'=>trans('support.notice_title',[],$locale),'body'=>trans('support.notice_body',[],$locale),'object_type'=>'support','object_id'=>$post]);
    }

    private function ticket(string $id): object
    {
        abort_unless(Str::isUuid($id),422);
        $ticket=$this->db()->table('clubora.support_tickets')->where('id',$id)->where('audience','platform')->whereNotNull('source_id')->first();
        abort_unless($ticket,404);return $ticket;
    }
    private function lease(string $id,string $lease) { return $this->db()->table('clubora.support_erpnext_links')->where('ticket_id',$id)->where('lease_id',$lease); }
    private function verifyIssue(array $issue,object $row): void
    {
        abort_unless(is_string($issue['name']??null) && $issue['name']!=='' && mb_strlen($issue['name'])<=140 && ($issue['customer']??null)===$row->customer_id
            && ($issue['custom_clubunio_owner_reference']??null)===$row->reference
            && ($issue['custom_clubunio_tenant_reference']??null)===$this->client->reference('tenant',$row->tenant_id),409,trans('owner_erpnext.review'));
        abort_if($row->issue_id && $row->issue_id!==$issue['name'],409,trans('owner_erpnext.review'));
    }
    private function attachmentLinks(string $ticket,int $post): string
    {
        $origin=rtrim((string)config('clubunio-owner-erpnext.platform_origin'),'/');
        abort_unless(preg_match('~\Ahttps://[a-z0-9.-]+\z~iD',$origin),503);
        $html='';
        foreach ($this->db()->table('clubora.support_attachments')->where('post_id',$post)->get(['id','filename']) as $file) {
            $url=$origin.'/platform/support?'.http_build_query(['ticket'=>$ticket,'attachment'=>$file->id]);
            $html.='<p><a href="'.e($url).'">'.e($file->filename).'</a></p>';
        }
        return $html;
    }
}
