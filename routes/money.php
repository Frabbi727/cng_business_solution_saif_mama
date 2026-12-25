<?php

use App\Livewire\Money\AccountFormPage;
use App\Livewire\Money\AccountsPage;
use App\Livewire\Money\DayClosePage;
use App\Livewire\Money\EditEntryPage;
use App\Livewire\Money\EditSupplierPaymentPage;
use App\Livewire\Money\EntriesPage;
use App\Livewire\Money\OwnerMoneyPage;
use App\Livewire\Money\PayPage;
use App\Livewire\Money\ReceivePage;
use App\Livewire\Money\StatementPage;
use App\Livewire\Money\TransferPage;
use Illuminate\Support\Facades\Route;

Route::livewire('/money/receive', ReceivePage::class)->name('money.receive');

Route::middleware('can:owner')->prefix('money')->name('money.')->group(function () {
    Route::livewire('/accounts', AccountsPage::class)->name('accounts');
    Route::livewire('/accounts/new', AccountFormPage::class)->name('accounts.new');
    Route::livewire('/accounts/{moneyAccount}/edit', AccountFormPage::class)->whereNumber('moneyAccount')->name('accounts.edit');
    Route::livewire('/accounts/{moneyAccount}', StatementPage::class)->whereNumber('moneyAccount')->name('accounts.statement');
    Route::livewire('/entries', EntriesPage::class)->name('entries');
    Route::livewire('/pay', PayPage::class)->name('pay');
    Route::livewire('/supplier-payments/{supplierPayment}', EditSupplierPaymentPage::class)->whereNumber('supplierPayment')->name('supplier-payments.edit');
    Route::livewire('/entries/{moneyEntry}', EditEntryPage::class)->whereNumber('moneyEntry')->name('entries.edit');
    Route::livewire('/day-close', DayClosePage::class)->name('day-close');
    Route::livewire('/owner', OwnerMoneyPage::class)->name('owner');
    Route::livewire('/transfer', TransferPage::class)->name('transfer');
});
