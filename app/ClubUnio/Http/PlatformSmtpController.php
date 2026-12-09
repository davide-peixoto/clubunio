<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformTenantSmtp;
use Illuminate\Http\Request;

final class PlatformSmtpController
{
    public function show(Request $request,int $id,PlatformTenantSmtp $service)
    {
        return view('clubunio.platform.smtp',['tenant'=>Tenant::findOrFail($id),'smtp'=>$service->metadata($id),
            'ready'=>$service->ready(),'actor'=>$request->user(PlatformOidcController::guard($request))]);
    }

    public function save(Request $request,int $id,PlatformTenantSmtp $service)
    {
        // Scrub the original request before validation can flash old input.
        $password=$request->input('password');
        $request->replace($request->except('password'));
        $request->query->remove('password');
        if ($password!==null && !is_string($password)) abort(422,trans('platform_smtp.invalid'));
        $service->save($request->user(PlatformOidcController::guard($request)),$id,$request->except('_token'),$password);
        return redirect()->route('clubunio.platform.smtp',$id)->with('notice',trans('platform_smtp.saved'));
    }
}
