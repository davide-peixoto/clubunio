<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformAiBilling;
use Illuminate\Http\Request;

final class PlatformAiBillingController
{
    public function __invoke(Request $request, Tenant $tenant, PlatformAiBilling $billing)
    {
        $actor = $request->user(PlatformOidcController::guard($request));
        app(\App\ClubUnio\Services\PlatformAdministrationService::class)->authorize($actor);
        $month = $request->validate(['month'=>'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');
        if ($request->isMethod('post')) {
            $input = $request->except('_token');
            try {
                switch ($request->input('operation')) {
                    case 'tariff':
                        $input['markup_bps'] = $this->decimal($input['markup_percent'] ?? '', 2);
                        $input['included_microusd'] = $this->decimal($input['included_usd'] ?? '', 6);
                        $input['fx_chf_per_usd_ppm'] = $this->decimal($input['fx_chf_per_usd'] ?? '', 6);
                        $billing->saveTariff($actor, $tenant->id, $input);
                        break;
                    case 'reconcile':
                        $input['usage_ids'] = preg_split('/[\s,]+/', trim((string) ($input['usage_ids_text'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
                        $input['usage_microusd'] = $this->decimal($input['usage_usd'] ?? '', 6);
                        $input['storage_microusd'] = $this->decimal($input['storage_usd'] ?? '', 6);
                        $billing->reconcile($actor, $tenant->id, $input);
                        break;
                    case 'preview': $billing->preview($actor, $tenant->id, $input); break;
                    case 'draft': $billing->sendDraft($actor, $tenant->id, $request->integer('preview_id'), $input); break;
                    default: abort(422);
                }
            } catch (\Throwable $error) {
                if ($error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $error->getStatusCode() === 403) abort(403);
                // Provider responses and evidence references must not enter old-input or logs.
                return redirect()->route('clubunio.platform.ai-billing', ['tenant'=>$tenant->id,'month'=>$month])->with('notice', trans('ai_platform.billing.failed'));
            }
            return redirect()->route('clubunio.platform.ai-billing', ['tenant'=>$tenant->id,'month'=>$month])->with('notice', trans('ai_platform.saved'));
        }
        $report = $billing->report($actor, $tenant->id, $month);
        return response()->view('clubunio.platform.ai-billing', compact('actor','tenant','month','report'))->header('Cache-Control','private, no-store');
    }

    private function decimal(mixed $value, int $places): int
    {
        abort_unless(is_scalar($value) && preg_match('/\A\d{1,7}(?:\.\d{1,'.$places.'})?\z/D', (string) $value), 422);
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');
        return (int) $whole * (10 ** $places) + (int) str_pad($fraction, $places, '0');
    }
}
