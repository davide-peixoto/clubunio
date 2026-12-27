<?php
namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Account;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Http\Request;

final class GlobalErp
{
    private static function key(): string { return 'cu.global.erp.'.app()->environment(); }

    private static function logEvent(string $event,array $record): void
    {
        $line=json_encode(['time'=>gmdate('c'),'event'=>$event]+$record,JSON_THROW_ON_ERROR).PHP_EOL;
        abort_unless(file_put_contents(storage_path($event==='check'?'logs/erp-global-checks.jsonl':'logs/erp-global.jsonl'),$line,FILE_APPEND|LOCK_EX)===strlen($line),503);
    }

    public static function site(int $id,int $actor): ?array
    {
        if (app()->environment('staging')) {
            if ($id!==264) return null;
        } elseif (!app()->environment('production') || !DB::connection('clubunio')
            ->selectOne('select * from clubunio.erp_master_state(?,?)',[$actor,$id],false)?->licensed) return null;
        $site=PlatformErp::site($id);
        if ($site && app()->environment('production') && !DB::connection('clubunio')
            ->selectOne('select clubunio.erp_support_bound(?,?,?::uuid) as ok',[$actor,$id,$site[1]],false)->ok) return null;
        return $site;
    }

    public static function manages(Request $r,int $account,int $id): bool
    {
        $g=self::current();
        return $g && $g['actor']===$account && $g['tenant']===$id
            && OwnerDesk::visible($r,$r->user('platform')) && (self::site($id,$account)[1]??null)===$g['site'];
    }

    public static function recordRoles(int $target,array $roles): void
    {
        self::logEvent('roles',self::current()+['target'=>$target,'roles'=>$roles]);
    }

    public static function current(): ?array
    {
        $g=Cache::store('file')->get(self::key());
        return $g && $g['until']>time() ? $g : null;
    }

    public static function index(Request $r,$actor)
    {
        abort_unless($r->isMethod('GET') && OwnerDesk::visible($r,$actor),403);
        $rows=DB::connection('clubunio')->table('clubunio.tenants')->orderBy('name')->orderBy('id')
            ->simplePaginate(30,['id','name'])->withQueryString();
        $current=self::current();
        $events=[];
        $file=storage_path('logs/erp-global.jsonl');
        if(is_readable($file)){
            $stream=new \SplFileObject($file);
            $stream->fseek(max(0,filesize($file)-32768));
            while(!$stream->eof()){
                $row=json_decode($stream->fgets(),true);
                if($row && $row['event']!=='check') $events[]=$row;
            }
            $events=array_slice(array_reverse($events),0,20);
        }
        return response()->view('clubunio.platform.global-erp',compact('actor','rows','current','events'))
            ->header('Cache-Control','private, no-store');
    }

    public static function action(Request $r,$actor,$tenant)
    {
        $id=(int)$tenant->id;
        abort_unless($r->isMethod('POST') && OwnerDesk::visible($r,$actor)
            && $r->post('tenant')===(string)$id,403);
        $cache=Cache::store('file');
        return $cache->lock(self::key().'.lock',15)->block(3,function() use($cache,$r,$actor,$id,$tenant){
            $g=self::current();
            if($r->post('support_op')==='support_end'){
                abort_unless($g && $g['actor']===(int)$actor->id && $g['tenant']===$id
                    && (string)$g['version']===$r->post('version'),409);
                abort_unless($cache->forget(self::key()),503);
                self::logEvent('end',$g);
            }else{
                abort_unless(!$g && $r->post('support_op')==='support_start',409);
                $site=self::site($id,$actor->id);
                abort_unless($site,403);
                $data=$r->validate(['reason'=>'required|string|min:10|max:300','confirm'=>'accepted']);
                $g=['actor'=>(int)$actor->id,'tenant'=>$id,'name'=>$tenant->name,'site'=>$site[1],
                    'version'=>random_int(1000000000000000,9000000000000000),
                    'until'=>min(time()+900,(int)$r->session()->get('platform.oidc.expires'))];
                abort_unless($g['until']>time(),403);
                self::logEvent('start',$g+['reason'=>$data['reason']]);
                abort_unless($cache->put(self::key(),$g,900),503);
            }
            return redirect()->route('clubunio.platform.erpnext',['global_erp'=>1],303);
        });
    }

    // Called only after the tenant bridge has authenticated issuer, site and token.
    public static function bridge(Request $r,int $id)
    {
        if($r->input('subject')!==OwnerDesk::OWNER) return null;
        $g=self::current();
        if(!$g || $g['tenant']!==$id) return null;
        abort_unless($g['site']===$r->input('site') && OwnerDesk::owner(Account::find($g['actor']))
            && (self::site($id,$g['actor'])[1]??null)===$g['site'] && $r->boolean('versioned'),403);
        self::logEvent('check',$g);
        return response()->json(['account_id'=>$g['actor'],'role'=>'admin','roles'=>['admin','erp_admin'],
            'version'=>$g['version']])->header('Cache-Control','private, no-store');
    }
}
