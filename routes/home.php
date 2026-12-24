<?php

use App\Livewire\Home;
use Illuminate\Support\Facades\Route;

Route::livewire('/home', Home::class)->name('home');
