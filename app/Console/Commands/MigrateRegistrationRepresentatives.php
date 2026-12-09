<?php
namespace App\Console\Commands;
use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\RegistrationRepresentativeMigration;
use Illuminate\Console\Command;
final class MigrateRegistrationRepresentatives extends Command
{
    protected $signature = 'clubunio:migrate-registration-representatives {tenant} {actor} {--apply} {--plan-hash=}';
    protected $description = 'Preview or apply encrypted registration contact migration; no login grants or messages.';
    public function handle(RegistrationRepresentativeMigration $migration): int
    {
        if ($this->option('apply') && ! $this->option('plan-hash')) return self::INVALID;
        $result = $migration->run(Account::findOrFail((int) $this->argument('actor')), Tenant::findOrFail((int) $this->argument('tenant')),
            $this->option('apply') ? (string) $this->option('plan-hash') : null);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR)); return self::SUCCESS;
    }
}
