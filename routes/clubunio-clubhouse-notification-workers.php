<?php

use App\ClubUnio\Services\ClubhouseRequestNotifications;
use Illuminate\Support\Facades\{Artisan, DB, Schedule};

Artisan::command('clubunio:clubhouse-notifications {tenant_id?} {--limit=20} {--tenants=20}', function () {
    $rawTenant = $this->argument('tenant_id');
    $tenant = $rawTenant === null ? null : filter_var($rawTenant, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
    $tenantLimit = filter_var($this->option('tenants'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
    if ($tenant === false || $limit === false || $tenantLimit === false) throw new InvalidArgumentException('Positive tenant and bounded limits required');
    $db = DB::connection('clubunio');
    if ($db->getDriverName() !== 'pgsql' || ! in_array($db->getDatabaseName(), ['clubunio_dev', 'clubunio_stage'], true)) {
        throw new LogicException('Clubhouse notification worker is DEV/Stage only');
    }
    if ($db->selectOne('SELECT current_database() AS name')->name !== $db->getDatabaseName()) {
        throw new LogicException('Clubhouse notification database identity mismatch');
    }
    $service = app(ClubhouseRequestNotifications::class);
    $result = $tenant === null ? $service->replayAll($limit, $tenantLimit) : $service->replay($tenant, $limit, microtime(true) + 45);
    $this->line(json_encode($result, JSON_THROW_ON_ERROR));
    return $result['failed'] > 0 ? 1 : 0;
});

Schedule::command('clubunio:clubhouse-notifications --limit=20 --tenants=20')->everyMinute()->withoutOverlapping(30)
    ->when(fn () => config('database.connections.clubunio.driver') === 'pgsql'
        && in_array(config('database.connections.clubunio.database'), ['clubunio_dev', 'clubunio_stage'], true));
