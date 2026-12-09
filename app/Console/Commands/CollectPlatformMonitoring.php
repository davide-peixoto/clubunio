<?php

namespace App\Console\Commands;

use App\ClubUnio\Services\{PlatformMonitoring,PlatformTelemetryCollector};
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class CollectPlatformMonitoring extends Command
{
    protected $signature='clubunio:platform-monitor {operation=collect : collect, evaluate or prune} {--environment=}';
    protected $description='Collect bounded local platform telemetry and evaluate persistent owner alerts';

    public function handle(PlatformMonitoring $monitoring,PlatformTelemetryCollector $collector): int
    {
        $environment=$this->option('environment')?:config('clubunio-monitoring.environment');
        if (!config('clubunio-monitoring.enabled') || !in_array($environment,['dev','stage','prod'],true)
            || $environment!==config('clubunio-monitoring.environment')
            || \Illuminate\Support\Facades\DB::connection('clubunio')->getDatabaseName()!==config('clubunio-monitoring.database')
            || !$monitoring->ready()) return self::FAILURE;
        $source=(string)config('clubunio-monitoring.local_source');
        $spec=$monitoring->source($source);
        if ($spec['environment']!==$environment || $spec['kind']!=='local') return self::FAILURE;
        try {
            switch ($this->argument('operation')) {
                case 'collect':
                    $monitoring->record($source,['id'=>(string)Str::uuid(),'observed_at'=>now()->toIso8601String(),'metrics'=>$collector->collect()]);
                    $monitoring->evaluateStale(); break;
                case 'evaluate': $monitoring->evaluateStale(); break;
                case 'prune': $monitoring->prune(); break;
                default: return self::FAILURE;
            }
        } catch (\Throwable) {
            // Do not print DB/transport errors which might contain infrastructure details.
            $this->error('MONITOR_COLLECTION_FAILED'); return self::FAILURE;
        }
        $this->info('MONITOR_OK'); return self::SUCCESS;
    }
}
