<?php

namespace App\Console\Commands;

use App\ClubUnio\Integrations\Payments\Sandbox\SandboxGate;
use App\ClubUnio\Integrations\Payments\Sandbox\SandboxPaymentReconciler;
use Illuminate\Console\Command;

final class ProcessSandboxPaymentEvents extends Command
{
    protected $signature = 'clubunio:payment-sandbox:process {--tenant=} {--limit=50}';
    protected $description = 'Reconcile verified sandbox payment hints without settling invoices';

    public function handle(SandboxGate $gate, SandboxPaymentReconciler $worker): int
    {
        $tenant = $this->option('tenant');
        $limit = $this->option('limit');
        if (! $gate->enabled() || ! ctype_digit((string) $limit) || (int) $limit < 1 || (int) $limit > 100
            || ($tenant !== null && (! ctype_digit((string) $tenant) || (int) $tenant < 1))) {
            $this->error('sandbox_worker_unavailable_or_invalid_options');
            return self::FAILURE;
        }
        $results = $worker->batch($tenant === null ? null : (int) $tenant, (int) $limit);
        $this->line(json_encode(['processed_accounts' => count($results), 'statuses' => array_count_values(array_column($results, 'status'))], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
