<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformSubscriptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PlatformSubscriptionsController
{
    public function index(Request $request, PlatformSubscriptions $service)
    {
        $rows=DB::connection('clubunio')->table('clubora.tenants as t')->leftJoin('clubora.platform_subscriptions as s','s.tenant_id','=','t.id')
            ->orderBy('t.name')->paginate(30,['t.id','t.name','s.status','s.renews_on','s.cancellation_on','s.terms']);
        return view('clubunio.platform.subscriptions',['actor'=>$request->user(PlatformOidcController::guard($request)),'rows'=>$rows,'metrics'=>$service->metrics()]);
    }

    public function show(Request $request,int $id,PlatformSubscriptions $service)
    {
        $tenant=Tenant::findOrFail($id);
        $db=DB::connection('clubunio');
        $subscription=$db->table('clubora.platform_subscriptions')->where('tenant_id',$id)->first();
        $terms=$subscription ? json_decode($subscription->terms,true) : ['package'=>'start','interval'=>'month','currency'=>'CHF','base_minor'=>0,'discount_bps'=>0,'modules'=>[],'addons'=>[],'oneoffs'=>[]];
        $previews=$db->table('clubora.platform_billing_previews')->where('tenant_id',$id)->orderByDesc('id')->paginate(20);
        $versions=$db->table('clubora.platform_subscription_versions')->where('tenant_id',$id)->orderByDesc('revision')->limit(20)->get();
        return view('clubunio.platform.subscription',compact('tenant','subscription','terms','previews','versions')+['actor'=>$request->user(PlatformOidcController::guard($request)),'amounts'=>$service->calculate($terms,true)]);
    }

    public function save(Request $request,int $id,PlatformSubscriptions $service)
    {
        $input=$request->except('_token');
        if (isset($input['modules_text'])) {
            $request->validate(['modules_text'=>'nullable|string|max:1500']);
            $input['modules']=preg_split('/[\s,]+/',trim($input['modules_text']),-1,PREG_SPLIT_NO_EMPTY);
            unset($input['modules_text']);
        }
        foreach (['addons','oneoffs'] as $key) {
            $input[$key]=array_values(array_filter((array)($input[$key]??[]),fn($row)=>is_array($row) && ((string)($row['label']??'')!=='' || (string)($row['minor']??'')!=='')));
        }
        $service->save($request->user(PlatformOidcController::guard($request)),$id,$input);
        return redirect()->route('clubunio.platform.subscription',$id)->with('notice',trans('platform_billing.saved'));
    }

    public function preview(Request $request,int $id,PlatformSubscriptions $service)
    {
        $service->preview($request->user(PlatformOidcController::guard($request)),$id,$request->except('_token'));
        return redirect()->route('clubunio.platform.subscription',$id)->with('notice',trans('platform_billing.preview_saved'));
    }

    public function payment(Request $request,int $id,int $preview,PlatformSubscriptions $service)
    {
        $service->payment($request->user(PlatformOidcController::guard($request)),$id,$preview,$request->except('_token'));
        return redirect()->route('clubunio.platform.subscription',$id)->with('notice',trans('platform_billing.saved'));
    }
}
