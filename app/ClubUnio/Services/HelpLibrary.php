<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Http\PlatformOidcController;
use App\ClubUnio\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class HelpLibrary
{
    private const TABLE = 'clubora.help_library';
    private const ORIGINS = [
        'clubunio-platform-dev'=>'https://dev.clubunio.ch',
        'clubunio-platform-stage'=>'https://stage.clubunio.com',
        'clubunio-platform-prod'=>'https://app.clubunio.com',
    ];

    private function installed(): bool
    {
        if (app()->environment('testing') && config('database.connections.clubunio.driver') !== 'sqlite') return false;
        return DB::connection('clubunio')->getSchemaBuilder()->hasTable(self::TABLE);
    }

    private function guides(string $locale, string $surface)
    {
        return DB::connection('clubunio')->table(self::TABLE)->where(compact('locale','surface'));
    }

    /** Null means an installation predating the migration. An empty catalogue is authoritative. */
    public function published(string $locale, string $surface, ?string $key = null): ?array
    {
        if (!$this->installed()) return null;
        return $this->guides($locale,$surface)->where('state','published')
            ->when($key !== null,fn($q)=>$q->where('guide_key',$key))->orderBy('position')
            ->pluck('payload','guide_key')->map(fn($json)=>json_decode($json,true,flags:JSON_THROW_ON_ERROR))->all();
    }

    private function permitted(Request $request, Account $actor): bool
    {
        $cfg = config('clubunio-platform-oidc');
        $origin = self::ORIGINS[$cfg['client'] ?? ''] ?? null;
        $proof = $request->hasSession() ? $request->session()->get('platform.oidc.assurance') : null;
        if (!$origin || ($cfg['origin'] ?? '') !== $origin || !$request->routeIs('clubunio.platform.support')
            || $request->expectsJson() || !$request->isSecure() || $request->getSchemeAndHttpHost() !== $origin
            || !PlatformOidcController::required() || !($cfg['enabled'] ?? false)
            || ($cfg['issuer'] ?? '') !== 'https://auth.clubunio.com/realms/clubunio'
            || !$request->user('platform')?->is($actor) || !is_array($proof)
            || (int)$request->session()->get('platform.oidc.expires') <= time()
            || ($proof['level'] ?? null) !== KeycloakWebAssurance::level(true)
            || !KeycloakWebAssurance::acceptsSession($actor,$proof,true)
            || count(array_keys($cfg['subjects'] ?? [],(int)$actor->id,true)) !== 1) return false;
        app(SupportAccess::class)->platform($request,$actor);
        return $this->installed();
    }

    public function workspace(Request $request, Account $actor, string $locale): array
    {
        if (!$this->permitted($request,$actor)) return [];
        $data = $request->validate(['library_lang'=>'sometimes|in:de,en','library_surface'=>'sometimes|in:web,app',
            'guide_key'=>'sometimes|string|max:100']);
        return $this->editor($data['library_lang'] ?? $locale,$data['library_surface'] ?? 'web',$data['guide_key'] ?? null);
    }

    private function current($query)
    {
        return (clone $query)->orderByRaw("CASE WHEN state IN ('draft','pending','approved') THEN 0 WHEN state='published' THEN 1 ELSE 2 END")
            ->orderByDesc('revision')->first();
    }

    public function editor(string $locale, string $surface, ?string $key): array
    {
        $query = $this->guides($locale,$surface);
        $choices = (clone $query)->orderBy('position')->orderByDesc('revision')
            ->get(['guide_key','state','payload'])->groupBy('guide_key')->map(function ($rows) {
                $row = $rows->first(fn($r)=>$r->state !== 'withdrawn') ?? $rows->first();
                return [json_decode($row->payload,true,flags:JSON_THROW_ON_ERROR)['title'],$row->state];
            });
        $key ??= $choices->keys()->first();
        if (!$key) return [];
        $query->where('guide_key',$key);
        $entry = $this->current($query);
        abort_unless($entry,404);
        $version = json_decode($entry->payload,true,flags:JSON_THROW_ON_ERROR);
        $live = (clone $query)->where('state','published')->first();
        $online = $live ? json_decode($live->payload,true,flags:JSON_THROW_ON_ERROR) : null;
        $history = $query->orderByDesc('revision')->limit(15)->get(['revision','state','updated_at']);
        return compact('locale','surface','key','choices','entry','version','live','online','history');
    }

    public function handle(Request $request, Account $actor)
    {
        abort_unless($this->permitted($request,$actor),403);
        $d = $request->validate(['library_lang'=>'required|in:de,en','library_surface'=>'required|in:web,app',
            'guide_key'=>'required|string|max:100','revision'=>'required|integer|min:1',
            'step'=>'required|in:save,submit,approve,publish,withdraw']);
        $identity = ['locale'=>$d['library_lang'],'surface'=>$d['library_surface'],'guide_key'=>$d['guide_key']];
        $db = DB::connection('clubunio');
        $id = (int)$actor->id;
        $db->transaction(function () use ($db,$identity,$d,$request,$id) {
            $query = $db->table(self::TABLE)->where($identity);
            abort_unless((clone $query)->where('revision',1)->lockForUpdate()->first(),404);
            $entry = $this->current($query);
            $step = $d['step'];
            if ($step === 'withdraw') $entry = (clone $query)->where('revision',$d['revision'])->first();
            abort_unless($entry && (int)$entry->revision === (int)$d['revision'],409);
            $row = (clone $query)->where('revision',$entry->revision);
            $own = (int)$entry->author_id === $id;
            if ($step === 'submit') {
                abort_unless($entry->state === 'draft',409);
                abort_unless($own,403);
            }
            if ($step === 'save' || ($step === 'submit' && $request->has('title'))) {
                abort_unless(in_array($entry->state,['draft','published','withdrawn'],true),409);
                abort_if($entry->state === 'draft' && !$own,403);
                $content = $request->validate(['title'=>'required|string|max:240','intro'=>'required|string|max:4000',
                    'steps'=>'required|array|list|min:3|max:6','steps.*'=>'required|array:title,body',
                    'steps.*.title'=>'required|string|max:240','steps.*.body'=>'required|string|max:4000',
                    'notes'=>'nullable|string|max:6000']);
                $content['notes'] = preg_split('/\R+/u',$content['notes'] ?? '',-1,PREG_SPLIT_NO_EMPTY);
                if ($step === 'submit' && $content == json_decode($entry->payload,true,flags:JSON_THROW_ON_ERROR)) {
                    $row->update(['state'=>'pending','updated_at'=>now()]);
                    return;
                }
                if ($entry->state === 'draft') $row->update(['state'=>'withdrawn','updated_at'=>now()]);
                $query->insert($identity + ['revision'=>1+$query->max('revision'),'position'=>$entry->position,
                    'state'=>$step === 'submit' ? 'pending' : 'draft','author_id'=>$id,'payload'=>json_encode($content,JSON_THROW_ON_ERROR)]);
                return;
            }
            $changes = ['updated_at'=>now()];
            switch ($step) {
                case 'submit':
                    $changes['state'] = 'pending';
                    break;
                case 'approve':
                    abort_unless($entry->state === 'pending',409);
                    abort_if($own,403);
                    $changes += ['state'=>'approved','reviewer_id'=>$id];
                    break;
                case 'publish':
                    abort_unless($entry->state === 'approved',409);
                    abort_if($own || (int)$entry->reviewer_id !== $id,403);
                    $query->where('state','published')->update(['state'=>'withdrawn','updated_at'=>now()]);
                    $changes['state'] = 'published';
                    break;
                case 'withdraw':
                    abort_if($entry->state === 'withdrawn',409);
                    $changes['state'] = 'withdrawn';
                    break;
            }
            $row->update($changes);
        });
        return redirect()->route('clubunio.platform.support',['tab'=>'knowledge']+
            array_intersect_key($d,array_flip(['library_lang','library_surface','guide_key'])))->withFragment('library')->with('library_updated',true);
    }
}
