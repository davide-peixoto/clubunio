<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Jobs\TriageSupportTicket;
use App\ClubUnio\Services\{LanguagePreferences, SupportAccess, ErpNextSupport};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class SupportCenterController
{
    public function __construct(private SupportAccess $access) {}

    public function __invoke(Request $request, ?int $club = null)
    {
        abort_unless(config('clubunio-support.enabled'), 404);
        $platform = $request->routeIs('clubunio.platform.support');
        $actor = $platform ? $request->user(PlatformOidcController::guard($request))
            : ($request->attributes->get('mobile.actor') ?? $request->user('clubunio') ?? $request->user('portal'));
        $staff = false;
        if ($platform || $club !== null) {
            abort_unless($actor, 401);
            if ($platform) {
                $this->access->platform($request, $actor);
            } else {
                $staff = $this->access->staff($this->access->role($request, $actor, Tenant::findOrFail($club)));
            }
        }
        $db = DB::connection('clubunio');
        $platformWeb = $platform && !$request->expectsJson();
        if ($request->query->has('addon')) {
            abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'),405);
            return app(\App\ClubUnio\Services\WebsiteAddonKnowledge::class)->download($request,$actor);
        }
        if ($request->isMethod('POST') && $request->input('operation') === 'help_library') {
            abort_unless($platformWeb, 403);
            return app(\App\ClubUnio\Services\HelpLibrary::class)->handle($request, $actor);
        }
        if ($request->isMethod('POST') && $request->input('operation') === 'club_knowledge') {
            abort_unless($platformWeb, 403);
            return app(\App\ClubUnio\Services\ClubKnowledge::class)->handle($request, $actor);
        }
        $clubWeb = !$platform && !$request->expectsJson();
        $tickets = fn () => $platform ? $db->table('clubora.support_tickets')->where('audience', 'platform')
            : $this->access->tickets($club, $actor->id, $staff);
        $locale = app(LanguagePreferences::class)->resolve($request->attributes->has('mobile.actor')?app()->getLocale():$actor?->preferred_locale, app()->getLocale());
        $assignees = fn () => $db->table($platform ? 'clubora.platform_admins as access' : 'clubora.tenant_accounts as access')
            ->join('clubora.accounts as account', 'account.id', '=', 'access.account_id')
            ->where('account.active', true)->where('account.api_only', false)
            ->when($platform, fn ($q) => $q->where('access.active', true), fn ($q) => $q
                ->where('access.tenant_id', $club)->whereIn('access.role', SupportAccess::STAFF_ROLES));
        $editableArticles = fn () => $db->table('clubora.support_articles')->where('tenant_id', $club)
            ->whereIn('audience', $platform ? ['public','platform'] : ['club','club_staff']);
        if ($request->isMethod('GET') && $request->filled('attachment')) {
            abort_unless($platform || $club !== null, 404);
            $download = $request->validate(['attachment' => 'required|uuid', 'ticket' => 'required|uuid']);
            abort_unless($tickets()->where('id', $download['ticket'])->exists(), 404);
            $file = $db->table('clubora.support_attachments as file')->join('clubora.support_posts as post', 'post.id', '=', 'file.post_id')
                ->where('file.id', $download['attachment'])->where('post.ticket_id', $download['ticket'])
                ->when(!$staff && !$platform, fn ($q) => $q->where('post.internal', false))->first(['file.*']);
            abort_unless($file, 404);
            $response = response(Crypt::decryptString($file->contents), 200, [
                'Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            ]);
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', $file->filename, 'attachment'));
            return $response;
        }
        if ($request->isMethod('POST') && $request->input('operation') === 'wiki_release') {
            abort_unless($platformWeb, 403);
            return app(\App\ClubUnio\Services\PlatformWiki::class)->release($request, $actor);
        }
        if ($request->isMethod('POST') && $request->input('operation') === 'wiki_draft') {
            abort_unless($platformWeb, 403);
            return app(\App\ClubUnio\Services\PlatformWiki::class)->save($request, $actor);
        }
        if ($request->isMethod('POST') && $request->input('operation') === 'erpnext_sync') {
            $erpnext = app(ErpNextSupport::class);
            abort_unless($platform && $erpnext->enabled(), 403);
            $fields = $request->validate(['ticket' => 'required|uuid', 'confirmed' => 'accepted']);
            $ok = $erpnext->sync($actor,$fields['ticket']);
            if ($request->expectsJson()) return response()->json(['data' => ['linked' => $ok]], $ok ? 200 : 502);
            return redirect()->route('clubunio.platform.support', $this->inboxFilters($request) + ['ticket' => $fields['ticket']])
                ->with('erpnext_result', $ok ? 'linked' : 'attention');
        }
        if ($request->isMethod('POST') && $request->input('operation') === 'suggest') {
            $input = $request->validate(['body'=>'required|string|max:160','surface'=>'nullable|string|in:web,app']);
            $preferred = $input['surface'] ?? ($request->attributes->has('mobile.actor') ? 'app' : 'web');
            $suggestions = app(\App\ClubUnio\Services\HelpSuggestions::class)->suggest($input['body'],$locale,$preferred);
            return response()->json(['data'=>compact('suggestions')])->header('Cache-Control','private, no-store');
        }
        if ($request->isMethod('POST') && $request->input('operation') === 'ask') {
            $input = $request->validate(['body' => 'required|string|max:500', 'previous_topic' => ['nullable','string',Rule::in(\App\ClubUnio\Services\SupportGuide::TOPICS)],
                'surface'=>'nullable|string|in:app,web',
                'previous_guide'=>['nullable','string','max:104','regex:/^(web|app):[a-z0-9_-]+$/D']]);
            $knowledgeAnswer = app(\App\ClubUnio\Services\ClubKnowledgeAnswer::class)->answer($input['body'],$club,$staff,$platform,$locale);
            if ($knowledgeAnswer !== null) return response()->json(['data'=>$knowledgeAnswer])->header('Cache-Control','private, no-store');
            $article = $this->access->findArticle($input['body'], $club, $staff, $platform, $locale);
            $preferred = $input['surface'] ?? ($request->attributes->has('mobile.actor') ? 'app' : 'web');
            $previous = $input['previous_guide'] ?? (isset($input['previous_topic']) ? $preferred.':'.$input['previous_topic'] : null);
            $answer = $article
                ? ['text' => $article->body, 'source' => null, 'article' => ['id' => $article->id, 'title' => $article->title], 'ai' => false]
                : app(\App\ClubUnio\Services\HelpSuggestions::class)->answer($input['body'],$locale,$preferred,$previous)
                    ?? app(\App\ClubUnio\Services\SupportGuide::class)->answer($input['body'], $locale, $input['previous_topic'] ?? null, $club ? Tenant::findOrFail($club) : null, $actor);
            if (isset($answer['guide'])) {
                $answer = app(\App\ClubUnio\Services\SupportGuide::class)->libraryAnswer($answer,$locale,
                    $club ? Tenant::findOrFail($club) : null,$actor);
            }
            return response()->json(['data' => $answer])->header('Cache-Control', 'private, no-store');
        }
        if ($request->isMethod('POST')) {
            abort_unless($platform || $club !== null, 403);
            $d = $request->validate(['operation' => 'required|in:create,reply,platform_reply,escalate,close,article,assign',
                'ticket' => 'nullable|uuid', 'subject' => 'nullable|string|max:160', 'body' => 'nullable|string|max:10000',
                'internal' => 'nullable|boolean', 'audience' => 'nullable|in:public,club,club_staff,platform',
                'locale' => 'nullable|in:de,en', 'article_id' => 'nullable|integer|min:1', 'published' => 'nullable|boolean',
                'assignee_id' => 'nullable|integer|min:1', 'attachment' => 'nullable|file|max:4096|mimetypes:image/png,image/jpeg,application/pdf',
                'video_url' => 'nullable|string|max:2048|url:https', 'share' => 'nullable|array|max:5', 'share.*' => 'uuid|distinct',
                'diagnostics'=>'nullable|array']);
            abort_if(isset($d['diagnostics']) && ($d['operation']!=='create'||!$request->attributes->has('mobile.actor')||$club===null),422);
            if(isset($d['diagnostics'])) $d['diagnostics']=app(\App\ClubUnio\Services\SupportDiagnostics::class)->encode($d['diagnostics'],$actor,(int)$club);
            abort_if(!empty($d['share']) && $d['operation'] !== 'escalate', 422);
            abort_if(isset($d['attachment']) && !in_array($d['operation'], ['create','reply','platform_reply'], true), 422);
            $erpTicket = null;
            $id = $db->transaction(function () use ($db, $tickets, $d, $club, $platform, $staff, $actor, $assignees, $editableArticles, $locale, &$erpTicket) {
                $body = trim($d['body'] ?? '');
                $title = trim($d['subject'] ?? '');
                $operation = $d['operation'];
                if ($operation === 'article') {
                    abort_unless($platform || $staff, 403);
                    abort_unless($title !== '' && $body !== '' && isset($d['locale'], $d['audience']), 422);
                    abort_unless(in_array($d['audience'], $platform ? ['public','platform'] : ['club','club_staff'], true), 403);
                    $values = ['tenant_id' => $club, 'title' => $title, 'body' => $body, 'video_url' => $d['video_url'] ?? null,
                        'audience' => $d['audience'], 'locale' => $d['locale'], 'published' => $d['published'] ?? true];
                    if (isset($d['article_id'])) {
                        $article = $editableArticles()->where('id', $d['article_id']);
                        abort_unless((clone $article)->lockForUpdate()->first(), 404);
                        $article->update($values);
                    } else {
                        $db->table('clubora.support_articles')->insert($values);
                    }
                    return null;
                }
                if ($operation === 'create') {
                    abort_unless(!$platform && $title !== '' && $body !== '', 422);
                    $id = (string) Str::uuid();
                    $db->table('clubora.support_tickets')->insert(['id' => $id, 'tenant_id' => $club, 'requester_id' => $actor->id,
                        'audience' => 'club', 'subject' => $title]);
                } else {
                    $ticket = $tickets()->where('id', $d['ticket'] ?? null)->lockForUpdate()->first();
                    abort_unless($ticket, 404);
                    $id = $ticket->id;
                    if ($operation === 'close') {
                        abort_unless($staff || $platform, 403);
                        abort_if($platform && app(ErpNextSupport::class)->linked($id),409,trans('owner_erpnext.status_in_erp'));
                        $tickets()->where('id', $id)->update(['status' => 'closed']);
                        return $id;
                    }
                    abort_if($ticket->status === 'closed', 409);
                    if ($operation === 'platform_reply') {
                        abort_unless($staff && !$platform,403);
                        $ownerTicket=$db->table('clubora.support_tickets')->where('tenant_id',$club)->where('audience','platform')
                            ->where('source_id',$ticket->id)->lockForUpdate()->first();
                        abort_unless($ownerTicket && $ownerTicket->status!=='closed',409,trans('owner_erpnext.closed'));
                        $id=$ownerTicket->id;$erpTicket=$id;
                    }
                    if ($operation === 'assign') {
                        abort_unless($staff || $platform, 403);
                        $assignee = $d['assignee_id'] ?? null;
                        abort_if($assignee && !$assignees()->where('account.id', $assignee)->sharedLock()->first(['account.id']), 422);
                        $tickets()->where('id', $id)->update(['assignee_id' => $assignee]);
                        return $id;
                    }
                    if ($operation === 'escalate') {
                        abort_unless($staff && !$platform, 403);
                        abort_unless($title !== '' && $body !== '', 422);
                        abort_if($db->table('clubora.support_tickets')->where('source_id', $id)->exists(), 409);
                        $id = (string) Str::uuid();
                        $db->table('clubora.support_tickets')->insert(['id' => $id, 'tenant_id' => $club, 'requester_id' => $actor->id,
                            'audience' => 'platform', 'source_id' => $ticket->id, 'subject' => $title,
                            'assignee_id' => app(\App\ClubUnio\Services\SupportPilotAssignment::class)->defaultEditor($club)]);
                        $erpTicket=$id;
                    }
                }
                abort_unless($body !== '', 422);
                $internal = (bool) ($d['internal'] ?? false);
                abort_if($internal && (!$staff && !$platform || $operation !== 'reply'), 403);
                $post = $db->table('clubora.support_posts')->insertGetId(['ticket_id' => $id, 'author_id' => $actor->id, 'body' => $body, 'internal' => $internal]);
                if ($operation === 'escalate' && !empty($d['share'])) {
                    $files = $db->table('clubora.support_attachments as file')
                        ->join('clubora.support_posts as source', 'source.id', '=', 'file.post_id')
                        ->where('source.ticket_id', $ticket->id)->where('source.internal', false)
                        ->whereIn('file.id', $d['share'])->get(['file.filename','file.mime','file.contents']);
                    abort_unless($files->count() === count($d['share']), 422);
                    foreach ($files as $file) {
                        $db->table('clubora.support_attachments')->insert((array) $file + ['id' => (string) Str::uuid(), 'post_id' => $post]);
                    }
                }
                if(isset($d['diagnostics'])) {
                    $db->table('clubora.support_attachments')->insert(['id'=>(string)Str::uuid(),'post_id'=>$post,
                        'filename'=>'clubunio-support.json','mime'=>'application/json','contents'=>Crypt::encryptString($d['diagnostics'])]);
                }
                if ($upload = $d['attachment'] ?? null) {
                    $filename = Str::limit(trim(preg_replace('~[\\\\/\x00-\x1f\x7f]~', '_', $upload->getClientOriginalName())), 180, '');
                    $db->table('clubora.support_attachments')->insert(['id' => (string) Str::uuid(), 'post_id' => $post,
                        'filename' => $filename ?: 'attachment', 'mime' => $upload->getMimeType(), 'contents' => Crypt::encryptString($upload->get())]);
                }
                if ($operation === 'reply' && !$internal && !$platform && (int) $ticket->requester_id !== (int) $actor->id) {
                    $recipient = $db->table('clubora.tenant_accounts as membership')->join('clubora.accounts as account', 'account.id', '=', 'membership.account_id')
                        ->where('membership.tenant_id', $club)->where('account.id', $ticket->requester_id)
                        ->where('account.active', true)->where('account.api_only', false)->sharedLock()->first(['account.id','account.preferred_locale']);
                    if ($recipient) {
                        $language = app(LanguagePreferences::class)->resolve($recipient->preferred_locale, config('app.fallback_locale'));
                        $db->table('clubora.notifications')->insert(['tenant_id' => $club, 'account_id' => $recipient->id,
                            'title' => trans('support.notice_title', [], $language), 'body' => trans('support.notice_body', [], $language),
                            'object_type' => 'support', 'object_id' => $post]);
                    }
                }
                if (in_array($operation, ['create','escalate'], true)) {
                    TriageSupportTicket::enqueue($id, $club, $operation === 'create' ? 'club' : 'platform', $locale);
                }
                return in_array($operation,['escalate','platform_reply'],true) ? $ticket->id : $id;
            });
            if ($platform && $id && $d['operation']==='reply') $erpTicket=$id;
            if ($erpTicket) {
                try {app(ErpNextSupport::class)->queue($erpTicket);}
                catch (\Throwable) {
                    // The local message has committed: never report its acceptance as failed.
                    if ($db->getSchemaBuilder()->hasTable('clubora.support_erpnext_links'))
                        $db->table('clubora.support_erpnext_links')->where('ticket_id',$erpTicket)->update(['status'=>'attention','updated_at'=>now()]);
                }
            }
            if ($platformWeb) {
                return redirect()->route('clubunio.platform.support', $id
                    ? $this->inboxFilters($request) + ['ticket' => $id] : ['tab' => 'knowledge']);
            }
            return $request->expectsJson() ? response()->json(['data' => ['id' => $id]], 201)
                : redirect()->to($request->url().'?'.http_build_query(($id
                    ? ['tab' => 'tickets', 'ticket' => $id] : ['tab' => 'editorial'])
                    + array_filter(['embed' => $request->query('embed') === '1' ? '1' : null,
                        'surface' => in_array($request->query('surface'), ['web','app'], true) ? $request->query('surface') : null])));
        }
        $d = $request->validate(['ticket' => 'nullable|uuid', 'q' => 'nullable|string|max:120', 'surface' => 'nullable|in:app,web']
            + (!$request->expectsJson() ? ['tab' => $platformWeb
                ? 'nullable|in:tickets,knowledge,assistant,dashboard' : 'nullable|in:tickets,knowledge,assistant,create,editorial'] : []));
        $tab = !$request->expectsJson() ? ($d['tab'] ?? ($club !== null || $platform ? 'tickets' : 'knowledge')) : null;
        if ($clubWeb) {
            abort_if($club === null && in_array($tab, ['tickets', 'create', 'editorial'], true), 404);
            abort_if($tab === 'editorial' && !$staff, 403);
        }
        $filters = $tab === 'tickets' ? $this->inboxFilters($request) : [];
        $articles = $request->expectsJson() || $tab === 'knowledge'
            ? $this->access->articles($club, $staff, $platform, $locale)
                ->when(filled($d['q'] ?? null), fn ($q) => $q->where(fn($match)=>$match->whereLike('title', '%'.$d['q'].'%')->orWhereLike('body', '%'.$d['q'].'%')))
                ->orderBy('title')->limit(40)->get(['id','title','body','video_url'])
            : collect();
        if ($clubWeb && $club !== null && $staff && $tab === 'knowledge') {
            $wiki = app(\App\ClubUnio\Services\SupportWikiReleases::class)->visible($club,$locale,$d['q'] ?? null);
            if ($wiki) $articles->prepend((object)['id'=>'wiki-'.$locale,'title'=>$wiki->title,'body'=>$wiki->body,'video_url'=>null]);
        }
        if ($club !== null && $staff && !$platform && ($tab === 'knowledge' || $request->expectsJson())) {
            $guides = app(\App\ClubUnio\Services\ClubKnowledge::class)->published($club,$locale);
            foreach ($guides->reverse() as $guide) {
                if (filled($d['q'] ?? null) && mb_stripos($guide->category.' '.$guide->title.' '.$guide->body,$d['q']) === false) continue;
                $articles->prepend((object)['id'=>'kb-'.$guide->id,'title'=>$guide->category.' · '.$guide->title,
                    'body'=>$guide->body,'video_url'=>null]);
            }
        }
        $surface = $d['surface'] ?? ($request->attributes->has('mobile.actor') ? 'app' : 'web');
        $faq = $request->expectsJson() || $tab === 'knowledge'
            ? app(\App\ClubUnio\Services\SupportKnowledge::class)->articles($locale, $surface, $d['q'] ?? null) : [];
        $rows = collect();
        $posts = collect();
        $updates = collect();
        $selected = null;
        if ($tab === 'tickets' || ($request->expectsJson() && ($platform || $club !== null))) {
            $rows = $platformWeb
                ? $this->platformTickets($tickets(), $filters)
                : ($clubWeb
                    ? $tickets()->when(isset($filters['q']), fn ($q) => $q->whereLike('subject', '%'.$filters['q'].'%'))
                        ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
                        ->orderByDesc('created_at')->orderByDesc('id')
                        ->simplePaginate(20, ['id','subject','status','created_at'])->appends($filters + ['tab' => 'tickets',
                            'surface' => $surface, 'embed' => $request->query('embed') === '1' ? '1' : null])
                    : $tickets()->latest()->limit(50)->get(['id','subject','status','created_at']));
            if (isset($d['ticket'])) {
                $selected = $tickets()->where('id', $d['ticket'])->first($staff || $platform ? ['id','subject','status','assignee_id'] : ['id','subject','status']);
                abort_unless($selected, 404);
                $posts = $db->table('clubora.support_posts')->where('ticket_id', $selected->id)
                    ->when(!$staff && !$platform, fn ($q) => $q->where('internal', false))->orderBy('id')->limit(200)
                    ->get(['id','body','internal','created_at']);
                $files = $db->table('clubora.support_attachments')->whereIn('post_id', $posts->pluck('id'))
                    ->get(['id','post_id','filename','mime'])->groupBy('post_id');
                foreach ($posts as $post) $post->attachments = $files->get($post->id, collect());
                if ($platform) $posts=$posts->concat(app(ErpNextSupport::class)->replies($selected->id))->sortBy('created_at')->values();
                if ($platformWeb) {
                    $selected->club_name = $db->table('clubora.support_tickets as ticket')
                        ->join('clubora.tenants as tenant', 'tenant.id', '=', 'ticket.tenant_id')
                        ->where('ticket.id', $selected->id)->value('tenant.name');
                }
                if ($staff && !$platform) {
                    $escalation = $db->table('clubora.support_tickets')->where('tenant_id', $club)->where('audience', 'platform')
                        ->where('source_id', $selected->id)->first(['id','status']);
                    if ($escalation) {
                        $updates = $db->table('clubora.support_posts')->where('ticket_id', $escalation->id)
                            ->where('internal', false)->orderBy('id')->limit(200)->get(['body','created_at'])
                            ->concat(app(ErpNextSupport::class)->replies($escalation->id))->sortBy('created_at')->values();
                        $selected->platform_support_open=$escalation->status!=='closed';
                    }
                }
            }
        }
        $data = compact('articles','rows','posts','selected','staff','platform','club','updates','faq','surface');
        if ($request->expectsJson() && $surface === 'app') {
            $data['module_help'] = app(\App\ClubUnio\Services\SupportModuleContext::class)->appIndex($faq);
        }
        $data['diagnosticsAvailable'] = $club !== null && !$platform;
        if ($clubWeb) $data += compact('tab', 'filters');
        if ($staff || $platform) {
            $data['triage'] = $selected && config('clubunio-support.triage_enabled')
                ? $db->table('clubora.support_triage')->where('ticket_id', $selected->id)->first(['topic','draft','provider_generated']) : null;
            if ($request->expectsJson() || $tab === 'tickets') {
                $data['assignees'] = $assignees()->orderBy('account.display_name')->get(['account.id','account.display_name']);
            }
            if ($request->expectsJson() || $platformWeb && $tab === 'knowledge' || $clubWeb && $tab === 'editorial') {
                $data['editableArticles'] = $editableArticles()->orderBy('title')->limit(100)->get();
            }
        }
        if ($platform && $selected && !$request->expectsJson()) {
            $service=app(ErpNextSupport::class);
            $data['erpnext'] = $service->enabled() ? $service->detail($selected->id) : ['enabled'=>false,'customer_ready'=>false,'status'=>null,'url'=>null];
            $data['erpnextLinked']=$service->linked($selected->id);
        }
        $view = $platformWeb ? 'clubunio.support.platform-center' : 'clubunio.support.center';
        if (!$request->expectsJson() && $tab === 'knowledge' && $surface === 'web') {
            $addons = app(\App\ClubUnio\Services\WebsiteAddonKnowledge::class);
            if ($addons->allowed($request,$actor)) {
                $data['websiteAddons'] = $addons->articles($locale,$d['q'] ?? null);
            }
        }
        if ($platformWeb) $data += compact('actor', 'tab', 'filters');
        if ($platformWeb && $tab === 'knowledge') {
            $data['clubKnowledge'] = app(\App\ClubUnio\Services\ClubKnowledge::class)->workspace($request,$actor,$locale);
            $data['helpLibrary'] = app(\App\ClubUnio\Services\HelpLibrary::class)->workspace($request,$actor,$locale);
        }
        if ($platformWeb && $tab === 'dashboard') {
            $data['metrics'] = app(\App\ClubUnio\Services\PlatformSupportMetrics::class)->dashboard();
        }
        if ($platformWeb && $tab === 'knowledge') {
            $data['wikiLocale'] = $request->validate(['wiki_locale'=>'sometimes|string|in:de,en'])['wiki_locale'] ?? $locale;
            $data['wikiDrafts'] = app(\App\ClubUnio\Services\PlatformWiki::class)->read($request, $actor, $data['wikiLocale']);
            $data['wikiEditor'] = $request->attributes->get('wiki_editor', false);
            if ($data['wikiEditor']) {
                $data['wikiReleases'] = app(\App\ClubUnio\Services\SupportWikiReleases::class)->listing($data['wikiLocale']);
            }
        }
        return ($request->expectsJson() ? response()->json(['data' => $data]) : response()->view($view, $data))
            ->header('Cache-Control', 'private, no-store');
    }

    private function inboxFilters(Request $request): array
    {
        return array_filter(\Illuminate\Support\Facades\Validator::make($request->query(), [
            'q' => 'nullable|string|max:120', 'status' => 'nullable|in:open,waiting,closed',
            'assignee' => ['nullable', 'regex:/^(?:unassigned|[1-9][0-9]{0,17})$/D'], 'page' => 'nullable|integer|min:1|max:10000',
        ])->validate(), fn ($value) => filled($value));
    }

    private function platformTickets(\Illuminate\Database\Query\Builder $tickets, array $filters)
    {
        return $tickets
            ->join('clubora.tenants as tenant', 'tenant.id', '=', 'support_tickets.tenant_id')
            ->leftJoin('clubora.accounts as assignee', 'assignee.id', '=', 'support_tickets.assignee_id')
            ->when(isset($filters['q']), fn ($q) => $q->where(fn ($match) => $match
                ->whereLike('support_tickets.subject', '%'.$filters['q'].'%')->orWhereLike('tenant.name', '%'.$filters['q'].'%')))
            ->when(isset($filters['status']), fn ($q) => $q->where('support_tickets.status', $filters['status']))
            ->when(isset($filters['assignee']), fn ($q) => $filters['assignee'] === 'unassigned'
                ? $q->whereNull('support_tickets.assignee_id') : $q->where('support_tickets.assignee_id', $filters['assignee']))
            ->orderByDesc('support_tickets.created_at')->orderByDesc('support_tickets.id')
            ->simplePaginate(20, ['support_tickets.id', 'support_tickets.subject', 'support_tickets.status',
                'support_tickets.created_at', 'tenant.name as club_name', 'assignee.display_name as assignee_name'])
            ->appends(\Illuminate\Support\Arr::except($filters, ['page']));
    }
}
