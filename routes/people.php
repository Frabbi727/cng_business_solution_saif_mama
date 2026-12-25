<?php

use App\Livewire\People\CustomerAdvancePage;
use App\Livewire\People\CustomerFormPage;
use App\Livewire\People\CustomerPage;
use App\Livewire\People\CustomersPage;
use App\Livewire\People\EditCustomerAdvancePage;
use App\Livewire\People\SupplierFormPage;
use App\Livewire\People\SupplierPage;
use App\Livewire\People\SuppliersPage;
use Illuminate\Support\Facades\Route;

Route::prefix('people')->name('people.')->group(function () {
    Route::livewire('/customers', CustomersPage::class)->name('customers');
    Route::livewire('/customers/new', CustomerFormPage::class)->name('customers.new');
    Route::livewire('/customers/{customer}', CustomerPage::class)->whereNumber('customer')->name('customers.show');
    Route::livewire('/customers/{customer}/advance', CustomerAdvancePage::class)->whereNumber('customer')->name('customers.advance');

    Route::middleware('can:owner')->group(function () {
        Route::livewire('/advances/{customerAdvance}', EditCustomerAdvancePage::class)->whereNumber('customerAdvance')->name('advances.edit');
        Route::livewire('/suppliers', SuppliersPage::class)->name('suppliers');
        Route::livewire('/customers/{customer}/edit', CustomerFormPage::class)->whereNumber('customer')->name('customers.edit');
        Route::livewire('/suppliers/new', SupplierFormPage::class)->name('suppliers.new');
        Route::livewire('/suppliers/{supplier}/edit', SupplierFormPage::class)->whereNumber('supplier')->name('suppliers.edit');
        Route::livewire('/suppliers/{supplier}', SupplierPage::class)->whereNumber('supplier')->name('suppliers.show');
    });
});
