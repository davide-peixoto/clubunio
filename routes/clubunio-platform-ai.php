<?php

use App\ClubUnio\Http\{PlatformAiWorkspaceController, RequirePlatformAdministrator};
use App\ClubUnio\Http\PlatformAiBillingController;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')->middleware(RequirePlatformAdministrator::class)->group(function () {
    Route::get('/ai', [PlatformAiWorkspaceController::class, 'index'])->name('clubunio.platform.ai-workspace');
    Route::post('/ai/policy', [PlatformAiWorkspaceController::class, 'policy'])->middleware('throttle:30,1')->name('clubunio.platform.ai-policy');
    Route::post('/ai/provider', [PlatformAiWorkspaceController::class, 'provider'])->middleware('throttle:10,1')->name('clubunio.platform.ai-provider');
    Route::match(['get','post'], '/tenants/{tenant}/ai-billing', PlatformAiBillingController::class)->whereNumber('tenant')->middleware('throttle:30,1')->name('clubunio.platform.ai-billing');
});
