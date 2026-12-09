<?php

use App\ClubUnio\Http\{PlatformOnboardingController,RequirePlatformAdministrator};
use Illuminate\Support\Facades\Route;

Route::post('/platform/tenants/{id}/onboarding/documents',[PlatformOnboardingController::class,'document'])
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class,'throttle:10,1'])
    ->name('clubunio.platform.onboarding.document');
