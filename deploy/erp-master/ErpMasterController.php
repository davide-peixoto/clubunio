<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\OwnerSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ErpMasterController
{
    public function __invoke(Request $request, string $id)
    {
        $db = DB::connection('clubunio');
        $actor = $request->user(PlatformOidcController::guard($request));
        $targets = ['https://app.clubunio.com'=>'clubunio_prod', 'https://stage.clubunio.com'=>'clubunio_stage'];
        abort_unless($actor && !$request->attributes->get('clubunio_impersonation')
            && !app(OwnerSupport::class)->context()
            && ($targets[$request->getSchemeAndHttpHost()]??null)===$db->getDatabaseName(),403);
        $tenant = Tenant::findOrFail($id);
        $state = $db->selectOne('select * from clubunio.erp_master_state(?,?)',[$actor->id,$id],false);
        abort_unless($state,403);
        if ($request->isMethod('post')) {
            $input = $request->validate(['action'=>'required|in:enable,disable,request','confirm'=>'accepted']);
            $action = $input['action'];
            if ($action==='request') {
                abort_unless($state->licensed && $state->phase==='none' && (int)$id!==253,409);
                $profile = $request->validate([
                    'company_abbr'=>['required','regex:/^[A-Z]{2,5}$/D'],
                    'language'=>'required|in:de,en','tax_profile'=>'required|in:non_vat',
                    'fiscal_year_start'=>'required|date_format:Y-m-d',
                    'fiscal_year_end'=>'required|date_format:Y-m-d|after:fiscal_year_start',
                    'address'=>'required|array:street,house_number,postal_code,city',
                    'address.street'=>'required|string|max:70','address.house_number'=>'required|string|max:16',
                    'address.city'=>'required|string|max:35','address.postal_code'=>['required','regex:/^[1-9][0-9]{3}$/D'],
                ]);
                abort_if((new \DateTimeImmutable($profile['fiscal_year_start']))->diff(new \DateTimeImmutable($profile['fiscal_year_end']))->days>366,422);
                try {
                    $db->selectOne('select clubunio.erp_master_request(?,?,?::jsonb)',[$actor->id,$id,json_encode($profile,JSON_THROW_ON_ERROR)],false);
                } catch (\Illuminate\Database\QueryException $e) {
                    if (in_array((string)$e->getCode(),['23505','23514','42501'],true)) abort(409);
                    throw $e;
                }
            } else {
                $db->selectOne('select clubunio.erp_license(?,?,?::boolean,null)',[$actor->id,$id,$action==='enable'?'true':'false'],false);
            }
            return redirect()->route('clubunio.platform.erp-master',$id);
        }
        return response()->view('clubunio.platform.erp-master',compact('actor','tenant','state'))
            ->header('Cache-Control','private, no-store');
    }
}
