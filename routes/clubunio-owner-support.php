<?php

use App\ClubUnio\Http\OwnerSupportController;
use App\ClubUnio\Http\RequirePlatformAdministrator;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')->middleware(RequirePlatformAdministrator::class)->group(function () {
    Route::post('/tenants/{id}/support', [OwnerSupportController::class, 'start'])->whereNumber('id')
        ->middleware('throttle:10,1')->block(10, 10)->name('clubunio.platform.owner-support.start');
});
// Remains reachable after administrator revocation so the browser can leave support mode.
Route::post('/platform/support/stop', [OwnerSupportController::class, 'stop'])
    ->block(10, 10)->name('clubunio.platform.owner-support.stop');
