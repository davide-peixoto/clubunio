<?php

use App\ClubUnio\Http\PlatformSubscriptionsController;
use App\ClubUnio\Http\RequirePlatformAdministrator;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')->middleware(RequirePlatformAdministrator::class)->group(function () {
    Route::get('/subscriptions',[PlatformSubscriptionsController::class,'index'])->name('clubunio.platform.subscriptions');
    Route::get('/tenants/{id}/subscription',[PlatformSubscriptionsController::class,'show'])->whereNumber('id')->name('clubunio.platform.subscription');
    Route::post('/tenants/{id}/subscription',[PlatformSubscriptionsController::class,'save'])->whereNumber('id')->middleware('throttle:30,1')->name('clubunio.platform.subscription.save');
    Route::post('/tenants/{id}/subscription/preview',[PlatformSubscriptionsController::class,'preview'])->whereNumber('id')->middleware('throttle:20,1')->name('clubunio.platform.subscription.preview');
    Route::post('/tenants/{id}/subscription/previews/{preview}',[PlatformSubscriptionsController::class,'payment'])->whereNumber('id')->whereNumber('preview')->middleware('throttle:20,1')->name('clubunio.platform.subscription.payment');
});
