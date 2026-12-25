<?php

use App\Livewire\Expenses\AdvancePage;
use App\Livewire\Expenses\EditAdvancePage;
use App\Livewire\Expenses\EditExpensePage;
use App\Livewire\Expenses\EditExpensePaymentPage;
use App\Livewire\Expenses\ExpensesPage;
use App\Livewire\Expenses\FixedExpenseFormPage;
use App\Livewire\Expenses\MonthlyPage;
use App\Livewire\Expenses\NewPage;
use App\Livewire\Expenses\StaffFormPage;
use App\Livewire\Expenses\StaffMemberPage;
use App\Livewire\Expenses\StaffPage;
use App\Livewire\Expenses\UnpaidPage;
use Illuminate\Support\Facades\Route;

Route::prefix('expenses')->name('expenses.')->middleware('can:owner')->group(function () {
    Route::livewire('/', ExpensesPage::class)->name('list');
    Route::livewire('/new', NewPage::class)->name('new');
    Route::livewire('/monthly', MonthlyPage::class)->name('monthly');
    Route::livewire('/monthly/new', FixedExpenseFormPage::class)->name('monthly.new');
    Route::livewire('/monthly/{recurringExpense}/edit', FixedExpenseFormPage::class)->whereNumber('recurringExpense')->name('monthly.edit');
    Route::livewire('/unpaid', UnpaidPage::class)->name('unpaid');
    Route::livewire('/staff', StaffPage::class)->name('staff');
    Route::livewire('/staff/new', StaffFormPage::class)->name('staff.new');
    Route::livewire('/staff/{staff}/edit', StaffFormPage::class)->whereNumber('staff')->name('staff.edit');
    Route::livewire('/staff/{staff}', StaffMemberPage::class)->whereNumber('staff')->name('staff.show');
    Route::livewire('/advances/new', AdvancePage::class)->name('advances.new');
    Route::livewire('/advances/{staffAdvance}', EditAdvancePage::class)->whereNumber('staffAdvance')->name('advances.edit');
    Route::livewire('/payments/{expensePayment}', EditExpensePaymentPage::class)->whereNumber('expensePayment')->name('payments.edit');
    Route::livewire('/{expense}', EditExpensePage::class)->whereNumber('expense')->name('edit');
});
