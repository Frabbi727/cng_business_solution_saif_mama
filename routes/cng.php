<?php

use App\Livewire\Cng\BuyPage;
use App\Livewire\Cng\ContractPage;
use App\Livewire\Cng\ContractsPage;
use App\Livewire\Cng\EditContractEventPage;
use App\Livewire\Cng\EditContractPage;
use App\Livewire\Cng\EditPurchasePage;
use App\Livewire\Cng\EditUnitCostPage;
use App\Livewire\Cng\SellPage;
use App\Livewire\Cng\StockPage;
use App\Livewire\Cng\UnitCostPage;
use App\Livewire\Cng\UnitPage;
use Illuminate\Support\Facades\Route;

Route::prefix('cng')->name('cng.')->group(function () {
    Route::livewire('/sell', SellPage::class)->name('sell');
    Route::livewire('/contracts', ContractsPage::class)->name('contracts');
    Route::livewire('/contracts/{contract}', ContractPage::class)->whereNumber('contract')->name('contracts.show');
    Route::livewire('/stock', StockPage::class)->name('stock');
    Route::livewire('/stock/{cngUnit}', UnitPage::class)->whereNumber('cngUnit')->name('stock.show');

    Route::middleware('can:owner')->group(function () {
        Route::livewire('/buy', BuyPage::class)->name('buy');
        Route::livewire('/stock/{cngUnit}/cost', UnitCostPage::class)->whereNumber('cngUnit')->name('stock.cost');
        Route::livewire('/purchases/{purchase}', EditPurchasePage::class)->whereNumber('purchase')->name('purchases.edit');
        Route::livewire('/contracts/{contract}/edit', EditContractPage::class)->whereNumber('contract')->name('contracts.edit');
        Route::livewire('/events/{type}/{id}', EditContractEventPage::class)->whereNumber('id')->name('events.edit');
        Route::livewire('/costs/{cngUnitCost}', EditUnitCostPage::class)->whereNumber('cngUnitCost')->name('costs.edit');
    });
});
