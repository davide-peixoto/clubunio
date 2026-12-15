<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\MemberAccessService;
use App\ClubUnio\Services\TeamPlanningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MobileController
{
    private function actor(Request $r): Account { return $r->attributes->get('mobile.actor'); }
    private function tenant(Request $r): Tenant { return $r->attributes->get('mobile.tenant'); }
    private function data($data, int $status = 200) { return response()->json(['data' => $data], $status); }

    private function write(Request $r, callable $operation, bool $sharedTenant = false)
    {
        return DB::connection('clubunio')->transaction(function () use ($r, $operation, $sharedTenant) {
            $tenant = Tenant::whereKey($this->tenant($r)->id);
            ($sharedTenant ? $tenant->sharedLock() : $tenant->lockForUpdate())->firstOrFail();
            DB::connection('clubunio')->table('clubora.mobile_sessions')->where('id', $r->attributes->get('mobile.session')->id)->sharedLock()->firstOrFail();
            $r->attributes->set('mobile.actor', app(MobileSessions::class)->authenticate($r));
            if($r->isMethod('GET')) {
                // Middleware facts precede lock waits. Never restore them after a locked GET.
                foreach([MobileReadContext::class,ChatAccess::class,\App\ClubUnio\Services\BackofficeReadContext::class] as $context) $r->attributes->remove($context);
                $r->attributes->set(ChatAccess::class.'.generation',$r->attributes->get(ChatAccess::class.'.generation',0)+1);
                return app(MobileReadContext::class)->during($r,$this->actor($r),function()use($r,$operation){
                    app(MobileAccess::class)->enter($this->actor($r),$this->tenant($r));
                    return $operation();
                });
            }
            app(MobileAccess::class)->enter($this->actor($r), $this->tenant($r));

            return $operation();
        });
    }

    public function login(Request $r) { return $this->data(app(MobileSessions::class)->login($r)); }

    public function context(Request $r)
    {
        $actor = $this->actor($r);
        $tenants = $actor->tenants()->get()->filter(fn ($t) => app(MobileAccess::class)->canEnter($actor, $t));
        $bound = app(\App\ClubUnio\Services\TenantDomainService::class)->resolve($r);
        $language = app(MobileLanguages::class)->forAccount($actor);
        $aiOperations = array_fill_keys(['translate','correct','friendly','shorten','check'], true);
        $aiTenants = $tenants->filter(fn ($t) => !$bound || $bound->is($t));
        foreach ($aiTenants as $aiTenant) {
            foreach (app(\App\ClubUnio\Services\TenantAiPolicy::class)->chatOperations($actor,$aiTenant) as $operation=>$allowed) {
                $aiOperations[$operation] = $aiOperations[$operation] && $allowed;
            }
        }
        if ($aiTenants->isEmpty()) $aiOperations = array_fill_keys(array_keys($aiOperations),false);
        return $this->data(['account' => ['id' => (int) $actor->id, 'name' => $actor->display_name, 'username' => $actor->username],
            'language' => $language['language'], 'language_policy' => $language['language_policy'], 'language_fallback' => $language['language_fallback'],
            'tenants' => $tenants->filter(fn ($t) => ! $bound || $bound->is($t))->map(fn ($t) => ['id' => (int) $t->id, 'name' => $t->name])->values(),
            'membership_applications' => app(MobileIdentityChallenges::class)->applications($actor, $bound),
            'capabilities' => ['push' => app(MobilePushReady::class)->available($r), 'uploads' => (bool) config('clubunio-mobile.uploads_enabled'),
                'ai' => !in_array(false,$aiOperations,true), 'ai_operations'=>$aiOperations]]);
    }

    public function sessions(Request $r)
    {
        $actor = $this->actor($r);
        $current = $r->attributes->get('mobile.session')?->id;
        return $this->data(DB::connection('clubunio')->table('clubora.mobile_sessions')->where('account_id', $actor->id)
            ->whereNull('revoked_at')->where('expires_at', '>', now()->toIso8601String())->orderByDesc('created_at')->limit(30)
            ->get(['id', 'device_name', 'expires_at', 'created_at'])
            ->map(fn ($session) => (array) $session + ['current' => $session->id === $current]));
    }

    public function revoke(Request $r)
    {
        $id = $r->route('session') ?? $r->attributes->get('mobile.session')->id;
        $count = DB::connection('clubunio')->table('clubora.mobile_sessions')->where('account_id', $this->actor($r)->id)->where('id', $id)
            ->update(['revoked_at' => now()->toIso8601String()]);
        abort_unless($count, 404);
        return $this->data(['revoked' => true]);
    }

    public function teams(Request $r)
    {
        $a = $this->actor($r); $t = $this->tenant($r);
        return $this->data(['teams' => app(MobileAccess::class)->teams($a, $t)->orderBy('ts.id')->limit(100)->get(),
            'represented' => app(MemberAccessService::class)->represented($a, $t, false, 'view')->orderBy('id')->limit(50)->get(['id', 'first_name', 'last_name']),
            'can_announce' => app(ChatAccess::class)->allows($a, $t, 'announce')]);
    }

    public function chats(Request $r)
    {
        return $this->write($r, fn () => $this->data(app(ChatService::class)->conversations($this->actor($r), $this->tenant($r))),sharedTenant:true);
    }

    public function chat(Request $r)
    {
        return $this->write($r, function()use($r){
            app(ChatService::class)->table($this->tenant($r),'chat_conversations')->where('id',(int)$r->route('chat'))->lockForUpdate()->firstOrFail();
            return $this->data(app(ChatService::class)->conversation($this->actor($r),$this->tenant($r),(int)$r->route('chat')));
        },sharedTenant:true);
    }

    public function contacts(Request $r)
    {
        $d = $r->validate(['q' => 'sometimes|nullable|string|max:120', 'limit' => 'sometimes|integer|min:1|max:40']);
        return $this->data(app(MobileAccess::class)->contacts($this->actor($r), $this->tenant($r), $d['q'] ?? '', (int) ($d['limit'] ?? 40)));
    }

    public function direct(Request $r)
    {
        $d = $r->validate(['account_id' => 'required|integer|min:1']);
        return $this->write($r, fn () => $this->data(['id' => app(ChatService::class)->direct($this->actor($r), $this->tenant($r), (int) $d['account_id'])->id, 'other_account_id' => (int) $d['account_id'], 'chat_preferences' => app(ChatPreferences::class)->get($this->actor($r), $this->tenant($r)), 'uploads' => (bool) config('clubunio-mobile.uploads_enabled')]));
    }

    public function messages(Request $r)
    {
        $d = $r->validate(['after' => 'nullable|integer|min:0', 'before' => 'nullable|integer|min:1']);
        abort_if(! empty($d['after']) && ! empty($d['before']), 422);
        $result = app(ChatService::class)->messages($this->actor($r), $this->tenant($r), (int) $r->route('chat'), (int) ($d['after'] ?? 0), (int) ($d['before'] ?? 0));
        $result['meta']['ai_operations'] = app(\App\ClubUnio\Services\TenantAiPolicy::class)->chatOperations($this->actor($r),$this->tenant($r));
        return response()->json($result);
    }

    public function messageByClient(Request $r)
    {
        return $this->data(app(ChatService::class)->messageByClient($this->actor($r),$this->tenant($r),
            (int)$r->route('chat'),$r->route('client')));
    }

    public function messageReaders(Request $r)
    {
        return response()->json(app(ChatReadReceipts::class)->readers($r,$this->actor($r),$this->tenant($r),(int)$r->route('message')));
    }

    public function send(Request $r)
    {
        return $this->write($r, function () use ($r) {
            $service = app(ChatService::class); $a = $this->actor($r); $t = $this->tenant($r);
            $row = $service->send($a, $t, (int) $r->route('chat'), $r->all());
            return $this->data($service->messageDto($a, $t, $row), 201);
        }, sharedTenant: true);
    }

    public function read(Request $r)
    {
        $d = $r->validate(['message_id' => 'required|integer|min:0']);
        return $this->write($r, function () use ($r, $d) {
            app(ChatService::class)->read($this->actor($r), $this->tenant($r), (int) $r->route('chat'), (int) $d['message_id']);
            return $this->data(['read' => true]);
        });
    }

    public function mute(Request $r)
    {
        $d = $r->validate(['muted' => 'required|boolean']);
        return $this->write($r, function () use ($r, $d) {
            $s = app(ChatService::class); $t = $this->tenant($r); $a = $this->actor($r);
            $chat = $s->chat($a, $t, (int) $r->route('chat'));
            $s->table($t, 'chat_memberships')->where('conversation_id', $chat->id)->where('account_id', $a->id)->update(['muted' => $d['muted']]);
            return $this->data(['muted' => (bool) $d['muted']]);
        });
    }

    public function vote(Request $r)
    {
        $d = $r->validate(['choices' => 'present|array|max:10', 'choices.*' => 'required|uuid|distinct']);
        return $this->write($r, fn () => $this->data(app(ChatService::class)->vote($this->actor($r), $this->tenant($r), (int) $r->route('poll'), $d['choices'])));
    }

    public function events(Request $r)
    {
        $d = $r->validate(['team_season_id' => 'required|integer|min:1']);
        $s = app(TeamPlanningService::class); $a = $this->actor($r); $t = $this->tenant($r);
        abort_unless($s->teams($a, $t)->where('id', $d['team_season_id'])->exists(), 404);
        return $this->data($s->table($t, 'team_events')->where('team_season_id', $d['team_season_id'])->where('ends_at', '>=', now()->toIso8601String())
            ->orderBy('starts_at')->orderBy('id')->limit(50)->get(['id', 'team_season_id', 'title', 'kind', 'starts_at', 'ends_at', 'deadline_at', 'location', 'status', 'revision']));
    }

    public function event(Request $r)
    {
        $s = app(TeamPlanningService::class); $a = $this->actor($r); $t = $this->tenant($r);
        $event = $s->event($a, $t, (int) $r->route('event'));
        $own = app(MemberAccessService::class)->represented($a, $t, false, 'schedule')->pluck('id')->all();
        $members = $s->roster($t, $event)->whereIn('clubora.members.id', $own)->get(['id', 'first_name', 'last_name']);
        return $this->data(['event' => array_intersect_key((array) $event, array_flip(['id', 'team_season_id', 'title', 'description', 'starts_at', 'ends_at', 'deadline_at', 'location', 'status', 'kind', 'mode', 'capacity', 'revision'])),
            'participations' => $members->map(function ($member) use ($s, $t, $event) {
                $p = $s->table($t, 'team_participations')->where('event_id', $event->id)->where('member_id', $member->id)->first();
                return ['member_id' => (int) $member->id, 'name' => trim($member->first_name.' '.$member->last_name),
                    'status' => $p?->status ?? ($event->mode === 'ABMELDEN' ? 'DABEI' : 'OFFEN'), 'revision' => (int) ($p?->revision ?? 0)];
            }), 'locked' => $s->locked($event)]);
    }

    public function participate(Request $r)
    {
        $d = $r->validate(['member_id' => 'required|integer|min:1', 'revision' => 'required|integer|min:0', 'status' => 'required|in:DABEI,ABWESEND', 'comment' => 'nullable|string|max:1000']);
        return $this->write($r, function () use ($r, $d) {
            // API clients cannot widen the existing trainer workflow through attendance/status fields.
            $service = app(TeamPlanningService::class);
            $event = $service->event($this->actor($r), $this->tenant($r), (int) $r->route('event'));
            if ($service->teams($this->actor($r), $this->tenant($r), true)->where('id', $event->team_season_id)->exists()) {
                $d['attendance'] = $service->table($this->tenant($r), 'team_participations')->where('event_id', $event->id)->where('member_id', $d['member_id'])->value('attendance') ?? 'OFFEN';
            }
            $service->participate($this->actor($r), $this->tenant($r), (int) $r->route('event'), (int) $d['member_id'], $d);
            return $this->data(['saved' => true]);
        });
    }

    public function eventChat(Request $r)
    {
        return $this->write($r, function () use ($r) {
            $a = $this->actor($r); $t = $this->tenant($r);
            $event = app(TeamPlanningService::class)->event($a, $t, (int) $r->route('event'));
            $s = app(ChatService::class); $chat = $s->ensure($t, 'event', (int) $event->team_season_id, (int) $event->id);
            $s->chat($a, $t, (int) $chat->id);
            return $this->data(['id' => (int) $chat->id]);
        });
    }

    public function invoice(Request $r)
    {
        $a = $this->actor($r); $t = $this->tenant($r);
        $invoice = app(MobileAccess::class)->invoice($a, $t, (int) $r->route('invoice'));
        $erpNext = app(MobileErpNextInvoices::class)->forInvoices($t, collect([$invoice]));

        return $this->data(array_replace(['id' => (int) $invoice->id, 'member_id' => (int) $invoice->member_id,
            'status' => $invoice->status?->name, 'total_cents' => app(\App\ClubUnio\Services\InvoiceTaxService::class)->summary($invoice)['total_cents'],
            'currency' => 'CHF', 'has_pdf' => (bool) $invoice->bexio_invoice_id,
            'payment' => app(\App\ClubUnio\Integrations\InvoicePaymentService::class)->metadata($invoice)], $erpNext->get($invoice->id, [])));
    }

    public function invoicePdf(Request $r)
    {
        $actor = $this->actor($r);
        $tenant = $this->tenant($r);
        $invoice = app(MobileAccess::class)->invoice($actor, $tenant, (int) $r->route('invoice'));
        $pdf = app(\App\ClubUnio\Services\InvoicePdfService::class);

        return $pdf->preferredSource($tenant, $invoice) === 'erpnext'
            ? $pdf->openErpNext($actor, $tenant, (int) $invoice->id, portal: true)
            : $pdf->open($actor, $tenant, (int) $invoice->id, true);
    }

    public function inbox(Request $r)
    {
        $s = app(ChatService::class); $a = $this->actor($r); $t = $this->tenant($r);
        $result = [];
        foreach ($s->table($t, 'mobile_inbox')->where('account_id', $a->id)->orderByDesc('id')->limit(50)->get() as $row) {
            try {
                if ($row->kind === 'invoice') {
                    app(MobileAccess::class)->invoice($a, $t, $row->object_id);
                } elseif (in_array($row->kind, ['chat','announcement'], true)) {
                    $s->chat($a, $t, $row->object_id);
                } else {
                    app(MobilePushTargets::class)->authorize($a, $t, $row->kind, (int) $row->object_id);
                }
                $result[] = ['id' => (int) $row->id, 'kind' => $row->kind, 'object_id' => (int) $row->object_id, 'read' => (bool) $row->read_at,
                    'title' => $row->kind === 'invoice' ? 'Eine neue Rechnung ist verfügbar' : ($row->kind === 'announcement' ? 'Neue Vereinsankündigung' : 'Neue Mitteilung'), 'created_at' => $row->created_at];
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                // Removed permissions never reveal historic content through the inbox.
            }
        }
        return $this->data($result);
    }

    public function preferences(Request $r)
    {
        $actor = app(MobileSessions::class)->authenticate($r);
        $language = app(MobileLanguages::class)->validateLanguage($r->input('language'));
        DB::connection('clubunio')->table('clubora.mobile_preferences')->updateOrInsert(['account_id' => $actor->id],
            ['language' => $language, 'updated_at' => now()->toIso8601String()]);
        return $this->data(app(MobileLanguages::class)->forAccount($actor));
    }

    public function chatPreferences(Request $r)
    {
        if ($r->isMethod('GET')) return $this->data(app(ChatPreferences::class)->get($this->actor($r), $this->tenant($r)));
        return $this->write($r, fn () => $this->data(app(ChatPreferences::class)->save($this->actor($r), $this->tenant($r), $r->all())));
    }

    public function reactionParticipants(Request $r)
    {
        return response()->json(app(ChatControls::class)->reactionParticipants($r, $this->actor($r), $this->tenant($r), (int)$r->route('message')));
    }

    public function reaction(Request $r)
    {
        $d = $r->validate(['revision' => 'required|integer|min:1', 'emoji' => 'present|nullable|string|max:16']);
        return $this->write($r, function () use ($r, $d) {
            $row = app(ChatControls::class)->react($this->actor($r), $this->tenant($r), (int) $r->route('message'), (int) $d['revision'], $d['emoji']);
            return $this->data(app(ChatService::class)->messageDto($this->actor($r), $this->tenant($r), $row));
        });
    }

    public function changes(Request $r)
    {
        $d = $r->validate(['after' => 'required|integer|min:0']);
        return response()->json(app(ChatControls::class)->changes($this->actor($r), $this->tenant($r), (int) $r->route('chat'), (int) $d['after']));
    }

    public function editMessage(Request $r)
    {
        $d = $r->validate(['revision' => 'required|integer|min:1', 'text' => 'required|string|max:4000']);
        return $this->write($r, function () use ($r, $d) {
            $row = app(ChatControls::class)->edit($this->actor($r), $this->tenant($r), (int) $r->route('message'), (int) $d['revision'], $d['text']);
            return $this->data(app(ChatService::class)->messageDto($this->actor($r), $this->tenant($r), $row));
        });
    }

    public function deleteMessage(Request $r)
    {
        $d = $r->validate(['revision' => 'required|integer|min:1']);
        return $this->write($r, function () use ($r, $d) {
            $row = app(ChatControls::class)->edit($this->actor($r), $this->tenant($r), (int) $r->route('message'), (int) $d['revision'], null);
            return $this->data(app(ChatService::class)->messageDto($this->actor($r), $this->tenant($r), $row));
        });
    }

    public function reportMessage(Request $r)
    {
        $d = $r->validate(['reason' => 'required|string|max:1000']);
        return $this->write($r, fn () => $this->data(app(ChatControls::class)->report($this->actor($r), $this->tenant($r), (int) $r->route('message'), $d['reason'])));
    }

    public function reports(Request $r)
    {
        return $this->data(app(ChatControls::class)->reports($this->actor($r), $this->tenant($r), (int) $r->route('chat')));
    }

    public function resolveReport(Request $r)
    {
        return $this->write($r, fn () => $this->data(app(ChatControls::class)->resolve($this->actor($r), $this->tenant($r), (int) $r->route('report'))));
    }

    public function announcementPreview(Request $r)
    {
        return $this->data(app(ChatControls::class)->preview($this->actor($r), $this->tenant($r)));
    }

    public function blocks(Request $r)
    {
        $s = app(ChatService::class); $t = $this->tenant($r);
        $ids = $s->table($t, 'chat_blocks')->where('account_id', $this->actor($r)->id)->pluck('other_account_id');
        return $this->data($t->accounts()->whereIn('clubora.accounts.id', $ids)->orderBy('clubora.accounts.id')->limit(100)
            ->get(['clubora.accounts.id', 'clubora.accounts.display_name as name']));
    }

    public function block(Request $r)
    {
        $d = $r->validate(['account_id' => 'required|integer|min:1', 'blocked' => 'required|boolean']);
        return $this->write($r, function () use ($r, $d) {
            $s = app(ChatService::class); $a = $this->actor($r); $t = $this->tenant($r);
            $query = $s->table($t, 'chat_blocks')->where('account_id', $a->id)->where('other_account_id', $d['account_id']);
            if ($d['blocked']) {
                $other = Account::findOrFail($d['account_id']);
                abort_unless((clone $query)->exists() || app(MobileAccess::class)->canContact($a, $other, $t), 404);
                $s->table($t, 'chat_blocks')->insertOrIgnore(['tenant_id' => $t->id, 'account_id' => $a->id, 'other_account_id' => $other->id, 'created_at' => now()->toIso8601String()]);
            } else { $query->delete(); }
            return $this->data(['blocked' => (bool) $d['blocked']]);
        });
    }

    public function inboxRead(Request $r)
    {
        return $this->write($r, function () use ($r) {
            $s = app(ChatService::class); $a = $this->actor($r); $t = $this->tenant($r);
            $q = $s->table($t, 'mobile_inbox')->where('account_id', $a->id)->where('id', $r->route('notice'));
            $row = (clone $q)->firstOrFail();
            if ($row->kind === 'invoice') { app(MobileAccess::class)->invoice($a, $t, $row->object_id); }
            elseif (in_array($row->kind, ['chat','announcement'], true)) { $s->chat($a, $t, (int) $row->object_id); }
            else { app(MobilePushTargets::class)->authorize($a, $t, $row->kind, (int) $row->object_id); }
            $q->whereNull('read_at')->update(['read_at' => now()->toIso8601String()]);
            return $this->data(['read' => true]);
        });
    }

    public function uploadAttachment(Request $r)
    {
        $d = $r->validate(['client_id' => 'required|uuid', 'file' => 'required|file|max:5120']);
        return $this->write($r, fn () => $this->data(app(ChatAttachments::class)->stage($this->actor($r), $this->tenant($r), (int) $r->route('chat'), $d['client_id'], $r->file('file')), 201));
    }

    public function scanAttachment(Request $r)
    {
        $s = app(ChatAttachments::class); $id = $r->route('attachment');
        $row = $s->owned($this->actor($r), $this->tenant($r), $id);
        if ($row->state !== 'quarantine') { return $this->data(['id' => $id, 'state' => $row->state]); }
        // Scanner I/O deliberately outside SQL/tenant locks. Fresh authorization follows.
        $verdict = $s->scanBytes($row);
        return $this->write($r, fn () => $this->data($s->finishScan($this->actor($r), $this->tenant($r), $id, $verdict)));
    }

    public function cancelAttachment(Request $r)
    {
        return $this->write($r, fn () => $this->data(app(ChatAttachments::class)->removeStaged(
            $this->actor($r), $this->tenant($r), $r->route('attachment'))));
    }

    public function downloadAttachment(Request $r)
    {
        return app(ChatAttachments::class)->download($this->actor($r), $this->tenant($r), $r->route('attachment'));
    }

    public function ai(Request $r)
    {
        return $this->data(app(MobileAiService::class)->execute($this->actor($r), $this->tenant($r), $r->all()));
    }
}
