<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Payments\PaymentEventProcessor;
use App\ClubUnio\Integrations\Payments\PaymentIdentityStore;
use Illuminate\Console\Command;
use Throwable;

final class ProcessPaymentEvents extends Command
{
    protected $signature = 'clubunio:payment-events:process {--tenant=} {--limit=50}';

    public function getDescription(): string
    {
        return trans('integrations.events.worker_description');
    }

    public function handle(): int
    {
        $tenant = $this->option('tenant');
        $limit = $this->option('limit');
        if (($tenant !== null && (! ctype_digit((string) $tenant) || (int) $tenant < 1))
            || ! ctype_digit((string) $limit) || (int) $limit < 1 || (int) $limit > 100) {
            $this->error(trans('integrations.events.invalid_worker_options'));

            return self::INVALID;
        }
        $store = app(PaymentIdentityStore::class);
        if (! $store->available() || ! $store->installed()) {
            $this->error(trans('integrations.events.worker_unavailable'));

            return self::FAILURE;
        }
        $processed = 0;
        try {
            $accounts = $store->accountsForProcessing($tenant === null ? null : (int) $tenant, 100);
            do {
                $progress = false;
                foreach ($accounts as $account) {
                    if (! in_array($account['provider'], ['stripe', 'payrexx'], true)) {
                        continue;
                    }
                    $scope = ['mode' => 'simulation', 'tenant_id' => (int) $account['tenant_id'], 'connection_id' => (int) $account['connection_id']];
                    $result = app(PaymentEventProcessor::class)->processOne($scope, (int) $account['id']);
                    if (($result['status'] ?? null) !== 'idle') {
                        $processed++;
                        $progress = true;
                    }
                    if ($processed >= (int) $limit) {
                        break;
                    }
                }
            } while ($progress && $processed < (int) $limit);
        } catch (Throwable) {
            $this->error(trans('integrations.events.worker_failed'));

            return self::FAILURE;
        }
        $this->info(trans('integrations.events.worker_result', ['count' => $processed]));

        return self::SUCCESS;
    }
}
