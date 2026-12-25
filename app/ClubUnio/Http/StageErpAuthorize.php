<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{StageErpSites,ErpAccess};
use Illuminate\Http\Request;

final class StageErpAuthorize
{
    public function __invoke(Request $request,int $tenant)
    {
        abort_unless($request->getSchemeAndHttpHost()==='https://stage.clubunio.com',404);
        $binding=StageErpSites::binding($tenant);
        $token=$request->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[0-9a-f]{64}$/D',$token)
            && hash_equals($binding['bridge_hash'],hash('sha256',$token)),401);
        $issuer='https://auth.clubunio.com/realms/clubunio';
        abort_unless(config('clubunio-verein-oidc.issuer')===$issuer && $request->input('issuer')===$issuer
            && $request->input('site')===$binding['site'] && is_string($request->input('subject')),403);
        foreach (ErpAccess::snapshot($tenant) as $row) {
            if ($row['profile']==='none' || $row['subject']!==$request->input('subject')) continue;
            $grant=ErpAccess::grant($tenant,$row['account']);
            abort_unless($grant && $grant->subject===$row['subject'] && $grant->kc_state==='active',403);
            return response()->json(['account_id'=>$row['account'],'role'=>$grant->profile,
                'version'=>(int)$grant->version])->header('Cache-Control','private, no-store');
        }
        abort(403);
    }
}
