<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\PlatformMonitoring;
use Illuminate\Http\Request;

final class PlatformMonitoringController
{
    public function show(Request $request,PlatformMonitoring $monitoring)
    {
        $data=$this->selection($request);
        return view('clubunio.platform.monitoring-live',['actor'=>$request->user(PlatformOidcController::guard($request)),
            'snapshot'=>$monitoring->snapshot($data['environment'],$data['hours'])]);
    }

    public function data(Request $request,PlatformMonitoring $monitoring)
    {
        $data=$this->selection($request);
        return response()->json($monitoring->snapshot($data['environment'],$data['hours']))->header('Cache-Control','private, no-store');
    }

    public function acknowledge(Request $request,int $id,PlatformMonitoring $monitoring)
    {
        $monitoring->acknowledge($request->user(PlatformOidcController::guard($request)),$id);
        if ($request->expectsJson()) return response()->json(['acknowledged'=>true]);
        return redirect()->route('clubunio.platform.monitoring')->with('notice',trans('platform_monitoring.acknowledged'));
    }

    private function selection(Request $request): array
    {
        $data=$request->validate(['environment'=>'nullable|in:dev,stage,prod','hours'=>'nullable|integer|in:1,6,24,48']);
        return ['environment'=>$data['environment']??config('clubunio-monitoring.environment','dev'),'hours'=>(int)($data['hours']??24)];
    }
}
