<?php

use App\ClubUnio\Http\{ErpClubGateway, RequirePlatformAdministrator, UseActiveTenant};
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Support\Facades\Route;

Route::post('/platform/tenants/{tenant}/erp-license',[ErpClubGateway::class,'license'])
    ->whereNumber('tenant')->middleware([RequirePlatformAdministrator::class,'throttle:20,1'])->name('clubunio.erp.license');
Route::middleware(['auth:clubunio',SetUpPanel::class.':clubunio',UseActiveTenant::class,'throttle:30,1'])->group(function () {
    Route::post('/integrations/erpnext/roles',[ErpClubGateway::class,'assign'])->name('clubunio.erp.assign');
    Route::get('/integrations/erpnext/open',[ErpClubGateway::class,'open'])->name('clubunio.erp.open');
});
