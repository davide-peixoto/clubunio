<?php

use App\ClubUnio\Http\{PlatformOnboardingController,RequirePlatformAdministrator};
use Illuminate\Support\Facades\Route;

Route::prefix('platform/tenants/{id}/onboarding')->whereNumber('id')->middleware(RequirePlatformAdministrator::class)->group(function () {
    Route::get('/',[PlatformOnboardingController::class,'show'])->name('clubunio.platform.onboarding');
    Route::match(['get','post'],'/erpnext',\App\ClubUnio\Http\PlatformErpSetupController::class)
        ->middleware('throttle:30,1')->name('clubunio.platform.erp-setup');
    Route::post('/',[PlatformOnboardingController::class,'save'])->name('clubunio.platform.onboarding.save');
    Route::get('/templates/{kind}',[PlatformOnboardingController::class,'template'])->name('clubunio.platform.onboarding.template');
    Route::post('/imports',[PlatformOnboardingController::class,'upload'])->middleware('throttle:10,1')->name('clubunio.platform.onboarding.upload');
    Route::post('/imports/{batch}/apply',[PlatformOnboardingController::class,'apply'])->whereUuid('batch')->middleware('throttle:5,1')->name('clubunio.platform.onboarding.apply');
    Route::get('/imports/{batch}/errors',[PlatformOnboardingController::class,'errors'])->whereUuid('batch')->name('clubunio.platform.onboarding.errors');
    Route::post('/mapping',[PlatformOnboardingController::class,'suggest'])->middleware('throttle:3,1')->name('clubunio.platform.onboarding.suggest');
});
