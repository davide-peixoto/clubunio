<?php

namespace App\Console\Commands;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\BillingReviewRemediationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Log, Validator};
use Illuminate\Support\Str;

final class BillingReviewRemediationCommand extends Command
{
    protected $signature = 'clubunio:remediate-billing-reviews {tenant} {account} {status} {--members=} {--apply} {--plan-hash=}';

    public function getDescription(): string { return trans('billing_recipients.remediation.description'); }

    public function handle(BillingReviewRemediationService $service): int
    {
        try {
            $data = Validator::make(['tenant' => $this->argument('tenant'), 'account' => $this->argument('account'), 'status' => $this->argument('status')],
                ['tenant' => 'required|integer|min:1', 'account' => 'required|integer|min:1', 'status' => 'required|integer|min:1'])->validate();
            $raw = (string) $this->option('members');
            $ids = $raw === '' ? [] : explode(',', $raw);
            if (count($ids) > 100 || array_filter($ids, fn ($id) => ! preg_match('/^[1-9][0-9]*$/D', $id))) {
                $this->error(trans('billing_recipients.remediation.invalid_input')); return self::INVALID;
            }
            $ids = array_map('intval', $ids);
            $actor = Account::findOrFail($data['account']); $tenant = Tenant::findOrFail($data['tenant']);
            $result = $this->option('apply')
                ? $service->apply($actor, $tenant, (int) $data['status'], $ids, (string) $this->option('plan-hash'))
                : $service->preview($actor, $tenant, (int) $data['status'], $ids);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Illuminate\Validation\ValidationException $error) {
            foreach (array_unique(array_merge(...array_values($error->errors()))) as $message) $this->error($message);
            return self::INVALID;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->error(trans('billing_recipients.remediation.unauthorized')); return self::FAILURE;
        } catch (\Throwable $error) {
            $reference = (string) Str::uuid();
            Log::warning('clubunio.billing_review_remediation.failed', ['reference' => $reference, 'exception' => $error::class]);
            $this->error(trans('billing_recipients.migration.failed', ['reference' => $reference])); return self::FAILURE;
        }
    }
}
