<?php
use App\ClubUnio\Http\{PlatformIntegrationsController, RequirePlatformAdministrator};
use Illuminate\Support\Facades\Route;

Route::post('/platform/tenants/{id}/integrations/accounting/adopt', [PlatformIntegrationsController::class, 'adoptAccounting'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:10,1'])
    ->name('clubunio.platform.integrations.accounting-adopt');

Route::post('/platform/tenants/{id}/integrations/payment-routing', [PlatformIntegrationsController::class, 'savePaymentRouting'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations.payment-routing');

Route::post('/platform/tenants/{id}/integrations/events/simulation', [PlatformIntegrationsController::class, 'simulatePaymentEvents'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations.events-simulation');

Route::post('/platform/tenants/{id}/integrations/events/{event}/replay', [PlatformIntegrationsController::class, 'replayPaymentEvent'])
    ->whereNumber(['id', 'event'])->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations.events-replay');

Route::match(['GET', 'POST'], '/platform/tenants/{id}/integrations', PlatformIntegrationsController::class)
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations');

Route::post('/platform/tenants/{id}/integrations/raisenow/simulation', [PlatformIntegrationsController::class, 'simulateRaiseNow'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations.raisenow-simulation');

Route::post('/platform/tenants/{id}/integrations/saferpay/simulation', [PlatformIntegrationsController::class, 'simulateSaferpay'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:20,1'])
    ->name('clubunio.platform.integrations.saferpay-simulation');

Route::post('/platform/tenants/{id}/integrations/sandbox', [PlatformIntegrationsController::class, 'saveSandbox'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class, 'throttle:10,1'])
    ->name('clubunio.platform.integrations.sandbox');
