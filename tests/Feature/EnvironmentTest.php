<?php

use Illuminate\Support\Facades\DB;

it('runs on postgres in Dhaka time', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(config('app.timezone'))->toBe('Asia/Dhaka')
        ->and(now()->timezoneName)->toBe('Asia/Dhaka')
        ->and(DB::selectOne('show timezone')->TimeZone)->toBe('Asia/Dhaka')
        ->and(config('app.locale'))->toBe('bn');
});
