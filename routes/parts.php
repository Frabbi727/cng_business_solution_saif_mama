<?php

use App\Livewire\Parts\PartPage;
use App\Livewire\Parts\StockPage;
use Illuminate\Support\Facades\Route;

Route::prefix('parts')->name('parts.')->group(function () {
    Route::livewire('/stock', StockPage::class)->name('stock');
    Route::livewire('/stock/{part}', PartPage::class)->whereNumber('part')->name('stock.show');
});
