<?php

namespace App\Console\Commands;

use App\ClubUnio\Models\{Account, Tenant};
use App\ClubUnio\Services\SfvPlanningService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class SfvScheduleUpdateCommand extends Command
{
    protected $signature = 'clubunio:sfv-schedule-update {tenant} {actor} {--past=14} {--days=120}';

    public function getDescription(): string { return trans('sfv_jobs.description'); }

    public function handle(SfvPlanningService $service): int
    {
        $data = validator(['tenant' => $this->argument('tenant'), 'actor' => $this->argument('actor'),
            'past' => $this->option('past'), 'days' => $this->option('days')],
            ['tenant' => 'required|integer|min:1', 'actor' => 'required|integer|min:1',
                'past' => 'required|integer|min:0|max:31', 'days' => 'required|integer|min:1|max:155'])->validate();
        if ($data['past'] + $data['days'] > 186) return self::INVALID;
        $lock = Cache::lock('clubunio:sfv-schedule:'.$data['tenant'], 300);
        if (! $lock->get()) {
            $this->line(json_encode(['state' => 'skipped_busy']));
            return self::SUCCESS;
        }
        try {
            $actor = Account::whereKey($data['actor'])->where('active', true)->where('api_only', false)->firstOrFail();
            $tenant = Tenant::findOrFail($data['tenant']);
            $today = now('Europe/Zurich')->toImmutable()->startOfDay();
            $count = $service->refreshNow($actor, $tenant, ['from' => $today->subDays((int) $data['past'])->toDateString(),
                'to' => $today->addDays((int) $data['days'])->toDateString()]);
            $this->line(json_encode(['state' => 'completed', 'tenant_id' => (int) $tenant->id, 'matches' => $count], JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->line(json_encode(['state' => 'failed', 'tenant_id' => (int) $data['tenant'],
                'error_class' => class_basename($error)]));
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
