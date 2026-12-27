<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{KeycloakWebAssurance,OwnerSupport,PlatformAdministrationService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};

final class OwnerDesk
{
    private const OWNER = '48d137f6-a22c-44f7-b682-2860e1230cdc';
    private const AUTH = 'https://auth.clubunio.com/realms/clubunio/protocol/openid-connect/auth';
    private const CALLBACK = '/api/method/frappe.integrations.oauth2_logins.login_via_keycloak';
    private const TARGETS = [
        'staging'=>['https://stage.clubunio.com','clubunio_stage','https://erp-dev.clubunio.com','clubunio-erp-owner-stage'],
        'production'=>['https://app.clubunio.com','clubunio_prod','https://erp.clubunio.com','clubunio-erp-prod'],
    ];

    public static function owner($actor): bool
    {
        $map=config('clubunio-platform-oidc.subjects',[]);
        return $actor && (int)$actor->id>0 && ($map[self::OWNER]??null)===(int)$actor->id
            && count(array_keys($map,(int)$actor->id,true))===1
            && strtolower($actor->username)==='info@clubunio.com'
            && app(PlatformAdministrationService::class)->allowed($actor);
    }

    public static function visible(Request $request,$actor): bool
    {
        $target=self::TARGETS[app()->environment()]??null;
        if (!$target || !$request->hasSession() || $request->getSchemeAndHttpHost()!==$target[0]
            || DB::connection('clubunio')->getDatabaseName()!==$target[1]
            || config('clubunio-owner-erpnext.origin')!==$target[2]
            || $request->attributes->get('clubunio_impersonation') || app(OwnerSupport::class)->context()
            || PlatformOidcController::guard($request)!=='platform' || !self::owner($actor)
            || (int)$request->user('platform')?->id!==(int)$actor->id) return false;
        $session=$request->session();
        return (int)$session->get('platform.oidc.expires')>time()
            && $session->get('platform.oidc.assurance.level')===KeycloakWebAssurance::level(true)
            && KeycloakWebAssurance::acceptsSession($actor,$session->get('platform.oidc.assurance'),true);
    }

    public static function authorization(): string
    {
        [,,$origin,$client]=self::TARGETS[app()->environment()];
        $login=Http::timeout(8)->connectTimeout(4)->withoutRedirecting()
            ->withHeaders(['Cache-Control'=>'no-store'])->get($origin.'/login',['redirect-to'=>'/desk/setup/home']);
        abort_unless($login->ok(),503);
        $doc=new \DOMDocument();
        $doc->loadHTML($login->body(),LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        foreach ($doc->getElementsByTagName('a') as $anchor) {
            $href=$anchor->getAttribute('href');
            if (!str_starts_with($href,self::AUTH.'?')) continue;
            parse_str(parse_url($href,PHP_URL_QUERY),$q);
            $expected=['redirect_uri'=>$origin.self::CALLBACK,'response_type'=>'code',
                'scope'=>'openid email profile','client_id'=>$client,'acr_values'=>'clubunio-mobile-mfa'];
            foreach ($expected as $key=>$value) abort_unless(($q[$key]??null)===$value,503);
            abort_unless(is_string($q['state']??null) && preg_match('/\A[a-zA-Z0-9_-]{32}\z/',$q['state']),503);
            return self::AUTH.'?'.http_build_query($expected+['state'=>$q['state']],'','&',PHP_QUERY_RFC3986);
        }
        abort(503);
    }

    public static function open(Request $request,$actor)
    {
        abort_unless($request->isMethod('GET') && $request->query()===['owner_desk'=>'1']
            && self::visible($request,$actor),403);
        $url=self::authorization();
        $event=json_encode(['event'=>'erp.owner.launch','time'=>gmdate('c'),'actor'=>(int)$actor->id,
            'environment'=>app()->environment()],JSON_THROW_ON_ERROR).PHP_EOL;
        abort_unless(file_put_contents(storage_path('logs/erp-owner.jsonl'),$event,LOCK_EX|FILE_APPEND)===strlen($event),503);
        return redirect()->away($url)->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
}
