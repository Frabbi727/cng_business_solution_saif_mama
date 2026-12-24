<?php

use App\Http\Controllers\LanguageController;
use App\Http\Controllers\LogoutController;
use App\Livewire\Auth\Login;
use Illuminate\Support\Facades\Route;

Route::livewire('/login', Login::class)->middleware('guest')->name('login');
Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');
Route::post('/language', LanguageController::class)->name('language');
