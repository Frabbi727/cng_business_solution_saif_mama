<?php

use App\Enums\Report;
use App\Livewire\Reports\ProfitPage;
use App\Livewire\Reports\ReportPage;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->middleware('can:owner')->group(function () {
    Route::livewire('/profit', ProfitPage::class)->name('profit');

    foreach (Report::cases() as $report) {
        if ($report !== Report::Profit) {
            Route::livewire('/'.$report->value, ReportPage::class)->defaults('report', $report->value)->name($report->value);
        }
    }
});
