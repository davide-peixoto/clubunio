<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\{PlatformAdministrationService, TenantAiPolicy, PlatformAiBilling, PlatformOpenAiCosts};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PlatformAiWorkspaceController
{
    public function index(Request $request, TenantAiPolicy $policy)
    {
        $actor = $request->user(PlatformOidcController::guard($request));
        app(PlatformAdministrationService::class)->authorize($actor);
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        $rows = DB::connection('clubunio')->table('clubora.tenants as t')
            ->leftJoin('clubora.tenant_ai_connections as c', 'c.tenant_id', '=', 't.id')
            ->orderBy('t.name')->paginate(30, ['t.id', 't.name', 'c.mode', 'c.project_id', 'c.enabled', 'c.privacy_reviewed', 'c.verified_fingerprint', 'c.monthly_limit_microusd'])
            ->withQueryString();
        $totals = ['estimated'=>0, 'reserved'=>0, 'own'=>0, 'payable'=>0];
        $billing = app(PlatformAiBilling::class);
        if ($billing->ready()) {
            foreach ($billing->dashboard($actor, $month) as $club) {
                foreach ($club['report']['groups'] as $group) {
                    $totals[$group['mode'] === 'own' ? 'own' : 'estimated'] += $group['estimated_microusd'];
                    $totals['reserved'] += $group['reserved_microusd'];
                }
                $totals['payable'] += (int) ($club['report']['preview']->total_minor ?? 0);
            }
        }
        return response()->view('clubunio.platform.ai-workspace', compact('actor', 'rows', 'month', 'totals') + [
            'policies' => $policy->snapshotPlatform(), 'providerCosts' => app(PlatformOpenAiCosts::class)->summary($actor)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function policy(Request $request, TenantAiPolicy $policy)
    {
        $actor = $request->user(PlatformOidcController::guard($request));
        $policy->savePlatform($actor, $request->only('feature', 'revision') + [
            'enabled' => $request->boolean('enabled'), 'privacy_reviewed' => $request->boolean('privacy_reviewed'),
        ]);
        return redirect()->route('clubunio.platform.ai-workspace')->with('notice', trans('ai_platform.saved'));
    }

    public function provider(Request $request, PlatformOpenAiCosts $costs)
    {
        $actor = $request->user(PlatformOidcController::guard($request));
        app(PlatformAdministrationService::class)->authorize($actor);
        try {
            $costs->save($actor, $request->only('admin_key','revision') + ['enabled'=>$request->boolean('enabled')]);
        } catch (\Throwable $error) {
            if ($error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $error->getStatusCode() === 403) abort(403);
            return redirect()->route('clubunio.platform.ai-workspace')->with('notice', trans('ai_platform.billing.failed'));
        }
        return redirect()->route('clubunio.platform.ai-workspace')->with('notice', trans('ai_platform.saved'));
    }
}
