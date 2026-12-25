<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{ActiveTenant,ErpAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ErpAccessController
{
    public static function visible($actor, $tenant): bool
    {
        return $actor && $tenant && app()->environment(['staging','testing'])
            && config('app.url')==='https://stage.clubunio.com'
            && config('clubunio-stage-erpnext-pilot.enabled')===true
            && in_array((int)$tenant,(array)config('clubunio-stage-erpnext-pilot.access_tenants',ErpAccess::PILOTS),true)
            && in_array((int)$tenant, ErpAccess::PILOTS, true)
            && \App\ClubUnio\Services\ErpModuleLicense::enabled((int)$tenant)
            && ErpAccess::manager((int)$tenant,(int)$actor->id)
            && ((int)$tenant === 253 || \App\ClubUnio\Services\StageErpSites::available((int)$tenant));
    }

    private function context(Request $request): array
    {
        $user=$request->user('clubunio');
        $tenant=(int)$request->session()->get(app(ActiveTenant::class)->key($request).'.tenant');
        abort_unless($request->getSchemeAndHttpHost()==='https://stage.clubunio.com'
            && !$request->attributes->get('clubunio_impersonation')
            && self::visible($user,$tenant),403);
        return [$tenant,(int)$user->id];
    }

    public function index(Request $request)
    {
        [$tenant]=$this->context($request);
        $db=DB::connection('clubunio');
        $club=$db->table('clubora.tenants')->where('id',$tenant)->value('name');
        $people=$db->table('clubora.tenant_accounts as m')
            ->join('clubora.accounts as a','a.id','=','m.account_id')
            ->leftJoin('clubora.erp_access as g',fn($j)=>$j->on('g.account_id','=','a.id')->on('g.tenant_id','=','m.tenant_id'))
            ->where('m.tenant_id',$tenant)->where('a.api_only',false)
            ->orderBy('a.display_name')->get(['a.id','a.display_name','a.active','m.role','m.id as membership',
                'g.profile','g.version','g.subject','g.membership_id','g.erp_state','g.kc_state']);
        foreach ($people as $person) {
            if (in_array($tenant, ErpAccess::PILOTS, true)) {
                $grant = ErpAccess::grant($tenant, (int)$person->id);
                $person->modules = $grant ? ErpAccess::selected($grant) : [];
            }
            $sub=ErpAccess::subject($person->id);
            $person->linked=$person->active && $sub && (!$person->subject || $person->subject===$sub);
            $person->effective=$person->linked && $person->membership==$person->membership_id ? $person->profile : 'none';
        }
        return response()->view('clubunio.erp-access',compact('people','club','tenant'))->header('Cache-Control','private, no-store');
    }

    public function save(Request $request)
    {
        [$tenant,$actor]=$this->context($request);
        $input=$request->validate(['tenant'=>'required|integer','account'=>'required|integer',
            'modules'=>'sometimes|array|max:11','modules.*'=>'string|distinct|in:'.implode(',',ErpAccess::MODULES),
            'profile'=>'required|in:none,office,bookkeeper,admin','version'=>'required|integer|min:0']);
        abort_unless((int)$input['tenant']===$tenant,409);
        abort_if($request->has('modules') && !$request->has('module_form'), 422);
        ErpAccess::change($tenant,$actor,(int)$input['account'],$input['profile'],(int)$input['version'],
            in_array($tenant, ErpAccess::PILOTS, true) && $request->has('module_form') ? ($input['modules'] ?? []) : null);
        return redirect()->route('clubunio.erp-access')->with('saved',true);
    }
}
