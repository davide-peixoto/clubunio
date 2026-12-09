<?php

namespace App\Console\Commands;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Tenant;
use App\ClubUnio\Services\ContributionBexioAdjustmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ReconcileContributionAdjustment extends Command
{
    protected $signature = 'clubunio:reconcile-contribution-adjustment {tenant} {account} {operation} {--execute-pending}';

    public function getDescription(): string
    {
        return trans('contribution_decisions.reconcile_command');
    }

    public function handle(ContributionBexioAdjustmentService $service): int
    {
        try {
            $args = Validator::make($this->arguments(), ['tenant' => 'required|integer|min:1',
                'account' => 'required|integer|min:1', 'operation' => 'required|integer|min:1'])->validate();
            $tenant = Tenant::findOrFail($args['tenant']);
            $actor = Account::findOrFail($args['account']);
            $invoice = $this->option('execute-pending')
                ? $service->execute($actor, $tenant, (int) $args['operation'])
                : $service->reconcile($actor, $tenant, (int) $args['operation']);
            $this->line(json_encode(['invoice_id' => (int) $invoice->id, 'reconciled' => true], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (ValidationException $e) {
            foreach (collect($e->errors())->flatten()->unique() as $message) {
                $this->error($message);
            }

            return self::INVALID;
        } catch (\Throwable) {
            $this->error(trans('contribution_decisions.reconcile_failed'));

            return self::FAILURE;
        }
    }
}
