<?php
// Site health monitoring for the portal domains (see docs/site-health.md).
// `php artisan site-health:check` runs on the scheduler container's cron below.
return [
    // Domains to poll over HTTPS (homepage). Comma-separated env.
    'domains' => array_values(array_filter(array_map(
        static fn (string $d): string => strtolower(trim($d)),
        explode(',', (string) env('SITE_HEALTH_DOMAINS', 'ticketneon.com,receiptboss.ca,madenorth.dev,davincicanvas.madenorth.dev,deadmonville.com')),
    ))),
    // Cron expression for the check (default every 5 minutes).
    'cron' => (string) env('SITE_HEALTH_CRON', '*/5 * * * *'),
    // A response slower than this (milliseconds) counts as "slow".
    'slow_ms' => (int) env('SITE_HEALTH_SLOW_MS', 3000),
    // Give up after this many seconds and count the site as down.
    'timeout_seconds' => (int) env('SITE_HEALTH_TIMEOUT', 15),
    // Consecutive bad checks before an alert email, so one blip does not page you.
    'alert_after' => max(1, (int) env('SITE_HEALTH_ALERT_AFTER', 2)),
    // Who gets alert emails (comma-separated). Empty disables emails.
    'alert_to' => array_values(array_filter(array_map('trim', explode(',', (string) env('SITE_HEALTH_ALERT_TO', ''))))),
    // Sender. Empty picks an outbound-enabled mailbox, preferring madenorth.dev.
    'alert_from' => (string) env('SITE_HEALTH_ALERT_FROM', ''),
    // Times in emails and the portal are shown in this zone.
    'timezone' => (string) env('SITE_HEALTH_TIMEZONE', 'America/Edmonton'),
    // Daily status + visitors email, at this local time (HH:MM in 'timezone'). Empty disables it.
    'digest_at' => (string) env('SITE_HEALTH_DIGEST_AT', '08:00'),
    // Individual check rows older than this are deleted after each run.
    'retention_days' => (int) env('SITE_HEALTH_RETENTION_DAYS', 30),
];
