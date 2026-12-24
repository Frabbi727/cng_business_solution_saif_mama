<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('accounts:check')->dailyAt('02:30');
