<?php

use App\ClubUnio\Http\ErpClubGateway;
use Illuminate\Support\Facades\Route;

Route::post('clubunio/erp-sites/{tenant}/authorize',[ErpClubGateway::class,'authorizeSite'])
    ->whereNumber('tenant')->middleware('throttle:120,1')->name('clubunio.erp.authorize');
