<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ClubhouseMenuImports;
use App\ClubUnio\Services\ClubhouseMenus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MobileClubhouseImportController
{
    private function write(Request $request, callable $operation)
    {
        return DB::connection('clubunio')->transaction(function () use ($request, $operation) {
            $tenant = $request->attributes->get('mobile.tenant');
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            DB::connection('clubunio')->table('clubora.mobile_sessions')->where('id', $request->attributes->get('mobile.session')->id)->sharedLock()->firstOrFail();
            $actor = app(MobileSessions::class)->authenticate($request);
            app(MobileAccess::class)->enter($actor, $tenant);

            return response()->json(['data' => $operation($actor, $tenant)]);
        });
    }

    public function store(Request $request)
    {
        $data = $request->validate(['revision' => 'required|integer|min:1', 'file' => 'required|file|max:10240']);

        return $this->write($request, fn ($a, $t) => app(ClubhouseMenus::class)->startImport($a, $t, (int) $request->route('menu'), $data['revision'], $data['file']));
    }

    public function show(Request $request)
    {
        return response()->json(['data' => app(ClubhouseMenus::class)->importStatus($request->attributes->get('mobile.actor'),
            $request->attributes->get('mobile.tenant'), (int) $request->route('import'))]);
    }

    public function apply(Request $request)
    {
        $data = $request->validate(['revision' => 'required|integer|min:1', 'content' => 'required|array', 'reviewed' => 'required|accepted']);

        return $this->write($request, fn ($a, $t) => app(ClubhouseMenus::class)->applyImport($a, $t, (int) $request->route('menu'), $data['revision'], (int) $request->route('import'), $data['content']));
    }

    public function original(Request $request)
    {
        return app(ClubhouseMenuImports::class)->original($request->attributes->get('mobile.actor'),
            $request->attributes->get('mobile.tenant'), (int) $request->route('import'));
    }
}
