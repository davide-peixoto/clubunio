<?php

use App\ClubUnio\Http\{PlatformMonitoringController,RequirePlatformAdministrator};
use Illuminate\Support\Facades\Route;

Route::middleware(RequirePlatformAdministrator::class)->prefix('platform/monitoring')->group(function () {
    Route::get('/',[PlatformMonitoringController::class,'show'])->name('clubunio.platform.monitoring');
    Route::get('/data',[PlatformMonitoringController::class,'data'])->middleware('throttle:60,1')->name('clubunio.platform.monitoring.data');
    Route::post('/alerts/{id}/ack',[PlatformMonitoringController::class,'acknowledge'])->whereNumber('id')->middleware('throttle:30,1')->name('clubunio.platform.monitoring.ack');
});
