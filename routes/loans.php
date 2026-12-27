<?php

use App\Livewire\Loans\BorrowerFormPage;
use App\Livewire\Loans\BorrowerPage;
use App\Livewire\Loans\EditLendingCollectionPage;
use App\Livewire\Loans\EditLendingPage;
use App\Livewire\Loans\LendPage;
use App\Livewire\Loans\LentPage;
use App\Livewire\Loans\MoneyBackPage;
use Illuminate\Support\Facades\Route;

Route::prefix('loans/lent')->name('loans.lent')->middleware('can:owner')->group(function () {
    Route::livewire('/', LentPage::class);
    Route::livewire('/new', LendPage::class)->name('.new');
    Route::livewire('/receive', MoneyBackPage::class)->name('.receive');
    Route::livewire('/borrowers/{borrower}', BorrowerPage::class)->whereNumber('borrower')->name('.borrowers.show');
    Route::livewire('/borrowers/{borrower}/edit', BorrowerFormPage::class)->whereNumber('borrower')->name('.borrowers.edit');
    Route::livewire('/lendings/{lending}', EditLendingPage::class)->whereNumber('lending')->name('.lendings.edit');
    Route::livewire('/back/{lendingCollection}', EditLendingCollectionPage::class)->whereNumber('lendingCollection')->name('.back.edit');
});
