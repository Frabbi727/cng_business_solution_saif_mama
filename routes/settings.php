<?php

use App\Livewire\Settings\ListsPage;
use App\Livewire\Settings\MoneyRulesPage;
use App\Livewire\Settings\ShopPage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:owner')->prefix('settings')->name('settings.')->group(function () {
    Route::livewire('/shop', ShopPage::class)->name('shop');
    Route::livewire('/lists', ListsPage::class)->name('lists');
    Route::livewire('/money-rules', MoneyRulesPage::class)->name('money');
});
