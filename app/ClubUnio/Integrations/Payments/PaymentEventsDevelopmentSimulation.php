<?php

namespace App\ClubUnio\Integrations\Payments;

use App\ClubUnio\Integrations\IntegrationConnection;
use App\ClubUnio\Integrations\IntegrationConnections;
use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\PlatformAdministrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Durable synthetic deliveries only; each receipt commits before the worker starts. */
final class PaymentEventsDevelopmentSimulation
{
    public const SCENARIOS = ['paid', 'duplicate', 'out_of_order', 'retry', 'unmapped'];

    public function run(Account $actor, int $tenantId, string $provider, string $scenario): array
    {
        abort_unless(app(IntegrationConnections::class)->simulationsAvailable(), 404);
        app(PlatformAdministrationService::class)->authorize($actor);
        abort_unless(app(PaymentIdentityStore::class)->installed(), 503);
        abort_unless(in_array($provider, ['stripe', 'payrexx'], true) && in_array($scenario, self::SCENARIOS, true), 422);
        [$scope, $account, $transaction] = DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $provider) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $connection = IntegrationConnection::where('tenant_id', $tenantId)->where('provider', $provider)
                ->where('mode', 'simulation')->where('status', 'ready')->lockForUpdate()->first();
            abort_unless($connection, 409, trans('integrations.events.connection_required'));
            $scope = ['mode' => 'simulation', 'tenant_id' => $tenantId, 'connection_id' => (int) $connection->id];
            $context = $scope + ['invoice_id' => 1, 'reference' => 'dev-events-'.Str::uuid(), 'amount_minor' => 1000, 'currency' => 'CHF'];
            $store = app(PaymentIdentityStore::class);
            $externalAccount = app(PaymentEventFixtures::class)->externalAccount($provider, $scope);
            try {
                $configured = $store->activeAccount($scope);
                $account = $store->bindAccount($scope, $externalAccount);
            } catch (\LogicException) {
                abort(409, trans('integrations.events.account_conflict'));
            }
            abort_if($configured !== null && $configured['external_account_id'] !== $externalAccount, 409, trans('integrations.events.account_conflict'));
            $adapter = $provider === 'stripe' ? StripeAdapter::class : PayrexxAdapter::class;
            $transaction = $store->registerTransaction($scope, (int) $account['id'], [
                'reference' => $context['reference'], 'amount_minor' => 1000, 'currency' => 'CHF',
                'external_checkout_id' => $adapter::checkoutId($context), 'external_payment_id' => $adapter::paymentId($context),
                'origin' => 'development_fixture',
            ]);

