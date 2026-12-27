<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ClubKnowledge
{
    private const ARTICLES = 'clubora.club_knowledge_articles';
    private const CATEGORIES = 'clubora.club_knowledge_categories';
    private const TARGETS = [
        'clubunio-platform-dev'=>[4,'sv-sissach','https://dev.clubunio.ch'],
        'clubunio-platform-stage'=>[3,'sv-sissach-refresh','https://stage.clubunio.com'],
        'clubunio-platform-prod'=>[12,'sv-sissach','https://app.clubunio.com'],
    ];

    private function target(): ?array
    {
        $cfg = config('clubunio-platform-oidc');
        $target = self::TARGETS[$cfg['client'] ?? ''] ?? null;
        if (!$target || ($cfg['origin'] ?? null) !== $target[2]) return null;
        $db = DB::connection('clubunio');
        return $db->getSchemaBuilder()->hasTable(self::ARTICLES)
            && $db->table('clubora.tenants')->where(['id'=>$target[0],'slug'=>$target[1],'name'=>'SV Sissach'])->exists()
            ? $target : null;
    }

    private function operator(Request $request, Account $actor): ?int
    {
        $target = $this->target();
        $cfg = config('clubunio-platform-oidc');
        $proof = $request->hasSession() ? $request->session()->get('platform.oidc.assurance') : null;
        if (!$target || !$request->routeIs('clubunio.platform.support') || $request->expectsJson()
            || !$request->isSecure() || $request->getSchemeAndHttpHost() !== $target[2]
            || !PlatformOidcController::required() || !($cfg['enabled'] ?? false)
            || ($cfg['issuer'] ?? '') !== 'https://auth.clubunio.com/realms/clubunio'
            || !$request->user('platform')?->is($actor) || !is_array($proof)
            || (int)$request->session()->get('platform.oidc.expires') <= time()
            || ($proof['level'] ?? null) !== KeycloakWebAssurance::level(true)
            || !KeycloakWebAssurance::acceptsSession($actor,$proof,true)
            || count(array_keys($cfg['subjects'] ?? [],(int)$actor->id,true)) !== 1) return null;
        app(SupportAccess::class)->platform($request,$actor);
        return $target[0];
    }

    private function rows(int $tenant, string $language)
    {
        return DB::connection('clubunio')->table(self::ARTICLES.' as a')
            ->join(self::CATEGORIES.' as c','a.category_id','=','c.id')
            ->where('a.tenant_id',$tenant)->where('c.tenant_id',$tenant)
            ->where('a.locale',$language)->where('c.locale',$language)
            ->select(['a.id','a.tenant_id','a.locale','a.revision','a.title','a.body','a.category_id','c.name as category'])
            ->orderBy('c.name')->orderBy('a.title')->orderByDesc('a.revision');
    }

    public function published(int $club, string $locale): Collection
    {
        if (!in_array($locale,['de','en'],true) || ($this->target()[0] ?? null) !== $club) return collect();
        return $this->rows($club,$locale)->where('a.state','published')->get();
    }

    public function workspace(Request $request, Account $actor, string $locale): ?array
    {
        $tenant = $this->operator($request,$actor);
        if (!$tenant) return null;
        $language = $request->validate(['kb_lang'=>'sometimes|string|in:de,en'])['kb_lang'] ?? $locale;
        $categories = DB::connection('clubunio')->table(self::CATEGORIES)
            ->where(['tenant_id'=>$tenant,'locale'=>$language])->orderBy('name')->get();
        $entries = $this->rows($tenant,$language)->addSelect(['a.state','a.author_id','a.reviewer_id'])
            ->where('a.state','<>','withdrawn')->get();
        $clubName = DB::connection('clubunio')->table('clubora.tenants')->where('id',$tenant)->value('name');
        return compact('categories','entries','language','clubName');
    }

    public function handle(Request $request, Account $actor)
    {
        $tenant = $this->operator($request,$actor);
        abort_unless($tenant && $request->isMethod('POST'),403);
        $fields = $request->validate([
            'kb_lang'=>'required|string|in:de,en','step'=>'required|string|in:category,write,submit,approve,publish,withdraw',
            'category'=>'required_if:step,category|string|max:80',
            'category_id'=>'required_if:step,write|uuid','title'=>'required_if:step,write|string|max:160',
            'body'=>'required_if:step,write|string|max:10000',
            'entry'=>'required_unless:step,category,write|uuid','revision'=>'required_with:entry|integer|min:1',
        ]);
        $db = DB::connection('clubunio');
        $lang = $fields['kb_lang'];
        $who = (int)$actor->id;
        $step = $fields['step'];
        $db->transaction(function() use ($db,$tenant,$lang,$who,$step,$fields) {
            $db->table('clubora.tenants')->where('id',$tenant)->lockForUpdate()->first();
            $scope = ['tenant_id'=>$tenant,'locale'=>$lang];
            $categories = $db->table(self::CATEGORIES)->where($scope);
            $articles = $db->table(self::ARTICLES)->where($scope);
            $id = $fields['entry'] ?? (string)Str::uuid();
            $revision = (int)($fields['revision'] ?? 0);
            $query = (clone $articles)->where(['id'=>$id,'revision'=>$revision]);
            $current = isset($fields['entry']) ? (clone $query)->lockForUpdate()->first() : null;
            abort_if(isset($fields['entry']) && !$current,404);
            if ($step === 'category') {
                abort_if($categories->where('name',$fields['category'])->exists(),409,trans('club_knowledge.duplicate'));
                $db->table(self::CATEGORIES)->insert($scope+['id'=>$id,'name'=>$fields['category'],'created_by'=>$who]);
            } elseif ($step === 'write') {
                abort_unless($categories->where('id',$fields['category_id'])->exists(),422);
                if ($current) {
                    abort_unless(in_array($current->state,['draft','published'],true),409);
                    if ($current->state === 'draft') {
                        abort_unless((int)$current->author_id === $who,403);
                        $query->update(['state'=>'withdrawn','updated_at'=>now()]);
                    }
                    $versions = (clone $articles)->where('id',$id);
                    abort_if((clone $versions)->whereIn('state',['draft','pending','approved'])->exists(),409);
                    $revision = (int)$versions->max('revision');
                } else $revision = 0;
                $revision++;
                $db->table(self::ARTICLES)->insert($scope+['id'=>$id,'revision'=>$revision,'author_id'=>$who,
                    'state'=>'draft','title'=>$fields['title'],'body'=>$fields['body'],'category_id'=>$fields['category_id']]);
            } else {
                $change = ['updated_at'=>now()];
                if ($step === 'submit') {
                    abort_unless($current->state === 'draft' && (int)$current->author_id === $who,403);
                    $change['state'] = 'pending';
                } elseif ($step === 'approve') {
                    abort_unless($current->state === 'pending' && (int)$current->author_id !== $who,403);
                    $change += ['state'=>'approved','reviewer_id'=>$who];
                } elseif ($step === 'publish') {
                    abort_unless($current->state === 'approved' && (int)$current->reviewer_id === $who
                        && (int)$current->author_id !== $who,403);
                    (clone $articles)->where(['id'=>$id,'state'=>'published'])->update(['state'=>'withdrawn','updated_at'=>now()]);
                    $change['state'] = 'published';
                } else {
                    abort_if($current->state === 'withdrawn',409);
                    $change['state'] = 'withdrawn';
                }
                $query->update($change);
            }
            $db->table('clubora.platform_changes')->insert(['tenant_id'=>$tenant,'actor_id'=>$who,'action'=>'knowledge.'.$step,
                'details'=>json_encode(compact('id','revision','lang'),JSON_THROW_ON_ERROR)]);
        });
        return redirect()->route('clubunio.platform.support',['tab'=>'knowledge','kb_lang'=>$lang])->with('kb_updated',true);
    }
}
