<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Facades\DB;

final class SupportWikiReleases
{
    private const TABLE = 'clubora.support_wiki_releases';

    private function ready(): bool
    {
        return in_array(config('clubunio-platform-oidc.client'), ['clubunio-platform-dev','clubunio-platform-stage'], true)
            && DB::connection('clubunio')->getSchemaBuilder()->hasTable(self::TABLE);
    }

    private function clubs()
    {
        $client = app(OwnerErpNextClient::class);
        if (!$this->ready() || !$client->enabled()) return collect();
        return DB::connection('clubunio')->table('clubora.platform_erpnext_customers as c')
            ->join('clubora.tenants as t','c.tenant_id','=','t.id')
            ->where('c.origin',$client->origin())->where('c.status','linked')
            ->orderBy('t.name')->get(['t.id','t.name','c.reference'])
            ->filter(fn($c)=>$c->reference === $client->reference('tenant',$c->id))->keyBy('id');
    }

    public function listing(string $locale): array
    {
        $clubs = $this->clubs();
        if ($clubs->isEmpty()) return [];
        $rows = DB::connection('clubunio')->table(self::TABLE)->whereIn('tenant_id',$clubs->keys())
            ->where('locale',$locale)->where('state','<>','withdrawn')->get();
        return $clubs->map(fn($club)=>['name'=>$club->name, 'rows'=>$rows->where('tenant_id',$club->id)])->all();
    }

    public function visible(int $club, string $locale, ?string $search): ?object
    {
        if (!$this->clubs()->has($club)) return null;
        return DB::connection('clubunio')->table(self::TABLE)
            ->where(['tenant_id'=>$club,'locale'=>$locale,'state'=>'published'])
            ->when(filled($search),fn($q)=>$q->where(fn($m)=>$m->whereLike('title','%'.$search.'%')->orWhereLike('body','%'.$search.'%')))
            ->first(['title','body']);
    }

    public function change(int $actor, array $data, ?array $page): void
    {
        $db = DB::connection('clubunio');
        $club = (int)$data['tenant'];
        $step = $data['step'];
        $key = ['tenant_id'=>$club,'locale'=>$data['locale'],'version'=>$data['version']];
        if ($step !== 'withdraw') {
            abort_unless($page && hash_equals($key['version'],PlatformWikiEditor::version($page['title'],$page['body'])),409);
        }
        $db->transaction(function () use ($db,$actor,$key,$club,$page,$step) {
            abort_unless($this->clubs()->has($club)
                && $db->table('clubora.tenants')->where('id',$club)->lockForUpdate()->first(),403);
            $query = $db->table(self::TABLE)->where($key);
            $row = (clone $query)->lockForUpdate()->first();
            $next = ['changed_at'=>now()];
            if ($step === 'submit') {
                abort_if($row && $row->state !== 'withdrawn',409);
                $next += ['title'=>$page['title'],'body'=>$page['body'],'submitted_by'=>$actor,
                    'approved_by'=>null,'state'=>'pending'];
            } elseif ($step === 'withdraw') {
                abort_unless($row && $row->state !== 'withdrawn',409);
                $next['state'] = 'withdrawn';
            } else {
                abort_unless($row && $row->body === $page['body'] && $row->title === $page['title'],409);
                if ($step === 'approve') {
                    abort_unless($row->state === 'pending' && (int)$row->submitted_by !== $actor,403);
                    $next += ['approved_by'=>$actor, 'state'=>'approved'];
                } else {
                    abort_unless($step === 'publish' && $row->state === 'approved'
                        && (int)$row->approved_by === $actor && (int)$row->submitted_by !== $actor,403);
                    $db->table(self::TABLE)->where(['tenant_id'=>$club,'locale'=>$key['locale'],'state'=>'published'])
                        ->update(['state'=>'withdrawn','changed_at'=>now()]);
                    $next['state'] = 'published';
                }
            }
            if ($row) $query->update($next);
            else $db->table(self::TABLE)->insert($key+$next);
            $db->table('clubora.platform_changes')->insert(['actor_id'=>$actor,'tenant_id'=>$club,
                'action'=>'wiki.'.$step,'details'=>json_encode($key,JSON_THROW_ON_ERROR)]);
        });
    }
}
