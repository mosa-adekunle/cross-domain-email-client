<?php

namespace App\Support\Analytics;

/**
 * Whitelisted sort orders for the portal's Visits table. Each key sorts by the
 * real stored value (timestamps, counts, durations), never the display text.
 * Only these fixed SQL fragments are ever used, so user input cannot reach SQL.
 */
final class VisitSort
{
    private const COLUMNS = [
        'arrived' => ['started_at'],
        'visitor' => ['visitor_id'],
        'domain' => ['domain'],
        'journey' => ['entry_path', 'exit_path'],
        'pages' => ['page_count'],
        'duration' => ['(COALESCE(ended_at, last_seen_at) - started_at)'],
        'left' => ['COALESCE(ended_at, last_seen_at)'],
        'from' => ["COALESCE(referrer_host, 'Direct')"],
    ];

    public static function key(?string $key): string
    {
        return array_key_exists((string) $key, self::COLUMNS) ? (string) $key : 'arrived';
    }

    public static function direction(?string $direction): string
    {
        return strtolower((string) $direction) === 'asc' ? 'asc' : 'desc';
    }

    /** @return list<string> SQL expressions for the key, most significant first */
    public static function expressions(string $key): array
    {
        return self::COLUMNS[self::key($key)];
    }
}
