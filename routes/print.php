<?php

use App\Http\Controllers\PrintController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:sell')->prefix('print')->name('print.')->group(function () {
    Route::get('/contracts/{contract}', [PrintController::class, 'contract'])->whereNumber('contract')->name('contracts');
    Route::get('/receipts/{operation}', [PrintController::class, 'receipt'])->whereNumber('operation')->name('receipts');
});
