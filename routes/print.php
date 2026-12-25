<?php

use App\Enums\Report;
use App\Http\Controllers\PrintController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:sell')->prefix('print')->name('print.')->group(function () {
    Route::get('/contracts/{contract}', [PrintController::class, 'contract'])->whereNumber('contract')->name('contracts');
    Route::get('/part-sales/{partSale}', [PrintController::class, 'partSale'])->whereNumber('partSale')->name('part-sales');
    Route::get('/part-returns/{partReturn}', [PrintController::class, 'partReturn'])->whereNumber('partReturn')->name('part-returns');
    Route::get('/receipts/{operation}', [PrintController::class, 'receipt'])->whereNumber('operation')->name('receipts');
    Route::get('/part-labels/{part}', [PrintController::class, 'partLabels'])->whereNumber('part')->name('part-labels');
    Route::get('/cng-labels/{cngUnit}', [PrintController::class, 'cngLabels'])->whereNumber('cngUnit')->name('cng-labels');
    Route::get('/reports/{report}', [PrintController::class, 'report'])->middleware('can:owner')->whereIn('report', Report::cases())->name('reports');
});

Route::get('/export/reports/{report}', [PrintController::class, 'exportReport'])->middleware('can:owner')->whereIn('report', Report::cases())->name('export.reports');
