<?php
// First-party visit analytics for Mosa's own sites (see docs/visit-tracking.md).
// Only domains listed here are accepted by POST /api/collect and shown as live
// data on the portal. Add a domain here (comma-separated env) to start tracking it.
return [
    'domains' => array_values(array_filter(array_map(
        static fn (string $d): string => strtolower(trim($d)),
        explode(',', (string) env('ANALYTICS_DOMAINS', 'receiptboss.ca,madenorth.dev,deadmonville.com,ticketneon.com,davincicanvas.madenorth.dev')),
    ))),
    // A visit ends after this many minutes without any page view or heartbeat.
    'visit_timeout_minutes' => (int) env('ANALYTICS_VISIT_TIMEOUT_MINUTES', 30),
    // Visits older than this are deleted by `php artisan analytics:prune`.
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 395),
    // Secret for the persistent pseudonymous visitor id and the owner ("this is
    // me") token. Falls back to APP_KEY. Changing it starts every visitor afresh.
    'visitor_secret' => env('ANALYTICS_VISITOR_SECRET', ''),
    // Shared key for sites on another server that relay beacons through
    // Cloudflare (Ticket Neon). With it, their X-MN-Visitor-IP/-Country headers
    // are trusted. Generate with `openssl rand -hex 32`; at least 24 characters.
    'relay_key' => (string) env('ANALYTICS_RELAY_KEY', ''),
    // Per-client request budget for the public collection endpoint.
    'per_minute' => (int) env('ANALYTICS_PER_MINUTE', 120),
];
