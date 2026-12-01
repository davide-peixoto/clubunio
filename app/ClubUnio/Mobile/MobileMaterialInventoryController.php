<?php

namespace App\ClubUnio\Mobile;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\MaterialInventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MobileMaterialInventoryController
{
    public function index(Request $request)
    {
        return response()->json(['data' => app(MaterialInventoryService::class)->workspace(
            $request->attributes->get('mobile.actor'), $request->attributes->get('mobile.tenant'),
            $request->only(['scope', 'location_id', 'team_season_id', 'member_id', 'article_id', 'dress_set_id', 'search', 'page']))]);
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

    public function article(Request $request)
    {
        return $this->write($request, fn ($a, $t) => app(MaterialInventoryService::class)->saveArticle($a, $t,
            $request->route('record') ? (int) $request->route('record') : null, $request->all()));
    }

    public function receipt(Request $r)
    {
        return response()->json(['data' => app(MaterialInventoryService::class)->receipt(
            $r->attributes->get('mobile.actor'), $r->attributes->get('mobile.tenant'), (int) $r->route('receipt'))]);
    }

    public function receiptPdf(Request $r)
    {
        return app(MaterialInventoryService::class)->receiptPdf(
            $r->attributes->get('mobile.actor'), $r->attributes->get('mobile.tenant'), (int) $r->route('receipt'));
    }

    public function confirmReceipt(Request $r)
    {
        return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->confirmReceipt($a, $t, (int) $r->route('receipt'), $r->all()));
    }

    public function stageLegacy(Request $r)
    {
        return $this->write($r, fn ($a, $t) => app(\App\ClubUnio\Services\MaterialInventoryReconciliationService::class)->stage($a, $t));
    }

    public function resolveLegacy(Request $r)
    {
        return $this->write($r, fn ($a, $t) => app(\App\ClubUnio\Services\MaterialInventoryReconciliationService::class)->reconcile($a, $t, (int) $r->route('review'), $r->all()));
    }

    public function historicalReceiptPdf(Request $r)
    {
        return app(MaterialInventoryService::class)->historicalReceiptPdf($r->attributes->get('mobile.actor'), $r->attributes->get('mobile.tenant'),
            (string) $r->route('source'), (int) $r->route('receipt'), $r->boolean('original'));
    }

    public function lookup(Request $r)
    {
        return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->saveLookup($a, $t,
            $r->route('record') ? (int) $r->route('record') : null, $r->all()));
    }

    public function dressTransfer(Request $r)
    {
        return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->transferDressSet($a, $t, $r->all()));
    }

    public function dressSet(Request $request)
    {
        return $this->write($request, fn ($a, $t) => app(MaterialInventoryService::class)->saveDressSet($a, $t,
            $request->route('record') ? (int) $request->route('record') : null, $request->all()));
    }

    public function location(Request $request)
    {
        return $this->write($request, fn ($a, $t) => app(MaterialInventoryService::class)->saveLocation($a, $t,
            $request->route('record') ? (int) $request->route('record') : null, $request->all()));
    }

    public function receive(Request $r) { return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->receive($a, $t, $r->all())); }
    public function transfer(Request $r) { return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->transfer($a, $t, $r->all())); }
    public function returnMaterial(Request $r) { return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->returnMaterial($a, $t, $r->all())); }
    public function dispose(Request $r) { return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->dispose($a, $t, $r->all())); }
    public function stocktake(Request $r) { return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->stocktake($a, $t, $r->all())); }
    public function closeSeason(Request $r) { return $this->write($r, fn ($a, $t) => app(MaterialInventoryService::class)->closeSeason($a, $t, $r->all())); }
}
