<?php
namespace App\Console\Commands;
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\BillingReviewRules;
use Illuminate\Console\Command;
final class ApplyBillingReviewRules extends Command
{
    protected $signature='clubunio:apply-billing-review-rules {tenant} {actor} {--apply} {--plan-hash=}';
    protected $description='Apply explicitly approved company/adult migration review rules without messages.';
    public function handle(BillingReviewRules $rules): int
    {
        if($this->option('apply')&&!$this->option('plan-hash'))return self::INVALID;
        $result=$rules->run(Account::findOrFail((int)$this->argument('actor')),Tenant::findOrFail((int)$this->argument('tenant')),$this->option('apply')?(string)$this->option('plan-hash'):null);
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));return self::SUCCESS;
    }
}
