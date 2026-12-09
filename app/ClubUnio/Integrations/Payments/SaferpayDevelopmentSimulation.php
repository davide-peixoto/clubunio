<?php

namespace App\ClubUnio\Integrations\Payments;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Central synthetic CHF 10 lifecycle preview; no invoice or network access. */
final class SaferpayDevelopmentSimulation
{
    public function run(Account $actor, int $tenantId, string $scenario): array
    {
        $connections = app(IntegrationConnections::class);
        abort_unless($connections->simulationsAvailable(), 404);
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless($connections->installed(), 503);
        abort_unless(in_array($scenario, SaferpayPaymentSimulation::SCENARIOS, true), 422);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $scenario) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $connection = IntegrationConnection::where('tenant_id', $tenantId)->where('provider', 'saferpay')
                ->where('mode', 'simulation')->where('status', 'ready')->lockForUpdate()->first();
            abort_unless($connection, 409, trans('integrations.saferpay_preview.connection_required'));
            $context = ['mode' => 'simulation', 'tenant_id' => $tenantId, 'connection_id' => (int) $connection->id,
                'invoice_id' => 1, 'amount_minor' => 1000, 'currency' => 'CHF', 'reference' => 'dev-saferpay-'.Str::uuid()];
            $fixture = app(SaferpayPaymentSimulation::class)->run($context, $scenario);
            abort_unless(($fixture['simulation'] ?? false) === true && ($fixture['status'] ?? null) === 'pending'
                && ($fixture['checkout_url'] ?? null) === null, 409);
            // Only allowlisted summary values leave the laboratory, never step payloads or tokens.
            $summary = ['simulation' => true, 'status' => 'pending', 'scenario' => $scenario,
                'provider_status' => $fixture['provider_status'], 'payment_status' => $fixture['payment_status'],
                'step_count' => count($fixture['steps']), 'amount_minor' => 1000, 'currency' => 'CHF',
                'reference' => $context['reference'], 'checkout_url' => null];
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.simulate',
                'details' => json_encode(['provider' => 'saferpay', 'connection_id' => $connection->id] + $summary, JSON_THROW_ON_ERROR),
            ]);

            return $summary;
        });
    }
}
