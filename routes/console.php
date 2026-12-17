<?php

use App\Services\DigestSettings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Cron entrypoint: `* * * * * php artisan schedule:run`
| Digest send time comes from Admin → Settings (dc_setting).
*/
Schedule::command('dc:materialize-tasks')
    ->dailyAt('05:15')
    ->timezone('America/New_York')
    ->withoutOverlapping();

Schedule::command('dc:send-reminder-digests')
    ->everyMinute()
    ->when(fn () => app(DigestSettings::class)->shouldSendNow())
    ->withoutOverlapping();