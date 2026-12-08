<?php

use Illuminate\Support\Facades\Schedule;

// `php artisan schedule:work` runs inside the API container (docker/api/start.sh).
Schedule::command('site-health:check')
    ->cron((string) config('site_health.cron', '*/5 * * * *'))
    ->withoutOverlapping(15);

// Morning email: health of every site + unique visitors in the last 24 hours.
if ((string) config('site_health.digest_at', '08:00') !== '') {
    Schedule::command('site-health:digest')
        ->dailyAt((string) config('site_health.digest_at', '08:00'))
        ->timezone((string) config('site_health.timezone', 'America/Edmonton'))
        ->withoutOverlapping(30);
}
