<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{ErpAccess,ErpModuleLicense,StageErpSites,KeycloakWebAssurance};
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

final class PlatformErp
{
    public const MODULES = ['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets','erp_admin'];
    private const ISSUER = 'https://auth.clubunio.com/realms/clubunio';

    public static function pilot(int $id): bool
    {
        return app()->environment('staging') && in_array($id,[253,264],true);
    }

    private static function site(int $id): ?array
    {
        if (self::pilot($id)) {
            if ($id===253) {
                if (!ErpModuleLicense::enabled($id) || !DB::connection('clubunio')->table('clubunio.tenants')
                    ->where(['id'=>$id,'slug'=>'sv-sissach-erpnext-pilot'])->exists()) return null;
                return ['https://sv-sissach-erp-pilot-stage.clubunio.com','stage-pilot-253'];
            }
            if (!StageErpSites::available($id,true)) return null;
            $s = StageErpSites::binding($id);
            return [$s['origin'],$s['site']];
        }
        if (!app()->environment('production') || $id < 1) return null;
        $dir = '/etc/clubunio/erp-sites';
        $path = "$dir/$id.json";
        if (realpath($path)!==$path || !is_file($path) || !is_readable($path)
            || fileowner($dir)!==0 || (fileperms($dir)&0022) || fileowner($path)!==0 || (fileperms($path)&0027)) return null;
        $s=json_decode(file_get_contents($path),true);
        if (($s['tenant']??null)!==$id || ($s['ready']??false)!==true
            || !\Illuminate\Support\Str::isUuid($s['site']??'') || ($s['issuer']??null)!==self::ISSUER
            || ($s['host']??null)!=="erp-$id.clubunio.com" || ($s['client']??null)!=="clubunio-erp-prod-$id"
            || !preg_match('/^[a-f0-9]{64}$/D',$s['bridge_hash']??'')) return null;
        return ['https://'.$s['host'],$s['site']];
    }

    private static function grant(int $id,int $account,array $site): ?object
    {
        if (self::pilot($id)) {
            if (!StageErpNextPilotController::visible(\App\ClubUnio\Models\Account::find($account),$id)) return null;
            $g=ErpAccess::grant($id,$account);
            return $g && $g->erp_state==='active' && $g->kc_state==='active' ? $g : null;
        }
        return DB::connection('clubunio')->selectOne('select g.revision,array_to_json(g.modules) as roles
            from clubunio.keycloak_account_links k
            cross join lateral clubunio.erp_session(?,?::uuid,k.issuer,k.subject) g
            where k.issuer=? and k.account_id=? and g.account_id=k.account_id',
            [$id,$site[1],self::ISSUER,$account],false);
    }

    public static function launchable(int $id,int $actor): bool
    {
        $site=self::site($id);
        return $site && self::grant($id,$actor,$site);
    }

    private static function members(int $id)
    {
        return DB::connection('clubunio')->table('clubunio.tenant_accounts as m')
            ->join('clubunio.accounts as a','a.id','=','m.account_id')
            ->where('m.tenant_id',$id)->where('a.active',true)->where('a.api_only',false);
    }

    private static function selection(int $id,int $account,array $site): array
    {
        if (self::pilot($id)) {
            $row=DB::connection('clubunio')->table('clubunio.erp_access')
                ->where(['tenant_id'=>$id,'account_id'=>$account])->first();
            return $row ? [(int)$row->version,ErpAccess::selected($row)] : [0,[]];
        }
        $row=self::grant($id,$account,$site);
        return $row ? [(int)$row->revision,json_decode($row->roles,true)] : [0,[]];
    }

    private static function backup(?array $site): ?string
    {
        if (!$site || !app()->environment('production')) return null;
        $file='/var/lib/clubunio-erp-status/sites.json';
        if (!is_readable($file) || realpath($file)!==$file || fileowner($file)!==0 || filemtime($file)<time()-7200) return null;
        $data=json_decode(file_get_contents($file),true);
        $name='club-'.str_replace('-','',$site[1]).'.erp-prod.internal';
        $timestamp=$data[hash('sha256',$name)]??null;
        if (!is_int($timestamp) || $timestamp>time()) return null;
        return __('erp_panel.'.(time()-$timestamp>129600?'stale':'verified'),
            ['time'=>date_create('@'.$timestamp)->setTimezone(new \DateTimeZone('Europe/Zurich'))->format('d.m.Y H:i T')]);
    }

