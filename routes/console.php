<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Recurrence materializer — schedule via system cron: `* * * * * php artisan schedule:run`
| Prefer early morning Eastern; adjust when digest polish lands.
*/
Schedule::command('dc:materialize-tasks')
    ->dailyAt('05:15')
    ->timezone('America/New_York')
    ->withoutOverlapping();
