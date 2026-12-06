<?php
use App\ClubUnio\Http\{PlatformIntegrationsController, RequirePlatformAdministrator};
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'POST'], '/platform/tenants/{id}/integrations', PlatformIntegrationsController::class)
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations');

Route::post('/platform/tenants/{id}/integrations/raisenow/simulation', [PlatformIntegrationsController::class, 'simulateRaiseNow'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations.raisenow-simulation');
