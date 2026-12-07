<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Integrations\IntegrationCatalog;
use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Integrations\PaymentRouting;
use App\ClubUnio\Integrations\Payments\RaiseNowDevelopmentSimulation;
use App\ClubUnio\Integrations\Payments\SaferpayDevelopmentSimulation;
use App\ClubUnio\Integrations\Payments\SaferpayPaymentSimulation;
use App\ClubUnio\Integrations\Payments\PaymentEventsDevelopmentSimulation;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Integrations\Payments\Sandbox\{SandboxGate, SandboxConnectionService, SandboxTransportException};
use Illuminate\Validation\ValidationException;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

final class PlatformIntegrationsController
{
    public function savePaymentRouting(Request $request, int $id)
    {
        abort_if($request->has('mode') && !in_array($request->input('mode'), ['simulation', 'sandbox'], true), 422);
        abort_if(array_diff(array_keys($request->except('_token')), ['purpose', 'online_mode', 'connection_id', 'revision', 'reason', 'mode']), 422);
        $actor = $request->user(PlatformOidcController::guard($request));
        app(PaymentRouting::class)->save($actor, $id, $request->only('purpose', 'online_mode', 'connection_id', 'revision', 'reason', 'mode'));

        return redirect()->route('clubunio.platform.integrations', $id)->with('payment_routing_saved', true);
    }

    public function saveSandbox(Request $request, int $id)
    {
        abort_if(array_diff(array_keys($request->except('_token')), ['provider', 'mode', 'status', 'revision', 'reason', 'credentials']), 422);
        $actor = $request->user(PlatformOidcController::guard($request));
        try {
            app(SandboxConnectionService::class)->save($actor, $id, $request->only('provider', 'mode', 'status', 'revision', 'reason', 'credentials'));
        } catch (ValidationException $error) {
            return redirect()->route('clubunio.platform.integrations', $id)->withErrors($error->errors())
                ->withInput($request->only('provider', 'mode', 'status', 'revision', 'reason'));
        } catch (SandboxTransportException $error) {
            return redirect()->route('clubunio.platform.integrations', $id)
                ->withErrors(['sandbox' => trans('payment_sandbox.verification_failed')])
                ->withInput($request->only('provider', 'mode', 'status', 'revision', 'reason'));
        }
        return redirect()->route('clubunio.platform.integrations', $id)->with('sandbox_saved', true);
    }

    public function replayPaymentEvent(Request $request, int $id, int $event)
    {
        abort_if(array_diff(array_keys($request->except('_token')), ['reason']), 422);
        $data = $request->validate(['reason' => 'required|string|min:10|max:500']);
        app(PaymentEventsDevelopmentSimulation::class)->replay($request->user(PlatformOidcController::guard($request)), $id, $event, $data['reason']);

        return redirect()->route('clubunio.platform.integrations', $id)->with('payment_event_replayed', true);
    }

    public function simulatePaymentEvents(Request $request, int $id)
    {
        abort_if(array_diff(array_keys($request->except('_token')), ['provider', 'scenario']), 422);
        $data = $request->validate(['provider' => 'required|string|in:stripe,payrexx',
            'scenario' => ['required', 'string', Rule::in(PaymentEventsDevelopmentSimulation::SCENARIOS)]]);
        $actor = $request->user(PlatformOidcController::guard($request));
        $result = app(PaymentEventsDevelopmentSimulation::class)->run($actor, $id, $data['provider'], $data['scenario']);

        return redirect()->route('clubunio.platform.integrations', $id)->with('payment_events_preview', $result);
    }

    public function simulateRaiseNow(Request $request, int $id)
    {
        abort_if(array_diff(array_keys($request->except('_token')), ['scenario']), 422);
        $data = $request->validate(['scenario' => 'required|in:pending,redirect,succeeded,failed']);
        $actor = $request->user(PlatformOidcController::guard($request));
        $result = app(RaiseNowDevelopmentSimulation::class)
            ->run($actor, $id, $data['scenario']);

        return redirect()->route('clubunio.platform.integrations', $id)->with('integration_preview', $result);
    }

    public function simulateSaferpay(Request $request, int $id)
    {
        abort_if(array_diff(array_keys($request->except('_token')), ['scenario']), 422);
        $data = $request->validate(['scenario' => ['required', Rule::in(SaferpayPaymentSimulation::SCENARIOS)]]);
        $actor = $request->user(PlatformOidcController::guard($request));
        $result = app(SaferpayDevelopmentSimulation::class)->run($actor, $id, $data['scenario']);

        return redirect()->route('clubunio.platform.integrations', $id)->with('saferpay_preview', $result);
    }

    public function __invoke(Request $request, int $id, IntegrationConnections $service, IntegrationCatalog $catalog)
    {
        abort_unless($service->available(), 404);
        $actor = $request->user(PlatformOidcController::guard($request));
        app(PlatformAdministrationService::class)->authorize($actor);
        $tenant = Tenant::findOrFail($id);
        $installed = $service->installed();
        if ($request->isMethod('POST')) {
            abort_unless($installed, 503);
            $service->save($actor, $id, $request->only('provider', 'mode', 'status', 'revision', 'reason'));

            return redirect()->route('clubunio.platform.integrations', $id)->with('integration_saved', true);
        }
        $providers = $catalog->all();
        $connections = $installed ? IntegrationConnection::where('tenant_id', $id)->where('mode', 'simulation')->get()->keyBy('provider') : collect();
        $paymentRouting = app(PaymentRouting::class)->configuration($id);
        $paymentEventsInstalled = $installed && app(PaymentIdentityStore::class)->installed();
        $paymentEventCounts = [];
        $paymentEventRows = [];
        if ($paymentEventsInstalled) {
            foreach (['stripe', 'payrexx'] as $provider) {
                $query = DB::connection('clubunio')->table('clubora.integration_payment_events')
                    ->where('tenant_id', $id)->where('provider', $provider)->where('mode', 'simulation');
                $paymentEventCounts[$provider] = ['total' => (clone $query)->count(),
                    'review' => (clone $query)->where('status', 'review')->count(),
                    'pending' => (clone $query)->whereIn('status', ['pending', 'processing', 'retry'])->count()];
                $paymentEventRows[$provider] = (clone $query)->orderByDesc('id')->limit(10)->get(['id', 'status', 'attempts']);
            }
        }

        $sandboxAvailable = $paymentEventsInstalled && app(SandboxGate::class)->enabled();
        $sandboxConnections = $sandboxAvailable ? app(SandboxConnectionService::class)->configuration($id) : [];
        $sandboxRouting = $sandboxAvailable ? app(PaymentRouting::class)->configuration($id, 'sandbox') : null;

        return response()->view('clubunio.platform.integrations', compact('actor', 'tenant', 'providers', 'connections', 'installed', 'paymentRouting', 'paymentEventsInstalled', 'paymentEventCounts', 'paymentEventRows', 'sandboxAvailable', 'sandboxConnections', 'sandboxRouting'))
            ->header('Cache-Control', 'private, no-store');
    }
}
