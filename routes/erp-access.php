<?php

use App\ClubUnio\Http\ErpAccessController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:clubunio','throttle:60,1'])->group(function () {
    Route::get('/integrations/erpnext/access',[ErpAccessController::class,'index'])->name('clubunio.erp-access');
    Route::post('/integrations/erpnext/access',[ErpAccessController::class,'save'])->name('clubunio.erp-access.save');
});
