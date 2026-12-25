<?php

use App\Livewire\Parts\BuyPage;
use App\Livewire\Parts\CountPage;
use App\Livewire\Parts\CountsPage;
use App\Livewire\Parts\EditPartAdjustmentPage;
use App\Livewire\Parts\EditPartEventPage;
use App\Livewire\Parts\EditPartReturnPage;
use App\Livewire\Parts\EditPartSalePage;
use App\Livewire\Parts\EditPartsPurchasePage;
use App\Livewire\Parts\EditSupplierReturnPage;
use App\Livewire\Parts\NewSupplierReturnPage;
use App\Livewire\Parts\PartFormPage;
use App\Livewire\Parts\PartPage;
use App\Livewire\Parts\ReturnPage;
use App\Livewire\Parts\ReturnsPage;
use App\Livewire\Parts\SalePage;
use App\Livewire\Parts\SalesPage;
use App\Livewire\Parts\SellPage;
use App\Livewire\Parts\StockPage;
use App\Livewire\Parts\SupplierReturnsPage;
use Illuminate\Support\Facades\Route;

Route::prefix('parts')->name('parts.')->group(function () {
    Route::livewire('/sell', SellPage::class)->name('sell');
    Route::livewire('/sales', SalesPage::class)->name('sales');
    Route::livewire('/sales/{partSale}', SalePage::class)->whereNumber('partSale')->name('sales.show');
    Route::livewire('/stock', StockPage::class)->name('stock');
    Route::livewire('/stock/{part}', PartPage::class)->whereNumber('part')->name('stock.show');

    Route::middleware('can:owner')->group(function () {
        Route::livewire('/sales/{partSale}/edit', EditPartSalePage::class)->whereNumber('partSale')->name('sales.edit');
        Route::livewire('/stock/new', PartFormPage::class)->name('stock.new');
        Route::livewire('/stock/{part}/edit', PartFormPage::class)->whereNumber('part')->name('stock.edit');
        Route::livewire('/returns', ReturnsPage::class)->name('returns');
        Route::livewire('/returns/new', ReturnPage::class)->name('returns.new');
        Route::livewire('/returns/{partReturn}', EditPartReturnPage::class)->whereNumber('partReturn')->name('returns.edit');
        Route::livewire('/supplier-returns', SupplierReturnsPage::class)->name('supplier-returns');
        Route::livewire('/supplier-returns/new', NewSupplierReturnPage::class)->name('supplier-returns.new');
        Route::livewire('/supplier-returns/{supplierReturn}', EditSupplierReturnPage::class)->whereNumber('supplierReturn')->name('supplier-returns.edit');
        Route::livewire('/count', CountsPage::class)->name('count');
        Route::livewire('/count/new', CountPage::class)->name('count.new');
        Route::livewire('/count/{partAdjustment}', EditPartAdjustmentPage::class)->whereNumber('partAdjustment')->name('count.edit');
        Route::livewire('/buy', BuyPage::class)->name('buy');
        Route::livewire('/purchases/{purchase}', EditPartsPurchasePage::class)->whereNumber('purchase')->name('purchases.edit');
        Route::livewire('/events/{type}/{id}', EditPartEventPage::class)->whereNumber('id')->name('events.edit');
    });
});
