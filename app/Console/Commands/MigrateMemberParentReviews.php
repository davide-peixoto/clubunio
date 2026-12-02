<?php
namespace App\Console\Commands;
use App\ClubUnio\Models\{Account,Tenant};
use App\ClubUnio\Services\MemberParentReviewMigration;
use Illuminate\Console\Command;
final class MigrateMemberParentReviews extends Command
{
    protected $signature='clubunio:migrate-member-parent-reviews {tenant} {actor} {--apply} {--plan-hash=}';
    protected $description='Migrate remaining reviewed member parent contacts with the approved recipient fallback.';
    public function handle(MemberParentReviewMigration $migration): int
    {
        if($this->option('apply')&&!$this->option('plan-hash'))return self::INVALID;
        $result=$migration->run(Account::findOrFail((int)$this->argument('actor')),Tenant::findOrFail((int)$this->argument('tenant')),$this->option('apply')?(string)$this->option('plan-hash'):null);
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));return self::SUCCESS;
    }
}
