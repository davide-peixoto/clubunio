<?php

use App\ClubUnio\Http\{PlatformProvisioningController,RequirePlatformAdministrator,BindTenantDomain};
use Illuminate\Support\Facades\Route;

Route::prefix('platform/tenants/{id}')->whereNumber('id')->middleware(RequirePlatformAdministrator::class)->group(function () {
    Route::get('/provisioning',[PlatformProvisioningController::class,'show'])->name('clubunio.platform.provisioning');
    Route::post('/domain-plans',[PlatformProvisioningController::class,'create'])->middleware('throttle:10,1')->block(60,5)->name('clubunio.platform.domain-plans.create');
    Route::post('/domain-plans/{plan}/steps',[PlatformProvisioningController::class,'step'])->whereUuid('plan')->middleware('throttle:20,1')->block(60,5)->name('clubunio.platform.domain-plans.step');
    Route::post('/provider-checks',[PlatformProvisioningController::class,'check'])->middleware('throttle:10,1')->block(60,5)->name('clubunio.platform.provider-checks');
});
// Fixed read-only challenge endpoint: no account/member data and no redirects.
// It must be reachable before a newly verified host is activated in the resolver.
Route::get('/.well-known/clubunio-binding/{plan}',[PlatformProvisioningController::class,'proof'])->whereUuid('plan')
    ->withoutMiddleware(BindTenantDomain::class)->middleware('throttle:30,1')->name('clubunio.provisioning.proof');
