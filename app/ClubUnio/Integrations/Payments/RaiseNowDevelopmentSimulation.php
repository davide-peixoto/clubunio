<?php

namespace App\ClubUnio\Integrations\Payments;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Central, synthetic CHF 10 preview. No invoice, banking data or network transport. */
final class RaiseNowDevelopmentSimulation
{
    public function run(Account $actor, int $tenantId, string $scenario): array
    {
        $connections = app(IntegrationConnections::class);
        abort_unless($connections->simulationsAvailable(), 404);
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless($connections->installed(), 503);
        abort_unless(in_array($scenario, ['pending', 'redirect', 'succeeded', 'failed'], true), 422);

        return DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $scenario) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $connection = IntegrationConnection::where('tenant_id', $tenantId)->where('provider', 'raisenow')
                ->where('mode', 'simulation')->where('status', 'ready')->lockForUpdate()->first();
            abort_unless($connection, 409, trans('integrations.preview_connection_required'));
            $context = ['mode' => 'simulation', 'tenant_id' => $tenantId, 'connection_id' => (int) $connection->id,
                'invoice_id' => 1, 'amount_minor' => 1000, 'currency' => 'CHF', 'reference' => 'dev-init-'.Str::uuid()];
            $initialization = app(RaiseNowInitialization::class);
            $fixture = app(PaymentAdapterRegistry::class)->simulateInitialization('raisenow', $context, $initialization->syntheticProfile($context), $scenario);
            $uuid = $fixture['response']['objects']['payment_uuid'];
            $snapshot = (new RaiseNowAdapter)->fixture($context);
            $snapshot['uuid'] = $uuid;
            $snapshot['last_status'] = $fixture['provider_status'];
            $transport = new RaiseNowFixtureTransport([
                ['request_method' => 'POST', 'request_path' => '/oauth2/token', 'status' => 200,
                    'json' => ['token_type' => 'Bearer', 'expires_in' => 3600, 'access_token' => 'fixture-token-'.$connection->id.'-'.$connection->revision]],
                ['request_method' => 'POST', 'request_path' => '/payments', 'status' => 200, 'json' => $fixture['response']],
                ['request_method' => 'GET', 'request_path' => '/payments/'.$uuid, 'status' => 200, 'json' => $snapshot],
            ]);
            $client = new RaiseNowOfflineClient($transport, app('cache.store'));
            $authContext = ['mode' => 'simulation', 'tenant_id' => $tenantId, 'connection_id' => (int) $connection->id,
                'credential_version' => (int) $connection->revision];
            $credentials = ['client_id' => 'fixture-client-'.$tenantId.'-'.$connection->id,
                'client_secret' => 'fixture-secret-'.$tenantId.'-'.$connection->id.'-'.$connection->revision];
            $response = $client->request($authContext, $credentials, [
                'method' => 'POST', 'path' => '/payments', 'body' => $fixture['request']['body'],
            ]);
            abort_unless($response['status_code'] === 200, 409);
            $validated = $initialization->validateResponse($context, $response['data']);
            $read = $client->request($authContext, $credentials, ['method' => 'GET', 'path' => '/payments/'.$uuid]);
            abort_unless($read['status_code'] === 200 && ($read['data']['uuid'] ?? null) === $uuid, 409);
            app(PaymentAdapterRegistry::class)->simulateSnapshot('raisenow', $context, $read['data']);
            // Only safe summary fields leave the laboratory; never requests, tokens or provider URLs.
            $summary = ['simulation' => true, 'scenario' => $scenario, 'provider_status' => $validated['provider_status'],
                'action_type' => $validated['action_type'], 'amount_minor' => 1000, 'currency' => 'CHF',
                'reference' => $context['reference'], 'checkout_url' => null];
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.simulate',
                'details' => json_encode(['provider' => 'raisenow', 'connection_id' => $connection->id] + $summary, JSON_THROW_ON_ERROR),
            ]);

            return $summary;
        });
    }
}
