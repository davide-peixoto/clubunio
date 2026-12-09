<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{PlatformOperations,PlatformOwnerDashboard};
use Illuminate\Http\Request;

final class PlatformOwnerController
{
    public function language(Request $request)
    {
        return app(LanguageController::class)($request);
    }

    public function dashboard(Request $request, PlatformOwnerDashboard $dashboard, PlatformOperations $operations)
    {
        $data = $request->validate(['days' => 'nullable|integer|in:1,7,30']);
        $snapshot = $dashboard->snapshot((int) ($data['days'] ?? 7));
        $actor = $request->user(PlatformOidcController::guard($request));
        return view('clubunio.platform.owner-dashboard', compact('snapshot','actor'));
    }

    public function operations(Request $request, PlatformOperations $operations)
    {
        $data = $request->validate(['environment' => 'nullable|in:dev,stage,prod','tenant_id' => 'nullable|integer|min:1']);
        $environment = $data['environment'] ?? 'dev';
        $actor = $request->user(PlatformOidcController::guard($request));
        $records = $operations->records($environment, isset($data['tenant_id']) ? (int) $data['tenant_id'] : null);
        $costs = $operations->costs($environment, isset($data['tenant_id']) ? (int) $data['tenant_id'] : null);
        $ready = $operations->ready();
        $tenants = Tenant::orderBy('name')->get(['id','name']);
        return view('clubunio.platform.owner-operations', compact('actor','records','costs','environment','ready','tenants'));
    }

    public function record(Request $request, PlatformOperations $operations)
    {
        $operations->record($request->user(PlatformOidcController::guard($request)), $request->except('_token'));
        return redirect()->route('clubunio.platform.operations', ['environment' => $request->input('environment')])
            ->with('notice', trans('platform_owner.saved'));
    }
}