            return [$scope, $account, $transaction];
        });
        $store = app(PaymentIdentityStore::class);
        $fixtures = app(PaymentEventFixtures::class);
        $processor = app(PaymentEventProcessor::class);
        $secret = 'fixture-signing-'.hash('sha256', $scope['tenant_id'].':'.$account['id']);
        $now = time();
        $receipts = [];
        $deliver = function (array $mapped, string $state, string $delivery) use ($scope, $account, $provider, $secret, $now, $fixtures, &$receipts): int {
            $wire = $fixtures->signedEvent($provider, $account, $mapped, $state, $secret, $now, $delivery);
            $receipt = app(PaymentEventIngress::class)->receive($scope, (int) $account['id'], $wire['raw_body'], $wire['signature'], $secret, $now);
            $receipts[] = (int) $receipt['event_id'];

            return (int) $receipt['event_id'];
        };
        if ($scenario !== 'retry') {
            $store->setFixtureSnapshot($scope, (int) $transaction['id'], $fixtures->snapshot($provider, $transaction, 'paid'));
        }
        if ($scenario === 'out_of_order') {
            $old = $deliver($transaction, 'pending', 'old');
            $new = $deliver($transaction, 'paid', 'new');
            $processor->processOne($scope, (int) $account['id'], $new);
            $processor->processOne($scope, (int) $account['id'], $old);
        } elseif ($scenario === 'unmapped') {
            $unknown = $transaction;
            $kind = $provider === 'stripe' ? 'checkout' : 'payment';
            $unknown['external_'.$kind.'_id'] = $provider === 'stripe' ? 'cs_test_unmapped_'.$account['id'] : '2147483647';
            abort_unless($store->resolve($scope, (int) $account['id'], $kind, $unknown['external_'.$kind.'_id']) === null, 409);
            $event = $deliver($unknown, 'paid', 'unmapped');
            $processor->processOne($scope, (int) $account['id'], $event);
        } else {
            $event = $deliver($transaction, 'paid', 'current');
            if ($scenario === 'duplicate') {
                $deliver($transaction, 'paid', 'current');
            }
            $processor->processOne($scope, (int) $account['id'], $event);
            if ($scenario === 'duplicate') {
                $deliver($transaction, 'paid', 'current');
                $processor->processOne($scope, (int) $account['id'], $event);
            } elseif ($scenario === 'retry') {
                // Leave the retry due time intact. A subsequent worker run can now recover.
                $store->setFixtureSnapshot($scope, (int) $transaction['id'], $fixtures->snapshot($provider, $transaction, 'paid'));
            }
        }
        $current = $store->transaction($scope, (int) $transaction['id']);
        $events = DB::connection('clubunio')->table('clubora.integration_payment_events')->where('tenant_id', $tenantId)
            ->where('account_id', $account['id'])->whereIn('id', array_unique($receipts))->orderByDesc('id')->get();
        $summary = ['simulation' => true, 'status' => 'pending', 'provider' => $provider, 'scenario' => $scenario,
            'reference' => $transaction['reference'], 'payment_state' => $current['state'],
            'event_count' => $events->count(), 'delivery_count' => (int) $events->sum('delivery_count'),
            'event_status' => $events->first()?->status ?? 'pending', 'amount_minor' => 1000, 'currency' => 'CHF', 'checkout_url' => null];
        DB::connection('clubunio')->table('clubora.platform_changes')->insert([
            'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.simulate_events',
            'details' => json_encode(['account_id' => $account['id'], 'connection_id' => $scope['connection_id']] + $summary, JSON_THROW_ON_ERROR),
        ]);

        return $summary;
    }

    public function replay(Account $actor, int $tenantId, int $eventId, string $reason): void
    {
        abort_unless(app(IntegrationConnections::class)->simulationsAvailable(), 404);
        abort_unless(app(PaymentIdentityStore::class)->available(), 404);
        app(PlatformAdministrationService::class)->authorize($actor);
        validator(['reason' => $reason], ['reason' => 'required|string|min:10|max:500'])->validate();
        DB::connection('clubunio')->transaction(function () use ($actor, $tenantId, $eventId, $reason) {
            app(PlatformAdministrationService::class)->authorize($actor, true);
            Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $event = DB::connection('clubunio')->table('clubora.integration_payment_events')
                ->where('tenant_id', $tenantId)->where('id', $eventId)->where('mode', 'simulation')->first();
            abort_unless($event, 404);
            $scope = ['tenant_id' => $tenantId, 'connection_id' => (int) $event->connection_id, 'mode' => 'simulation'];
            try {
                app(PaymentIdentityStore::class)->withAccount($scope, (int) $event->account_id, function () use ($scope, $eventId) {
                    // Match the worker's connection -> account -> event lock order.
                    $fresh = DB::connection('clubunio')->table('clubora.integration_payment_events')
                        ->where('tenant_id', $scope['tenant_id'])->where('connection_id', $scope['connection_id'])
                        ->where('id', $eventId)->lockForUpdate()->first();
                    abort_unless($fresh && in_array($fresh->provider, ['stripe', 'payrexx'], true)
                        && in_array($fresh->status, ['retry', 'review'], true), 409);
                    app(PaymentEventInbox::class)->replay($scope, $eventId);
                });
            } catch (\LogicException) {
                abort(409, trans('integrations.events.connection_required'));
            }
            DB::connection('clubunio')->table('clubora.platform_changes')->insert([
                'actor_id' => $actor->id, 'tenant_id' => $tenantId, 'action' => 'integration.replay_events',
                'details' => json_encode(['provider' => $event->provider, 'event_id' => $eventId, 'connection_id' => $event->connection_id,
                    'simulation' => true, 'reason' => $reason], JSON_THROW_ON_ERROR),
            ]);
        });
    }
}
