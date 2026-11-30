<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ClubhouseRequestService;
use App\ClubUnio\Services\ClubhouseReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MobileClubhouseRequestsController
{
    public function resources(Request $request)
    {
        return response()->json(['data' => app(ClubhouseReservationService::class)->resources(
            $request->attributes->get('mobile.actor'), $request->attributes->get('mobile.tenant'))]);
    }

    public function index(Request $request)
    {
        return response()->json(['data' => app(ClubhouseRequestService::class)->listing(
            $request->attributes->get('mobile.actor'), $request->attributes->get('mobile.tenant'),
            $request->only(['scope', 'status', 'kind', 'resource_id', 'assigned', 'search', 'from', 'to', 'page']))]);
    }

    public function show(Request $request)
    {
        return response()->json(['data' => app(ClubhouseRequestService::class)->show(
            $request->attributes->get('mobile.actor'), $request->attributes->get('mobile.tenant'), (int) $request->route('request'))]);
    }

    private function write(Request $request, callable $operation)
    {
        return DB::connection('clubunio')->transaction(function () use ($request, $operation) {
            $tenant = $request->attributes->get('mobile.tenant');
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            DB::connection('clubunio')->table('clubora.mobile_sessions')
                ->where('id', $request->attributes->get('mobile.session')->id)->sharedLock()->firstOrFail();
            $actor = app(MobileSessions::class)->authenticate($request);
            app(MobileAccess::class)->enter($actor, $tenant);

            return response()->json(['data' => $operation($actor, $tenant)]);
        });
    }

    public function store(Request $request)
    {
        return $this->write($request, fn ($actor, $tenant) => app(ClubhouseRequestService::class)->create($actor, $tenant, $request->all()));
    }

    public function action(Request $request)
    {
        return $this->write($request, fn ($actor, $tenant) => app(ClubhouseRequestService::class)->action(
            $actor, $tenant, (int) $request->route('request'), (string) $request->route('operation'), $request->all()));
    }
}
