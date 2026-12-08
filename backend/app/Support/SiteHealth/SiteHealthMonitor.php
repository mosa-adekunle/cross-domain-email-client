<?php

namespace App\Support\SiteHealth;

use App\Mail\SiteHealthAlertMail;
use App\Support\OutboundMessageData;
use App\Support\OutboundSenderAuthorization;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SiteHealthMonitor
{
    public const USER_AGENT = 'MadeNorthSiteHealth/1.0 (+https://mail.madenorth.dev)';

    /** Poll one site and return the check row (not yet stored). */
    public function probe(string $domain): array
    {
        $url = 'https://'.$domain.'/';
        $timeout = max(2, (int) config('site_health.timeout_seconds', 15));
        $started = hrtime(true);
        $code = null;
        $error = null;
        try {
            $response = Http::withUserAgent(self::USER_AGENT)
                ->withHeaders(['Accept' => 'text/html,*/*;q=0.8', 'Cache-Control' => 'no-cache'])
                ->connectTimeout(min(10, $timeout))->timeout($timeout)
                ->get($url);
            $code = $response->status();
            if ($code >= 400) $error = 'HTTP '.$code;
        } catch (Throwable $e) {
            $error = SiteHealthRules::shortError($e->getMessage()) ?: class_basename($e);
        }
        $ms = (int) round((hrtime(true) - $started) / 1e6);
        return [
            'domain' => $domain, 'url' => $url,
            'status' => SiteHealthRules::classify($code, $ms, (int) config('site_health.slow_ms', 3000)),
            'http_status' => $code, 'response_ms' => $ms, 'error' => $error,
            'checked_at' => now(),
        ];
    }

    /** Store a check, update the alert state and send at most one email. */
    public function record(array $check, bool $alerts = true): ?string
    {
        DB::table('site_health_checks')->insert($check);
        $state = DB::table('site_health_states')->where('domain', $check['domain'])->first();
        $next = SiteHealthRules::next([
            'bad_streak' => (int) ($state->bad_streak ?? 0),
            'alerted_status' => $state->alerted_status ?? null,
        ], $check['status'], (int) config('site_health.alert_after', 2));

        $row = [
            'status' => $check['status'],
            'bad_streak' => $next['bad_streak'],
            'status_since' => $state && $state->status === $check['status'] ? $state->status_since : $check['checked_at'],
            'alerted_status' => $state->alerted_status ?? null,
            'alerted_at' => $state->alerted_at ?? null,
            'updated_at' => now(),
        ];
        $sent = null;
        if ($alerts && $next['email'] !== null && $this->sendAlert($next['email'], $check, $row['status_since'])) {
            $sent = $next['email'];
            $row['alerted_status'] = $sent === 'recovered' ? null : $sent;
            $row['alerted_at'] = now();
        } elseif (! $alerts && $next['email'] === 'recovered') {
            $row['alerted_status'] = null;
        }
        if ($state) {
            DB::table('site_health_states')->where('domain', $check['domain'])->update($row);
        } else {
            DB::table('site_health_states')->insert($row + ['domain' => $check['domain'], 'created_at' => now()]);
        }
        return $sent;
    }

    public function prune(): int
    {
        $days = max(1, (int) config('site_health.retention_days', 30));
        return DB::table('site_health_checks')->where('checked_at', '<', now()->subDays($days))->delete();
    }

    /** Send one alert; on failure the state is left unchanged so the next run retries. */
    public function sendAlert(string $kind, array $check, $since = null): bool
    {
        return $this->deliver(new SiteHealthAlertMail($kind, $check, $since ? Carbon::parse($since) : null), ['domain' => $check['domain'], 'kind' => $kind]);
    }

    /** Send a site health email to SITE_HEALTH_ALERT_TO (or $to) from the alert sender. */
    public function deliver(Mailable $mail, array $context = [], array $to = []): bool
    {
        $to = $to ?: config('site_health.alert_to', []);
        if (! $to) {
            Log::warning('Site health email not sent: SITE_HEALTH_ALERT_TO is empty', $context);
            return false;
        }
        $from = $this->sender();
        if (! $from || ! OutboundMessageData::configured()) {
            Log::warning('Site health email not sent: no outbound sender configured', $context);
            return false;
        }
        try {
            $mail->from($from, 'Made North Site Health')->to($to);
            Mail::mailer('smtp')->send($mail);
            return true;
        } catch (Throwable $e) {
            Log::warning('Site health email failed', $context + ['exception' => get_class($e)]);
            return false;
        }
    }

    /** Latest stored check per monitored domain (null fields when never checked). */
    public function latest(): array
    {
        $sites = [];
        foreach (config('site_health.domains', []) as $domain) {
            $check = DB::table('site_health_checks')->where('domain', $domain)->orderByDesc('checked_at')->first();
            $state = DB::table('site_health_states')->where('domain', $domain)->first();
            $sites[] = [
                'domain' => $domain,
                'status' => $check->status ?? null,
                'http_status' => isset($check->http_status) ? (int) $check->http_status : null,
                'response_ms' => isset($check->response_ms) ? (int) $check->response_ms : null,
                'error' => $check->error ?? null,
                'checked_at' => $check->checked_at ?? null,
                'status_since' => $state->status_since ?? null,
            ];
        }
        return $sites;
    }

    /**
     * Unique visitors per domain in the last $hours: humans only, owner visits
     * excluded, counted like the portal (visitor_id, else the daily hash).
     */
    public function visitors(int $hours = 24): array
    {
        $rows = DB::table('analytics_visits')
            ->where('started_at', '>=', now()->subHours($hours))
            ->where('is_owner', false)->where('is_bot', false)
            ->groupBy('domain')
            ->selectRaw('domain, count(distinct coalesce(visitor_id, visitor_hash)) as visitors, count(*) as visits, coalesce(sum(page_count),0) as page_views')
            ->get()->keyBy('domain');
        $out = [];
        foreach (config('site_health.domains', []) as $domain) {
            $row = $rows[$domain] ?? null;
            $out[$domain] = ['visitors' => (int) ($row->visitors ?? 0), 'visits' => (int) ($row->visits ?? 0), 'page_views' => (int) ($row->page_views ?? 0)];
        }
        return $out;
    }

    /** SITE_HEALTH_ALERT_FROM, or the first mailbox allowed to send, preferring madenorth.dev. */
    public function sender(): ?string
    {
        $configured = strtolower(trim((string) config('site_health.alert_from', '')));
        if ($configured !== '') return OutboundMessageData::domainAllowed($configured) ? $configured : null;
        $rows = DB::table('mailboxes')->join('mail_domains', 'mail_domains.id', '=', 'mailboxes.mail_domain_id')
            ->where('mailboxes.is_active', true)
            ->orderByRaw("CASE WHEN mail_domains.domain_name = 'madenorth.dev' THEN 0 ELSE 1 END")
            ->orderBy('mailboxes.id')
            ->get(['mailboxes.address', 'mailboxes.local_part', 'mailboxes.settings', 'mail_domains.domain_name']);
        foreach ($rows as $row) {
            if (OutboundSenderAuthorization::allowed($row->settings, $row->local_part, $row->domain_name)
                && OutboundMessageData::domainAllowed($row->address)) {
                return $row->address;
            }
        }
        return null;
    }
}
