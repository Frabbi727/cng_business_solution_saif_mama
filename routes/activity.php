<?php

use App\Livewire\ActivityLogPage;
use Illuminate\Support\Facades\Route;

Route::livewire('/activity-log', ActivityLogPage::class)->middleware('can:owner')->name('activity');
