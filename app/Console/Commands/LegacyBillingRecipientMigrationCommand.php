<?php

namespace App\Console\Commands;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\LegacyBillingRecipientMigrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Log, Validator};
use Illuminate\Support\Str;

final class LegacyBillingRecipientMigrationCommand extends Command
{
    protected $signature = 'clubunio:legacy-billing-recipients {tenant} {account} {--after=0} {--limit=100} {--apply} {--plan-hash=}';

    public function getDescription(): string { return trans('billing_recipients.migration.description'); }

    public function handle(LegacyBillingRecipientMigrationService $service): int
    {
        $tenant = (int) $this->argument('tenant'); $account = (int) $this->argument('account');
        try {
            $data = Validator::make(['tenant' => $this->argument('tenant'), 'account' => $this->argument('account'),
                'after' => $this->option('after'), 'limit' => $this->option('limit')],
                ['tenant' => 'required|integer|min:1', 'account' => 'required|integer|min:1', 'after' => 'required|integer|min:0', 'limit' => 'required|integer|min:1|max:100'],
                ['*' => trans('billing_recipients.migration.invalid_input')])->validate();
            if ($this->option('apply') && ! preg_match('/^[a-f0-9]{64}$/D', (string) $this->option('plan-hash'))) {
                $this->error(trans('billing_recipients.migration.apply_requires_hash')); return self::INVALID;
            }
            $actor = Account::findOrFail($account); $club = Tenant::findOrFail($tenant);
            $result = $this->option('apply')
                ? $service->apply($actor, $club, (string) $this->option('plan-hash'), (int) $data['after'], (int) $data['limit'])
                : $service->preview($actor, $club, (int) $data['after'], (int) $data['limit']);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            return $result['counts']['conflict'] ? self::FAILURE : self::SUCCESS;
        } catch (\Illuminate\Validation\ValidationException $error) {
            foreach (array_unique(array_merge(...array_values($error->errors()))) as $message) $this->error($message);
            return self::INVALID;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->error(trans('billing_recipients.migration.unauthorized')); return self::FAILURE;
        } catch (\Throwable $error) {
            $reference = (string) Str::uuid();
            Log::warning('clubunio.billing_recipient_migration.failed', ['reference' => $reference, 'tenant_id' => $tenant,
                'account_id' => $account, 'exception' => $error::class]);
            $this->error(trans('billing_recipients.migration.failed', ['reference' => $reference]));
            return self::FAILURE;
        }
    }
}
