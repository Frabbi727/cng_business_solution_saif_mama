<?php

use App\Livewire\Home;
use App\Livewire\RemindersPage;
use Illuminate\Support\Facades\Route;

Route::livewire('/home', Home::class)->name('home');
Route::livewire('/reminders', RemindersPage::class)->name('reminders');
