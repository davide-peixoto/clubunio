<?php
use App\ClubUnio\Http\{ErpMasterController,RequirePlatformAdministrator};
use Illuminate\Support\Facades\Route;
Route::match(['get','post'],'/platform/tenants/{id}/erp-master',ErpMasterController::class)
    ->whereNumber('id')->middleware([RequirePlatformAdministrator::class,'throttle:20,1'])
    ->name('clubunio.platform.erp-master');
