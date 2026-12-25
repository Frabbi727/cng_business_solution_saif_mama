<?php

use App\Livewire\People\CustomerAdvancePage;
use App\Livewire\People\CustomerPage;
use App\Livewire\People\CustomersPage;
use App\Livewire\People\EditCustomerAdvancePage;
use App\Livewire\People\SupplierPage;
use App\Livewire\People\SuppliersPage;
use Illuminate\Support\Facades\Route;

Route::prefix('people')->name('people.')->group(function () {
    Route::livewire('/customers', CustomersPage::class)->name('customers');
    Route::livewire('/customers/{customer}', CustomerPage::class)->whereNumber('customer')->name('customers.show');
    Route::livewire('/customers/{customer}/advance', CustomerAdvancePage::class)->whereNumber('customer')->name('customers.advance');

    Route::middleware('can:owner')->group(function () {
        Route::livewire('/advances/{customerAdvance}', EditCustomerAdvancePage::class)->whereNumber('customerAdvance')->name('advances.edit');
        Route::livewire('/suppliers', SuppliersPage::class)->name('suppliers');
        Route::livewire('/suppliers/{supplier}', SupplierPage::class)->whereNumber('supplier')->name('suppliers.show');
    });
});
