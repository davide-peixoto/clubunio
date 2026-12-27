<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\OwnerSupport;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ErpClubGateway
{
    private const ISSUER = 'https://auth.clubunio.com/realms/clubunio';
    private const ROLES = ['office','bookkeeper','admin','sales','purchase','stock','projects','manufacturing','quality','assets','erp_admin'];

    private function db(Request $r)
    {
        $db = DB::connection('clubunio');
        abort_unless(app()->environment('production') && $db->getDatabaseName()==='clubunio_prod'
            && $r->getSchemeAndHttpHost()==='https://app.clubunio.com'
            && !$r->attributes->get('clubunio_impersonation') && !app(OwnerSupport::class)->context(),403);
        return $db;
    }

    private function site(int $id): array
    {
        $dir='/etc/clubunio/erp-sites';
        $path=$dir.'/'.$id.'.json';
        abort_unless($id>0 && realpath($path)===$path && is_file($path)
            && fileowner($dir)===0 && (fileperms($dir)&0022)===0
            && fileowner($path)===0 && (fileperms($path)&0027)===0,403);
        $s=json_decode(file_get_contents($path),true);
        abort_unless(($s['tenant']??null)===$id && ($s['ready']??null)===true
            && Str::isUuid($s['site']??'') && ($s['issuer']??null)===self::ISSUER
            && ($s['host']??null)==='erp-'.$id.'.clubunio.com'
            && ($s['client']??null)==='clubunio-erp-prod-'.$id
            && preg_match('/^[a-f0-9]{64}$/D',$s['bridge_hash']??''),403);
        return $s;
    }

    public function license(Request $r, string $tenant)
    {
        $db=$this->db($r);
        $actor=$r->user(PlatformOidcController::guard($r));
        abort_unless($actor && in_array($r->input('action'),['enable','disable','bind'],true),403);
        $site=$r->input('action')==='bind' ? $this->site((int)$tenant)['site'] : null;
        $db->selectOne('select clubunio.erp_license(?,?,?::boolean,?::uuid)',
            [$actor->id,$tenant,$r->input('action')==='disable'?'false':'true',$site],false);
        return response()->noContent();
    }

    public function assign(Request $r)
    {
        $db=$this->db($r);
        $id=(int)Filament::getTenant()?->id;
        $site=$this->site($id);
        $actor=$r->user('clubunio');
        abort_unless($actor && $db->table('clubunio.tenant_accounts')->where('tenant_id',$id)
            ->where('account_id',$actor->id)->where('role','admin')->exists(),403);
        $data=$r->validate(['account'=>'required|integer|min:1','modules'=>'present|array|list|max:11',
            'modules.*'=>'string|distinct:strict|in:'.implode(',',self::ROLES)]);
        abort_unless($actor && (string)$id===(string)$r->input('tenant'),403);
        $data['modules']=array_values(array_intersect(self::ROLES,$data['modules']));
        try {
        $db->transaction(function () use($db,$actor,$id,$data,$site) {
            $db->selectOne('select clubunio.erp_assign(?,?,?,?::text[])',
                [$actor->id,$id,$data['account'],'{'.implode(',',$data['modules']).'}'],false);
            if ($data['modules']) abort_unless($this->grant($db,$id,$site,$data['account']),403);
        });
        } catch (\Illuminate\Database\QueryException $error) {
            if (in_array((string)$error->getCode(),['42501','P0002','P0003','23505','23514'],true)) abort(403);
            throw $error;
        }
        return response()->noContent();
    }

    private function grant($db,int $id,array $site,int $account): ?object
    {
        return $db->selectOne('select g.account_id from clubunio.keycloak_account_links k
            cross join lateral clubunio.erp_authorize(?,?::uuid,k.issuer,k.subject) g
            where k.issuer=? and k.account_id=? and g.account_id=k.account_id',
            [$id,$site['site'],self::ISSUER,$account],false);
    }

    public function open(Request $r)
    {
        $db=$this->db($r);
        $id=(int)Filament::getTenant()?->id;
        $site=$this->site($id);
        abort_unless($this->grant($db,$id,$site,(int)$r->user('clubunio')->id),403);
        $next=$r->query('next','/desk/setup/home');
        abort_unless(is_string($next) && preg_match('~^/desk(?:/setup/home|/(?:sales|purchase)-invoice/(?!\.{1,2}$)[a-zA-Z0-9._-]{1,140})?$~D',$next),422);
        return redirect()->away('https://'.$site['host'].'/api/method/clubunio_accounting.sso.start?'.http_build_query(['destination'=>$next]))
            ->header('Cache-Control','private, no-store');
    }

    public function authorizeSite(Request $r,string $tenant)
    {
        $db=$this->db($r);
        $s=$this->site((int)$tenant);
        $token=$r->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D',$token)
            && hash_equals($s['bridge_hash'],hash('sha256',$token))
            && $r->input('issuer')===self::ISSUER && $r->input('site')===$s['site']
            && is_string($r->input('subject')) && strlen($r->input('subject'))<=255,403);
        $g=$db->selectOne('select account_id,revision,array_to_json(modules) as roles from clubunio.erp_session(?,?::uuid,?,?)',
            [$tenant,$s['site'],self::ISSUER,$r->input('subject')],false);
        abort_unless($g,403);
        $roles=json_decode($g->roles,true);
        $profile=in_array('admin',$roles,true)?'admin':(in_array('bookkeeper',$roles,true)?'bookkeeper':'office');
        return response()->json(['account_id'=>(int)$g->account_id,'roles'=>$roles,'role'=>$profile,'version'=>(int)$g->revision])
            ->header('Cache-Control','private, no-store');
    }
}
