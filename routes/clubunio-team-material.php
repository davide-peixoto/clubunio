<?php

use App\ClubUnio\Mobile\MobileMiddleware;
use App\ClubUnio\Mobile\TeamMaterialController;
use Illuminate\Support\Facades\Route;

// Load once alongside routes/mobile.php, with the same outer API middleware.
Route::prefix('mobile/v1/clubs/{tenant}/teams/{team}/materials')->whereNumber(['tenant', 'team'])
    ->middleware(MobileMiddleware::class)->name('clubunio.mobile.team-material.')->group(function () {
        Route::get('/', [TeamMaterialController::class, 'index'])->name('index');
        Route::post('/', [TeamMaterialController::class, 'save'])->name('create');
        Route::get('/carryover-preview', [TeamMaterialController::class, 'preview'])->name('preview');
        Route::post('/carryover', [TeamMaterialController::class, 'carryover'])->name('carryover');
        Route::patch('/{material}', [TeamMaterialController::class, 'save'])->whereNumber('material')->name('update');
        Route::post('/{material}/{operation}', [TeamMaterialController::class, 'action'])->whereNumber('material')
            ->whereIn('operation', ['issue', 'return', 'loss', 'damage', 'replacement'])->name('action');
    });
