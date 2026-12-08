<?php

namespace App\Support\SiteHealth;

/**
 * Pure rules for site health, kept free of I/O so they are easy to test.
 */
final class SiteHealthRules
{
    public const UP = 'up';
    public const SLOW = 'slow';
    public const DOWN = 'down';

    /** Status of one check. A null HTTP code means the site could not be reached. */
    public static function classify(?int $httpStatus, ?int $responseMs, int $slowMs): string
    {
        if ($httpStatus === null || $httpStatus >= 400) return self::DOWN;
        if ($responseMs !== null && $responseMs > $slowMs) return self::SLOW;
        return self::UP;
    }

    public static function rank(?string $status): int
    {
        return match ($status) { self::DOWN => 2, self::SLOW => 1, default => 0 };
    }

    /**
     * Decide what to email after a check.
     *
     * @param  array{bad_streak:int, alerted_status:?string}  $state  state before this check
     * @return array{bad_streak:int, email:?string}  email is 'down', 'slow', 'recovered' or null
     */
    public static function next(array $state, string $status, int $alertAfter): array
    {
        $alerted = $state['alerted_status'] ?? null;
        if ($status === self::UP) {
            return ['bad_streak' => 0, 'email' => $alerted !== null ? 'recovered' : null];
        }
        $streak = (int) ($state['bad_streak'] ?? 0) + 1;
        // Alert once the problem has lasted long enough, and again only if it
        // gets worse (slow -> down). Staying down or easing to slow sends nothing.
        $email = $streak >= max(1, $alertAfter) && self::rank($status) > self::rank($alerted) ? $status : null;
        return ['bad_streak' => $streak, 'email' => $email];
    }

    /** Worst status across sites, for the All domains badge. */
    public static function overall(array $statuses): ?string
    {
        if (! $statuses) return null;
        $worst = self::UP;
        foreach ($statuses as $status) if (self::rank($status) > self::rank($worst)) $worst = $status;
        return $worst;
    }

    public static function shortError(string $message): string
    {
        $message = preg_replace('/\s+/', ' ', $message) ?? '';
        if (preg_match('/cURL error (\d+): ([^(]+)/', $message, $m)) $message = 'cURL '.$m[1].': '.trim($m[2]);
        return mb_substr(trim($message), 0, 300);
    }
}
