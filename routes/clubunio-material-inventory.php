<?php

use App\ClubUnio\Http\UseActiveTenant;
use App\ClubUnio\Services\MaterialInventoryService;
use Filament\Facades\Filament;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/material-inventory/receipts/{receipt}/pdf', function (Request $request, int $receipt) {
    return app(MaterialInventoryService::class)->receiptPdf($request->user('clubunio'), Filament::getTenant(), $receipt);
})->whereNumber('receipt')->middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class])->name('clubunio.material-inventory.receipt.pdf');

Route::get('/material-inventory/historical-receipts/{source}/{receipt}/pdf', function (Request $request, string $source, int $receipt) {
    return app(MaterialInventoryService::class)->historicalReceiptPdf($request->user('clubunio'), Filament::getTenant(), $source, $receipt, $request->boolean('original'));
})->whereIn('source', ['receipt', 'legacy'])->whereNumber('receipt')
    ->middleware(['auth:clubunio', SetUpPanel::class.':clubunio', UseActiveTenant::class])->name('clubunio.material-inventory.history');
