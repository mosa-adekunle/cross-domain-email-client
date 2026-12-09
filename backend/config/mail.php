<?php

return [
    // The per-message From address is always an existing configured mailbox
    // whose domain has been explicitly authorized for SMTP sending.
    'default' => env('MAIL_MAILER', 'smtp'),
    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME', 'smtp'),
            'host' => env('MAIL_HOST', ''),
            'port' => (int) env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME', ''),
            'password' => env('MAIL_PASSWORD', ''),
            'timeout' => 20,
        ],
        'log' => ['transport' => 'log', 'channel' => 'stderr'],
    ],
    // Import new inbound mail from R2 every 15 seconds via the scheduler in
    // the API container. Safe beside the systemd timer: mail:sync-r2 holds a
    // PostgreSQL advisory lock, so overlapping runs simply skip.
    'sync_in_scheduler' => filter_var(env('MAIL_SYNC_IN_SCHEDULER', true), FILTER_VALIDATE_BOOL),
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'no-reply@example.invalid'),
        'name' => env('MAIL_FROM_NAME', 'Cross Domain Email Client'),
    ],
];
