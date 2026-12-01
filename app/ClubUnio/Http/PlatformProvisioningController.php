<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{PlatformDomainProvisioning, PlatformProviderAcceptance};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlatformProvisioningController
{
    public function show(Request $request, int $id, PlatformDomainProvisioning $domains, PlatformProviderAcceptance $providers)
    {
        $tenant=Tenant::findOrFail($id);
        $state=$domains->state($tenant)+['providers'=>$providers->summary($tenant)];
        if ($request->expectsJson()) return response()->json($state)->header('Cache-Control','private, no-store');
        return response()->view('clubunio.platform.provisioning',['tenant'=>$tenant,'state'=>$state,'actor'=>$request->user(PlatformOidcController::guard($request))])
            ->header('Cache-Control','private, no-store');
    }

    public function create(Request $request,int $id,PlatformDomainProvisioning $domains)
    {
        $data=$request->validate(['host'=>'required|string|max:253','reason'=>'required|string|min:10|max:500']);
        $plan=$domains->create($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$data['host'],$data['reason']);
        return $request->expectsJson()?response()->json(['plan_id'=>$plan->id,'state'=>$domains->state(Tenant::findOrFail($id))],201)
            :redirect()->route('clubunio.platform.provisioning',$id)->with('notice',trans('platform_provisioning.plan_created'));
    }

    public function step(Request $request,int $id,string $plan,PlatformDomainProvisioning $domains)
    {
        $data=$request->validate(['action'=>['required',Rule::in(PlatformDomainProvisioning::ACTIONS)],'revision'=>'required|integer|min:1',
            'idempotency_key'=>'required|uuid','confirmed'=>'accepted','reason'=>'required|string|min:10|max:500']);
        $result=$domains->step($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$plan,$data['action'],(int)$data['revision'],$data['idempotency_key'],$request->boolean('confirmed'),$data['reason']);
        return $request->expectsJson()?response()->json($result):redirect()->route('clubunio.platform.provisioning',$id)->with('notice',trans('platform_provisioning.step_recorded'));
    }

    public function check(Request $request,int $id,PlatformProviderAcceptance $providers)
    {
        $data=$request->validate(['kind'=>'required|in:smtp,openai,domain','configuration_revision'=>'required|string|max:128','confirmed'=>'accepted','allow_cost'=>'sometimes|boolean']);
        $result=$providers->run($request->user(PlatformOidcController::guard($request)),Tenant::findOrFail($id),$data['kind'],$data['configuration_revision'],$request->boolean('confirmed'),$request->boolean('allow_cost'));
        return $request->expectsJson()?response()->json(['provider'=>$data['kind'],'check'=>$result]):redirect()->route('clubunio.platform.provisioning',$id)->with('notice',trans('platform_provisioning.check_recorded'));
    }

    public function proof(Request $request,string $plan,PlatformDomainProvisioning $domains)
    {
        $row=$domains->table()->where('id',$plan)->firstOrFail();
        abort_unless($request->isSecure() && $request->getHost()===$row->host && $request->headers->get('host')===$row->host
            && now()->lt($row->challenge_expires_at) && $row->state!=='rolled_back',404);
        $nonce=$request->query('nonce'); abort_unless(is_string($nonce),404);
        return response('',204)->header('X-ClubUnio-Binding-Proof',$domains->proof($row,$nonce))->header('Cache-Control','private, no-store');
    }
}
