<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\TeamMaterialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TeamMaterialController
{
    public function index(Request $request)
    {
        return response()->json(['data' => app(TeamMaterialService::class)->overview($request->attributes->get('mobile.actor'),
            $request->attributes->get('mobile.tenant'), (int) $request->route('team'))]);
    }

    private function write(Request $request, callable $callback)
    {
        return DB::connection('clubunio')->transaction(function () use ($request, $callback) {
            $tenant = $request->attributes->get('mobile.tenant');
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            DB::connection('clubunio')->table('clubora.mobile_sessions')->where('id', $request->attributes->get('mobile.session')->id)->sharedLock()->firstOrFail();
            $actor = app(MobileSessions::class)->authenticate($request);
            app(MobileAccess::class)->enter($actor, $tenant);

            return response()->json(['data' => $callback($actor, $tenant)]);
        });
    }

    public function save(Request $request)
    {
        return $this->write($request, fn ($a, $t) => app(TeamMaterialService::class)->present(app(TeamMaterialService::class)->save($a, $t,
            (int) $request->route('team'), $request->route('material') ? (int) $request->route('material') : null, $request->all())));
    }

    public function action(Request $request)
    {
        return $this->write($request, fn ($a, $t) => app(TeamMaterialService::class)->act($a, $t, (int) $request->route('team'),
            (int) $request->route('material'), $request->route('operation'), $request->all()));
    }

    public function preview(Request $request)
    {
        $data = $request->validate(['target' => 'required|integer|min:1'], [], ['target' => trans('team_material.target')]);

        return response()->json(['data' => app(TeamMaterialService::class)->preview($request->attributes->get('mobile.actor'),
            $request->attributes->get('mobile.tenant'), (int) $request->route('team'), (int) $data['target'])]);
    }

    public function carryover(Request $request)
    {
        $data = $request->validate(['target' => 'required|integer|min:1', 'token' => 'required|string|size:64'], [],
            ['target' => trans('team_material.target'), 'token' => trans('team_material.token')]);

        return $this->write($request, fn ($a, $t) => app(TeamMaterialService::class)->carryover($a, $t,
            (int) $request->route('team'), (int) $data['target'], $data['token']));
    }
}
