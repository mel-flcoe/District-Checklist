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
| Digest send time and materialize time come from Admin → Settings (dc_setting).
| Both use the Settings timezone (default America/New_York).
*/
Schedule::command('dc:materialize-tasks')
    ->everyMinute()
    ->when(fn () => app(DigestSettings::class)->shouldMaterializeNow())
    ->withoutOverlapping();

Schedule::command('dc:send-reminder-digests')
    ->everyMinute()
    ->when(fn () => app(DigestSettings::class)->shouldSendNow())
    ->withoutOverlapping();