    public static function handle(Request $request,$tenant,$actor,$state)
    {
        $id=(int)$tenant->id;
        $account=(int)$actor->id;
        $pilot=self::pilot($id);
        $licensed=$pilot ? ErpModuleLicense::enabled($id) : (bool)$state->licensed;
        $site=$licensed ? self::site($id) : null;
        $canOpen=$site && self::grant($id,$account,$site);
        $manager=$site && self::members($id)->where('m.account_id',$account)->where('m.role','admin')->exists();
        $db=DB::connection('clubunio');
        if ($request->has('launch')) {
                abort_unless($request->isMethod('GET') && !$request->isMethod('HEAD')
                    && $request->hasValidSignature() && $request->query('launch')===(string)$account
                    && (int)$request->route('id')===$id,403);
                abort_unless($canOpen && PlatformOidcController::guard($request)==='platform'
                    && (int)$request->session()->get('platform.oidc.expires')>time()
                    && $request->session()->get('platform.oidc.assurance.level')===KeycloakWebAssurance::level(true)
                    && KeycloakWebAssurance::acceptsSession($actor,$request->session()->get('platform.oidc.assurance'),true),403);
                $line=json_encode(['time'=>gmdate('c'),'event'=>'erp.support.launch','actor'=>$account,
                    'tenant'=>$id,'site'=>$site[1]],JSON_THROW_ON_ERROR).PHP_EOL;
                abort_unless(file_put_contents(storage_path('logs/erp-support.jsonl'),$line,FILE_APPEND|LOCK_EX)===strlen($line),503);
                return redirect()->away($site[0].'/api/method/clubunio_accounting.sso.start',303)
                    ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
        }
        if ($request->isMethod('post')) {
            abort_unless((string)$request->input('tenant')===(string)$id,409);
            abort_unless($manager && $request->input('action')==='roles',403);
            $data=$request->validate(['account'=>'required|integer|min:1','version'=>'required|integer|min:0',
                'modules'=>'sometimes|array|list|max:11','modules.*'=>'string|distinct:strict|in:'.implode(',',self::MODULES),
                'confirm'=>'accepted']);
            $target=(int)$data['account'];
            $roles=array_values(array_intersect(self::MODULES,$data['modules']??[]));
            $db->transaction(function () use ($db,$id,$account,$target,$roles,$site,$data,$pilot) {
                $member=self::members($id)->where('m.account_id',$target)->lockForUpdate()->first(['m.role']);
                abort_unless($member && (!in_array('erp_admin',$roles,true) || $member->role==='admin'),403);
                abort_unless(self::selection($id,$target,$site)[0]===(int)$data['version'],409);
                if ($pilot) {
                    ErpAccess::change($id,$account,$target,'none',(int)$data['version'],$roles);
                } else {
                    $db->selectOne('select clubunio.erp_assign(?,?,?,?::text[])',
                        [$account,$id,$target,'{'.implode(',',$roles).'}'],false);
                    abort_if($roles && !self::grant($id,$target,$site),403);
                }
            });
            return redirect()->route('clubunio.platform.erp-master',$id)->with('erp_saved',true);
        }
        $people=[];
        if ($manager) {
            $people=self::members($id)->orderBy('a.display_name')->paginate(15,['a.id','a.display_name','m.role']);
            foreach ($people as $person) {
                [$person->version,$person->modules]=self::selection($id,$person->id,$site);
            }
        }
        $backup=self::backup($site);
        return response()->view('clubunio.platform.erp-master',compact('actor','tenant','state','site','pilot',
            'licensed','canOpen','manager','people','backup'))->header('Cache-Control','private, no-store');
    }
}
