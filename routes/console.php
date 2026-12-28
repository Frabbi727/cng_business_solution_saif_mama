<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('accounts:check')->dailyAt('02:30');

// On a computer without the scheduler its own nightly job writes into the same folder instead.
Schedule::command('shop:backup')->dailyAt('23:30');
