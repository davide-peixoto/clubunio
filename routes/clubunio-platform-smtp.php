<?php

use App\ClubUnio\Http\{PlatformSmtpController,RequirePlatformAdministrator};
use Illuminate\Support\Facades\Route;

Route::middleware(RequirePlatformAdministrator::class)->group(function () {
    Route::get('/platform/tenants/{id}/smtp',[PlatformSmtpController::class,'show'])->whereNumber('id')->name('clubunio.platform.smtp');
    Route::post('/platform/tenants/{id}/smtp',[PlatformSmtpController::class,'save'])->whereNumber('id')->middleware('throttle:10,1')->name('clubunio.platform.smtp.save');
});
