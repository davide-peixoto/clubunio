<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformErpSetup;
use Illuminate\Http\Request;

final class PlatformErpSetupController
{
    public function __invoke(Request $request,int $id,PlatformErpSetup $setup)
    {
        $actor = $request->user(PlatformOidcController::guard($request));
        if ($request->isMethod('post')) {
            $setup->advance($actor,$id,$request->all());
            if (!$request->expectsJson()) return redirect()->route('clubunio.platform.erp-setup',$id);
        }
        $tenant = Tenant::findOrFail($id);
        $state = $setup->read($tenant);
        $steps = PlatformErpSetup::STEPS;
        $response = $request->expectsJson() ? response()->json($state)
            : response()->view('clubunio.platform.erp-setup',compact('actor','tenant','state','steps'));
        return $response->header('Cache-Control','private, no-store');
    }
}
