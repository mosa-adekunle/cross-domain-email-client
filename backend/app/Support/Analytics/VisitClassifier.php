<?php

namespace App\Support\Analytics;

// Pure helpers for the public collection endpoint, kept framework-free so they
// can be smoke tested without a database (backend/tests/analytics-smoke.php).
final class VisitClassifier
{
    private const BOT_PATTERN = '/bot\b|bot[\/\-_;)]|crawl|spider|slurp|archiver|facebookexternalhit|embedly|'
        .'preview|headless|phantomjs|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|pingdom|'
        .'uptime|monitor|curl\/|wget\/|python-requests|python-urllib|httpclient|okhttp|go-http-client|'
        .'java\/|libwww|axios\/|node-fetch|scrapy|feedfetcher|validator|bingpreview|whatsapp|telegram|'
        .'discord|slackbot|skypeuripreview|applebot|yandex|baidu|duckduck|semrush|ahrefs|mj12|petalbot|'
        .'bytespider|gptbot|claudebot|anthropic|ccbot|perplexity/i';

    /**
     * Why this request looks automated, or null for a normal browser:
     * "headless" (HeadlessChrome, PhantomJS…), "automation" (navigator.webdriver,
     * Selenium, Playwright, Puppeteer), "crawler" (search/AI/SEO/social bots,
     * uptime monitors) or "script" (curl, python, empty or non-browser agents).
     */
    public static function botReason(string $userAgent, bool $webdriver = false): ?string
    {
        $ua = trim($userAgent);
        if ($webdriver || preg_match('/selenium|puppeteer|playwright/i', $ua)) return 'automation';
        if (preg_match('/headless|phantomjs/i', $ua)) return 'headless';
        if ($ua === '' || strlen($ua) < 20 || ! str_contains($ua, 'Mozilla/')
            || preg_match('/curl\/|wget\/|python-|httpclient|okhttp|go-http-client|java\/|libwww|axios\/|node-fetch|scrapy/i', $ua)) return 'script';
        return self::isBot($ua) ? 'crawler' : null;
    }

    public static function isBot(string $userAgent): bool
    {
        $ua = trim($userAgent);
        if ($ua === '' || strlen($ua) < 20) return true;
        if (! str_contains($ua, 'Mozilla/')) return true;
        return (bool) preg_match(self::BOT_PATTERN, $ua);
    }

