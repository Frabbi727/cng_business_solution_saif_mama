<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/home');

require __DIR__.'/auth.php';

Route::middleware('auth')->group(function () {
    require __DIR__.'/home.php';
    require __DIR__.'/cng.php';
    require __DIR__.'/parts.php';
    require __DIR__.'/people.php';
    require __DIR__.'/money.php';
    require __DIR__.'/loans.php';
    require __DIR__.'/expenses.php';
    require __DIR__.'/reports.php';
    require __DIR__.'/print.php';
    require __DIR__.'/activity.php';
    require __DIR__.'/settings.php';
});
