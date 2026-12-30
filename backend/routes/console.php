<?php

use Illuminate\Support\Facades\Schedule;

// `php artisan schedule:work` runs inside the API container (docker/api/start.sh).
Schedule::command('site-health:check')
    ->cron((string) config('site_health.cron', '*/5 * * * *'))
    ->withoutOverlapping(15);

// Pull new inbound mail quickly so the inbox updates without a manual refresh.
if (config('mail.sync_in_scheduler', true)) {
    Schedule::command('mail:sync-r2 --mode=incremental --limit=100')
        ->everyFifteenSeconds()
        ->withoutOverlapping(5);
}

// Morning email: health of every site + unique visitors in the last 24 hours.
if ((string) config('site_health.digest_at', '08:00') !== '') {
    Schedule::command('site-health:digest')
        ->dailyAt((string) config('site_health.digest_at', '08:00'))
        ->timezone((string) config('site_health.timezone', 'America/Edmonton'))
        ->withoutOverlapping(30);
}

// ReceiptBoss's visit-retention policy is enforced independently of the shared
// manual default. Never schedule an unscoped analytics deletion.
Schedule::command('analytics:prune --domain=receiptboss.ca --days=395')
    ->dailyAt('03:15')
    ->timezone('UTC')
    ->withoutOverlapping();
