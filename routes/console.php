<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Cron entrypoint: `* * * * * php artisan schedule:run`
| Times are America/New_York (materialize early; digests after).
*/
Schedule::command('dc:materialize-tasks')
    ->dailyAt('05:15')
    ->timezone('America/New_York')
    ->withoutOverlapping();

Schedule::command('dc:send-reminder-digests')
    ->dailyAt('07:00')
    ->timezone('America/New_York')
    ->withoutOverlapping();
