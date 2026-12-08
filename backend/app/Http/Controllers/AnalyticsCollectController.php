<?php

namespace App\Http\Controllers;

use App\Support\Analytics\VisitClassifier as Classifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Public beacon endpoint for the first-party tracker (frontend/public/analytics/track.js).
 *
 * Accepts a small JSON body sent as text/plain (a CORS "simple" request, so the
 * browser never needs a preflight). Always answers 204 so callers learn nothing
 * about filtering. Only domains in config('analytics.domains') are accepted,
 * and the request's Origin (or Referer) must be that site.
 */
final class AnalyticsCollectController
{
    public function store(Request $request): Response
    {
        $done = response()->noContent()->header('Cache-Control', 'no-store');
        $raw = $request->getContent();
        if ($raw === '' || strlen($raw) > 4096) return $done;

        $allowed = (array) config('analytics.domains', []);
        $domain = Classifier::siteFor($request->headers->get('Origin') ?: $request->headers->get('Referer'), $allowed);
        if ($domain === null) return $done;

        // Link prefetch/prerender is not a visit.
        $purpose = strtolower((string) ($request->headers->get('Sec-Purpose') ?: $request->headers->get('Purpose')));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) return $done;

        $ua = substr((string) $request->userAgent(), 0, 512);

        // Cloudflare sits in front of the shared Caddy gateway, so REMOTE_ADDR is
        // the gateway container. Use the visitor address only in memory.
        $ip = (string) ($request->headers->get('CF-Connecting-IP') ?: $request->ip());
        $limiterKey = 'analytics:'.hash('sha256', $ip);
        if (RateLimiter::tooManyAttempts($limiterKey, max(10, (int) config('analytics.per_minute', 120)))) return $done;
        RateLimiter::hit($limiterKey, 60);

        $data = json_decode($raw, true);
        if (! is_array($data)) return $done;
        $type = $data['t'] ?? null;
        $visitId = $data['v'] ?? null;
        if (! in_array($type, ['pageview', 'leave', 'ping'], true) || ! is_string($visitId) || ! Str::isUuid($visitId)) return $done;
        // Bots that run the tracker are recorded but flagged (shown under "Bots").
        $botReason = Classifier::botReason($ua, ($data['wd'] ?? false) === true);

        $visitId = strtolower($visitId);
        $now = now();
        if ($type === 'pageview') {
            $this->pageView($request, $data, $domain, $visitId, $ua, $ip, $now, $botReason);
        } else {
            $this->activity($data, $domain, $visitId, $type, $now);
        }
        return $done;
    }

    private function pageView(Request $request, array $data, string $domain, string $visitId, string $ua, string $ip, $now, ?string $botReason): void
    {
        $path = Classifier::cleanPath(is_string($data['p'] ?? null) ? $data['p'] : '/');
        $title = is_string($data['ti'] ?? null) ? mb_substr(trim($data['ti']), 0, 200) : null;
        $width = is_int($data['w'] ?? null) ? $data['w'] : null;
        $utm = is_array($data['u'] ?? null) ? $data['u'] : [];
        $country = strtoupper((string) $request->headers->get('CF-IPCountry', ''));
        $country = preg_match('/^[A-Z]{2}$/', $country) && ! in_array($country, ['XX', 'T1'], true) ? $country : null;

        $secret = self::secret();
        $visitorId = Classifier::visitorId($secret, $domain, $ip, $ua);
        $owner = Classifier::isOwnerToken($data['o'] ?? null, $secret, $domain);

        DB::transaction(function () use ($data, $domain, $visitId, $ua, $ip, $now, $path, $title, $width, $utm, $country, $visitorId, $owner, $secret, $botReason): void {
            DB::table('analytics_visits')->insertOrIgnore([
                'public_id' => (string) Str::uuid(),
                'domain' => $domain,
                'client_visit_id' => $visitId,
                'visitor_hash' => Classifier::visitorHash($secret, $now->copy()->utc()->toDateString(), $domain, $ip, $ua),
                'visitor_id' => $visitorId,
                'is_owner' => $owner,
                'is_bot' => $botReason !== null,
                'bot_reason' => $botReason,
                'started_at' => $now,
                'last_seen_at' => $now,
                'entry_path' => $path,
                'exit_path' => $path,
                'page_count' => 0,
                'referrer_host' => Classifier::referrerHost(is_string($data['r'] ?? null) ? $data['r'] : null, $domain),
                'utm_source' => Classifier::utm($utm['s'] ?? null),
                'utm_medium' => Classifier::utm($utm['m'] ?? null),
                'utm_campaign' => Classifier::utm($utm['c'] ?? null),
                'country' => $country,
                'device' => Classifier::device($ua, $width),
                'browser' => Classifier::browser($ua),
                'os' => Classifier::os($ua),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $visit = DB::table('analytics_visits')->where('domain', $domain)->where('client_visit_id', $visitId)->lockForUpdate()->first();
            if (! $visit) return;
            if ($owner) {
                // A tagged browser also claims this visitor id's earlier visits.
                DB::table('analytics_visits')->where('domain', $domain)->where('is_owner', false)
                    ->where(fn ($q) => $q->where('id', $visit->id)->orWhere('visitor_id', $visitorId))
                    ->update(['is_owner' => true]);
            }
            if ($visit->page_count >= 500) return;

            $last = DB::table('analytics_page_views')->where('visit_id', $visit->id)->orderByDesc('sequence')->first();
            // React re-renders can report the same route twice; ignore an
            // immediate duplicate of the page the visitor is already on.
            if ($last && $last->path === $path && $last->left_at === null
                && $now->diffInSeconds($last->viewed_at, true) < 2) return;
            if ($last && $last->left_at === null) {
                DB::table('analytics_page_views')->where('id', $last->id)->update(['left_at' => $now]);
            }
            DB::table('analytics_page_views')->insert([
                'visit_id' => $visit->id,
                'sequence' => ($last->sequence ?? 0) + 1,
                'path' => $path,
                'title' => $title,
                'viewed_at' => $now,
            ]);
            DB::table('analytics_visits')->where('id', $visit->id)->update([
                'last_seen_at' => $now,
                'ended_at' => null,
                'exit_path' => $path,
                'page_count' => $visit->page_count + 1,
                'updated_at' => $now,
            ]);
        });
    }

    private function activity(array $data, string $domain, string $visitId, string $type, $now): void
    {
        DB::transaction(function () use ($data, $domain, $visitId, $type, $now): void {
            $visit = DB::table('analytics_visits')->where('domain', $domain)->where('client_visit_id', $visitId)->lockForUpdate()->first();
            if (! $visit) return;
            $last = DB::table('analytics_page_views')->where('visit_id', $visit->id)->orderByDesc('sequence')->first();
            $engaged = is_int($data['e'] ?? null) ? max(0, min($data['e'], 86400)) : null;
            if ($last) {
                $update = ['left_at' => $type === 'leave' ? $now : null];
                if ($engaged !== null) $update['engaged_seconds'] = max((int) $last->engaged_seconds, $engaged);
                DB::table('analytics_page_views')->where('id', $last->id)->update($update);
            }
            DB::table('analytics_visits')->where('id', $visit->id)->update([
                'last_seen_at' => $now,
                // "leave" = tab hidden/closed or navigated off-site. A later ping
                // (tab shown again) reopens the visit.
                'ended_at' => $type === 'leave' ? $now : null,
                'updated_at' => $now,
            ]);
        });
    }

    public static function secret(): string
    {
        return (string) (config('analytics.visitor_secret') ?: config('app.key'));
    }
}
