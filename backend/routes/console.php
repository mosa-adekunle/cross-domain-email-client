<?php

use Illuminate\Support\Facades\Schedule;

// Runs in the `scheduler` container (compose.yaml: php artisan schedule:work).
Schedule::command('site-health:check')
    ->cron((string) config('site_health.cron', '*/5 * * * *'))
    ->withoutOverlapping(15);
