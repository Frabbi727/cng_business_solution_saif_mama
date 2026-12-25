<?php

use App\Livewire\Parts\BuyPage;
use App\Livewire\Parts\EditPartsPurchasePage;
use App\Livewire\Parts\PartPage;
use App\Livewire\Parts\StockPage;
use Illuminate\Support\Facades\Route;

Route::prefix('parts')->name('parts.')->group(function () {
    Route::livewire('/stock', StockPage::class)->name('stock');
    Route::livewire('/stock/{part}', PartPage::class)->whereNumber('part')->name('stock.show');

    Route::middleware('can:owner')->group(function () {
        Route::livewire('/buy', BuyPage::class)->name('buy');
        Route::livewire('/purchases/{purchase}', EditPartsPurchasePage::class)->whereNumber('purchase')->name('purchases.edit');
    });
});
