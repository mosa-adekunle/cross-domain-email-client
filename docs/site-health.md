# Site health monitoring

The `scheduler` container (compose.yaml) runs `php artisan schedule:work`, which runs
`php artisan site-health:check` every 5 minutes (`SITE_HEALTH_CRON`).

Each run fetches `https://<domain>/` for every domain in `SITE_HEALTH_DOMAINS` and stores a
row in `site_health_checks` (status, HTTP code, response time, error, checked_at). Rows older
than `SITE_HEALTH_RETENTION_DAYS` (30) are pruned.

| Status | Meaning |
| --- | --- |
| up | HTTP < 400 within `SITE_HEALTH_SLOW_MS` (3000 ms) |
| slow | HTTP < 400 but slower than `SITE_HEALTH_SLOW_MS` |
| down | no response within `SITE_HEALTH_TIMEOUT` (15 s), TLS/DNS error, or HTTP >= 400 |

## Alerts

Emails go to `SITE_HEALTH_ALERT_TO` (set it in the host `.env`; empty disables emails) through
the app's SMTP settings. The sender is `SITE_HEALTH_ALERT_FROM`, or the first outbound-enabled
madenorth.dev mailbox.

- One email when a site has been down or slow for `SITE_HEALTH_ALERT_AFTER` (2) checks in a row.
- One more only if it gets worse (slow to down).
- One recovery email when it is up again.
- If an email fails to send, the next run tries again.

Useful commands (prefix with the compose command for production):

    docker compose exec scheduler php artisan site-health:check --no-alerts   # check now, no email
    docker compose exec scheduler php artisan site-health:check --test-email  # send a test alert
    docker compose logs -f scheduler

## Portal

`GET /api/site-health` (admin session) returns the latest check per domain. The portal header
shows it beside "Live data · Refresh", in America/Edmonton time, refreshed every minute; on
All domains the badge opens a per-site list.
