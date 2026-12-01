<?php

namespace App\ClubUnio\Mobile;

use Illuminate\Support\Facades\Route;

final class MobileMaterialInventoryRoutes
{
    public static function register(): void
    {
        Route::prefix('material-inventory')->name('material-inventory.')->group(function () {
            Route::get('/', [MobileMaterialInventoryController::class, 'index'])->name('index');
            Route::get('receipts/{receipt}', [MobileMaterialInventoryController::class, 'receipt'])->whereNumber('receipt')->name('receipts.show');
            Route::get('receipts/{receipt}/pdf', [MobileMaterialInventoryController::class, 'receiptPdf'])->whereNumber('receipt')->name('receipts.pdf');
            Route::post('receipts/{receipt}/confirm', [MobileMaterialInventoryController::class, 'confirmReceipt'])->whereNumber('receipt')->name('receipts.confirm');
            Route::post('legacy-review', [MobileMaterialInventoryController::class, 'stageLegacy'])->name('legacy-review.stage');
            Route::post('legacy-review/{review}/resolve', [MobileMaterialInventoryController::class, 'resolveLegacy'])->whereNumber('review')->name('legacy-review.resolve');
            Route::get('historical-receipts/{source}/{receipt}/pdf', [MobileMaterialInventoryController::class, 'historicalReceiptPdf'])->whereIn('source', ['receipt', 'legacy'])->whereNumber('receipt')->name('historical-receipts.pdf');
            Route::post('dress-transfers', [MobileMaterialInventoryController::class, 'dressTransfer'])->name('dress-transfers');
            foreach (['articles' => 'article', 'dress-sets' => 'dressSet', 'locations' => 'location', 'lookups' => 'lookup'] as $path => $method) {
                Route::post($path, [MobileMaterialInventoryController::class, $method])->name($path.'.create');
                Route::patch($path.'/{record}', [MobileMaterialInventoryController::class, $method])->whereNumber('record')->name($path.'.update');
            }
            foreach (['receive' => 'receive', 'transfer' => 'transfer', 'return' => 'returnMaterial', 'dispose' => 'dispose', 'stocktakes' => 'stocktake', 'season-close' => 'closeSeason'] as $path => $method) {
                Route::post($path, [MobileMaterialInventoryController::class, $method])->name($path);
            }
        });
    }
}
