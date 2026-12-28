<?php

use App\Livewire\Settings\BackupPage;
use App\Livewire\Settings\ListItemFormPage;
use App\Livewire\Settings\ListsPage;
use App\Livewire\Settings\MoneyRulesPage;
use App\Livewire\Settings\ShopPage;
use App\Livewire\Settings\UserFormPage;
use App\Livewire\Settings\UsersPage;
use Illuminate\Support\Facades\Route;

Route::middleware('can:owner')->prefix('settings')->name('settings.')->group(function () {
    Route::livewire('/shop', ShopPage::class)->name('shop');
    Route::livewire('/lists', ListsPage::class)->name('lists');
    Route::livewire('/lists/{list}/new', ListItemFormPage::class)->name('lists.new');
    Route::livewire('/lists/{list}/{item}/edit', ListItemFormPage::class)->whereNumber('item')->name('lists.edit');
    Route::livewire('/users', UsersPage::class)->name('users');
    Route::livewire('/users/new', UserFormPage::class)->name('users.new');
    Route::livewire('/users/{user}/edit', UserFormPage::class)->whereNumber('user')->name('users.edit');
    Route::livewire('/money-rules', MoneyRulesPage::class)->name('money');
    Route::livewire('/backup', BackupPage::class)->name('backup');
});
