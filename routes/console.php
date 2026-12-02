<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tasks:send-digest')
    ->dailyAt(config('tasks.digest_time', '08:00'))
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('tasks:notify-overdue')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('backup:run')
    ->dailyAt(config('backup.time', '02:00'))
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();

Schedule::command('backup:verify --full')
    ->weeklyOn(0, '03:30')
    ->timezone(config('app.timezone'))
    ->withoutOverlapping();
