<?php

use App\ClubUnio\Services\ClubhouseMenuImports;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('clubunio:clubhouse-imports {--tenant=} {--limit=1}', function () {
    if (! in_array(DB::connection('clubunio')->getDatabaseName(), ['clubunio_dev', 'clubunio_stage'], true)) {
        $this->error('Clubhouse import worker is limited to reviewed DEV/Stage databases.');

        return 1;
    }
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
    $tenant = $this->option('tenant');
    if ($limit === false || $limit < 1 || $limit > 20 || ($tenant !== null && ! preg_match('/^[1-9][0-9]*$/D', $tenant))) {
        return 1;
    }
    $processed = 0;
    while ($processed < $limit && app(ClubhouseMenuImports::class)->processNext($tenant === null ? null : (int) $tenant)) {
        $processed++;
    }
    $this->info('Processed: '.$processed);

    return 0;
})->purpose('Process bounded durable clubhouse imports without automatic paid retries');

\Illuminate\Support\Facades\Schedule::command('clubunio:clubhouse-imports --limit=1')
    ->everyMinute()->withoutOverlapping(5)
    ->when(fn () => in_array(DB::connection('clubunio')->getDatabaseName(), ['clubunio_dev', 'clubunio_stage'], true));
