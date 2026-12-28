<?php

use App\Enums\LoanEntryType;
use App\Livewire\Loans\AddLoanPage;
use App\Livewire\Loans\BorrowerFormPage;
use App\Livewire\Loans\BorrowerPage;
use App\Livewire\Loans\EditLendingCollectionPage;
use App\Livewire\Loans\EditLendingPage;
use App\Livewire\Loans\EditLoanEntryPage;
use App\Livewire\Loans\EditLoanPage;
use App\Livewire\Loans\LendingWaivePage;
use App\Livewire\Loans\LendPage;
use App\Livewire\Loans\LentPage;
use App\Livewire\Loans\LoanEntryPage;
use App\Livewire\Loans\LoanPage;
use App\Livewire\Loans\LoanPlanPage;
use App\Livewire\Loans\LoansPage;
use App\Livewire\Loans\MoneyBackPage;
use Illuminate\Support\Facades\Route;

Route::prefix('loans/taken')->name('loans.taken')->middleware('can:owner')->group(function () {
    Route::livewire('/', LoansPage::class);
    Route::livewire('/new', AddLoanPage::class)->name('.new');
    Route::livewire('/{loan}', LoanPage::class)->whereNumber('loan')->name('.show');
    Route::livewire('/{loan}/edit', EditLoanPage::class)->whereNumber('loan')->name('.edit');
    Route::livewire('/{loan}/plan', LoanPlanPage::class)->whereNumber('loan')->name('.plan');

    foreach (['pay' => LoanEntryType::Repaid, 'take' => LoanEntryType::Taken, 'interest' => LoanEntryType::Interest, 'waive' => LoanEntryType::Waived] as $page => $type) {
        Route::livewire('/{loan}/'.$page, LoanEntryPage::class)->whereNumber('loan')->defaults('type', $type->value)->name('.'.$page);
    }

    Route::livewire('/entries/{loanEntry}', EditLoanEntryPage::class)->whereNumber('loanEntry')->name('.entries.edit');
});

Route::prefix('loans/lent')->name('loans.lent')->middleware('can:owner')->group(function () {
    Route::livewire('/', LentPage::class);
    Route::livewire('/new', LendPage::class)->name('.new');
    Route::livewire('/receive', MoneyBackPage::class)->name('.receive');
    Route::livewire('/borrowers/{borrower}', BorrowerPage::class)->whereNumber('borrower')->name('.borrowers.show');
    Route::livewire('/borrowers/{borrower}/edit', BorrowerFormPage::class)->whereNumber('borrower')->name('.borrowers.edit');
    Route::livewire('/lendings/{lending}', EditLendingPage::class)->whereNumber('lending')->name('.lendings.edit');
    Route::livewire('/lendings/{lending}/waive', LendingWaivePage::class)->whereNumber('lending')->name('.lendings.waive');
    Route::livewire('/back/{lendingCollection}', EditLendingCollectionPage::class)->whereNumber('lendingCollection')->name('.back.edit');
});
