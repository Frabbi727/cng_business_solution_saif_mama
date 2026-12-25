<?php

use App\Livewire\Reports\ProfitPage;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->middleware('can:owner')->group(function () {
    Route::livewire('/profit', ProfitPage::class)->name('profit');
});
