<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\{OwnerErpNextClient,OwnerErpNextCustomers,PlatformAdministrationService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PlatformErpNextController
{
    public function __invoke(Request $request,OwnerErpNextClient $client,OwnerErpNextCustomers $customers)
    {
        $actor=$request->user(PlatformOidcController::guard($request));
        app(PlatformAdministrationService::class)->authorize($actor);
        if ($request->isMethod('POST')) {
            $data=$request->validate(['operation'=>'required|in:customer','tenant_id'=>'required|integer|min:1','reason'=>'required|string|min:10|max:500']);
            try {$customers->ensure($actor,(int)$data['tenant_id'],$data['reason']);}
            catch (\Throwable) {return back()->withErrors(['erpnext'=>trans('owner_erpnext.review')]);}
            return redirect()->route('clubunio.platform.erpnext')->with('erpnext_saved',true);
        }
        $rows=$customers->ready() ? DB::connection('clubunio')->table('clubora.tenants as tenant')
            ->leftJoin('clubora.platform_erpnext_customers as erp','erp.tenant_id','=','tenant.id')
            ->orderBy('tenant.name')->simplePaginate(25,['tenant.id','tenant.name','erp.customer_id','erp.status','erp.reference']) : collect();
        return response()->view('clubunio.platform.erpnext',compact('actor','rows','client'))->header('Cache-Control','private, no-store');
    }
}
