<?php

use App\Livewire\Money\AccountsPage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:owner')->prefix('money')->name('money.')->group(function () {
    Route::livewire('/accounts', AccountsPage::class)->name('accounts');
});
