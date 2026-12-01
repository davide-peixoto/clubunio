<?php

use App\ClubUnio\Http\PlatformMonitoringIngestController;
use Illuminate\Support\Facades\Route;

Route::post('/platform-monitoring/ingest',PlatformMonitoringIngestController::class)->middleware('throttle:120,1')->name('clubunio.platform.monitoring.ingest');
