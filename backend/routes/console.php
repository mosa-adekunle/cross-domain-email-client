<?php

use Illuminate\Support\Facades\Schedule;

// `php artisan schedule:work` runs inside the API container (docker/api/start.sh).
Schedule::command('site-health:check')
    ->cron((string) config('site_health.cron', '*/5 * * * *'))
    ->withoutOverlapping(15);
