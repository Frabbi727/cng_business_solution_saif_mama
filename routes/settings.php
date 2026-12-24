<?php

use App\Livewire\Settings\ListsPage;
use App\Livewire\Settings\MoneyRulesPage;
use App\Livewire\Settings\ShopPage;
use App\Livewire\Settings\UsersPage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:owner')->prefix('settings')->name('settings.')->group(function () {
    Route::livewire('/shop', ShopPage::class)->name('shop');
    Route::livewire('/lists', ListsPage::class)->name('lists');
    Route::livewire('/users', UsersPage::class)->name('users');
    Route::livewire('/money-rules', MoneyRulesPage::class)->name('money');
});