    /** Bare host of an allowed site, or null. www. is folded into the apex. */
    public static function siteFor(?string $url, array $allowed): ?string
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        if ($host === '') return null;
        foreach ($allowed as $domain) {
            if ($host === $domain || $host === 'www.'.$domain) return $domain;
        }
        return null;
    }

    /**
     * Path only: query strings and fragments are dropped (they can carry reset
     * tokens, emails or invite codes) and id-like segments are masked.
     */
    public static function cleanPath(?string $value): string
    {
        $path = (string) parse_url('https://x.invalid'.'/'.ltrim((string) $value, '/'), PHP_URL_PATH);
        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '') continue;
            $segment = rawurldecode($segment);
            if (preg_match('/^\d{3,}$/', $segment)
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $segment)
                || (strlen($segment) >= 20 && preg_match('/\d/', $segment) && preg_match('/^[A-Za-z0-9_\-=.]+$/', $segment))
                || str_contains($segment, '@')) {
                $segment = ':id';
            }
            $parts[] = mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', $segment) ?? '', 0, 80);
        }
        return mb_substr('/'.implode('/', $parts), 0, 512);
    }

    /** External referrer host only (no path or query); same-site returns null. */
    public static function referrerHost(?string $referrer, string $domain): ?string
    {
        $host = strtolower((string) parse_url((string) $referrer, PHP_URL_HOST));
        if ($host === '' || $host === $domain || str_ends_with($host, '.'.$domain)) return null;
        $host = preg_replace('/^(www\.|m\.)/', '', $host);
        return preg_match('/^[a-z0-9.-]{1,253}$/', $host) ? $host : null;
    }

    public static function device(string $ua, ?int $screenWidth): string
    {
        if (preg_match('/iPad|Tablet|PlayBook|Silk|Android(?!.*Mobile)/i', $ua)) return 'tablet';
        if (preg_match('/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone/i', $ua)) return 'mobile';
        if ($screenWidth !== null && $screenWidth > 0 && $screenWidth < 768) return 'mobile';
        return 'desktop';
    }

    public static function browser(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/Edg(e|A|iOS)?\//', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            (bool) preg_match('/SamsungBrowser\//', $ua) => 'Samsung Internet',
            (bool) preg_match('/Firefox\/|FxiOS\//', $ua) => 'Firefox',
            (bool) preg_match('/Chrome\/|CriOS\//', $ua) => 'Chrome',
            (bool) preg_match('/Safari\//', $ua) => 'Safari',
            default => 'Other',
        };
    }

    public static function os(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/', $ua) => 'iOS',
            (bool) preg_match('/Android/', $ua) => 'Android',
            (bool) preg_match('/Windows/', $ua) => 'Windows',
            (bool) preg_match('/CrOS/', $ua) => 'ChromeOS',
            (bool) preg_match('/Mac OS X|Macintosh/', $ua) => 'macOS',
            (bool) preg_match('/Linux/', $ua) => 'Linux',
            default => 'Other',
        };
    }

    /** Daily-rotating, salted hash; the IP itself is never stored. */
    public static function visitorHash(string $secret, string $day, string $domain, string $ip, string $ua): string
    {
        $salt = hash_hmac('sha256', 'analytics-visitor|'.$day, $secret);
        return hash('sha256', $salt.'|'.$domain.'|'.$ip.'|'.$ua);
    }

    /**
     * Persistent pseudonymous visitor id (does not rotate). Same browser on the
     * same network keeps the same id; a new IP address or browser gives a new one.
     */
    public static function visitorId(string $secret, string $domain, string $ip, string $ua): string
    {
        return hash_hmac('sha256', 'analytics-visitor-id|'.$domain.'|'.$ip.'|'.$ua, $secret);
    }

    /** Token in the owner's private "this is me" link for one site. */
    public static function ownerToken(string $secret, string $domain): string
    {
        return substr(hash_hmac('sha256', 'analytics-owner|'.$domain, $secret), 0, 32);
    }

    public static function isOwnerToken(mixed $token, string $secret, string $domain): bool
    {
        return is_string($token) && strlen($token) === 32 && hash_equals(self::ownerToken($secret, $domain), $token);
    }

    public static function utm(mixed $value): ?string
    {
        if (! is_string($value)) return null;
        $value = trim(preg_replace('/[\x00-\x1f\x7f]/u', '', $value) ?? '');
        return $value === '' ? null : mb_substr($value, 0, 100);
    }

    /**
     * The visitor's network address and country, used only in memory.
     *
     * Sites on the shared gateway forward Cloudflare's CF-Connecting-IP and
     * CF-IPCountry unchanged. A site on another server (Ticket Neon) relays
     * through Cloudflare, which overwrites those headers with the relay's own
     * address, so it sends X-MN-Visitor-IP / X-MN-Visitor-Country instead. They
     * are trusted only with the shared ANALYTICS_RELAY_KEY.
     *
     * @param  callable(string): ?string  $header
     * @return array{0: string, 1: ?string}
     */
    public static function clientNetwork(callable $header, string $relayKey, string $fallbackIp): array
    {
        $ip = (string) ($header('CF-Connecting-IP') ?: $fallbackIp);
        $country = (string) $header('CF-IPCountry');
        $offered = (string) $header('X-MN-Relay-Key');
        if ($relayKey !== '' && strlen($relayKey) >= 24 && $offered !== '' && hash_equals($relayKey, $offered)) {
            $relayed = trim((string) $header('X-MN-Visitor-IP'));
            if (filter_var($relayed, FILTER_VALIDATE_IP)) {
                $ip = $relayed;
                $country = (string) $header('X-MN-Visitor-Country');
            }
        }
        $country = strtoupper(trim($country));
        $country = preg_match('/^[A-Z]{2}$/', $country) && ! in_array($country, ['XX', 'T1'], true) ? $country : null;
        return [$ip, $country];
    }
}
