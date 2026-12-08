<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Symfony\Component\Mime\Email;

/** Daily morning report: latest health of every site and last-24h unique visitors. */
class SiteHealthDigestMail extends Mailable
{
    /**
     * @param  array  $sites  SiteHealthMonitor::latest()
     * @param  array  $visitors  domain => [visitors, visits, page_views]
     */
    public function __construct(public array $sites, public array $visitors, public ?Carbon $at = null) {}

    public function summary(): string
    {
        $bad = array_filter($this->sites, fn ($s) => $s['status'] !== 'up');
        if (! $bad) return 'All '.count($this->sites).' sites up';
        $counts = array_count_values(array_map(fn ($s) => $s['status'] ?? 'unchecked', $bad));
        $parts = [];
        foreach (['down', 'slow', 'unchecked'] as $k) if (! empty($counts[$k])) $parts[] = $counts[$k].' '.$k;
        return implode(', ', $parts);
    }

    public function totalVisitors(): int
    {
        return array_sum(array_column($this->visitors, 'visitors'));
    }

    public function build(): static
    {
        $tz = (string) config('site_health.timezone', 'America/Edmonton');
        $at = ($this->at ?? now())->copy()->setTimezone($tz);
        $time = fn ($t) => $t ? SiteHealthAlertMail::localTime($t, $tz) : 'never';
        $ms = fn ($m) => $m === null ? '' : ($m >= 1000 ? number_format($m / 1000, 1).'s' : $m.' ms');
        $label = ['up' => 'Up', 'slow' => 'Slow', 'down' => 'Down'];
        $color = ['up' => '#11734f', 'slow' => '#b26a00', 'down' => '#c62828'];
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $total = $this->totalVisitors();
        $summary = $this->summary();

        $text = "Daily site report, ".$at->format('l, M j, Y')."\n\nHealth: {$summary}\nUnique visitors (last 24h, humans, excluding you): ".number_format($total)."\n\n";
        $rows = '';
        foreach ($this->sites as $s) {
            $v = $this->visitors[$s['domain']] ?? ['visitors' => 0, 'visits' => 0, 'page_views' => 0];
            $status = $s['status'] ? $label[$s['status']] : 'Not checked';
            $detail = $s['status'] ? trim(($s['http_status'] ? 'HTTP '.$s['http_status'] : 'no response').' · '.$ms($s['response_ms']), ' ·') : '';
            if ($s['error'] && ! $s['http_status']) $detail .= ' · '.$s['error'];
            $text .= sprintf("%-28s %-6s %-22s %5s visitors  %5s visits  %5s page views\n", $s['domain'], $status, $detail, $v['visitors'], $v['visits'], $v['page_views']);
            $c = $color[$s['status'] ?? ''] ?? '#7a8696';
            $rows .= '<tr>'
                .'<td style="padding:8px 12px 8px 0;border-top:1px solid #eef1f6"><strong>'.$e($s['domain']).'</strong></td>'
                .'<td style="padding:8px 12px 8px 0;border-top:1px solid #eef1f6;color:'.$c.'"><strong>&#9679; '.$e($status).'</strong><br><span style="color:#7a8696;font-size:12px">'.$e($detail).'</span></td>'
                .'<td style="padding:8px 12px 8px 0;border-top:1px solid #eef1f6;text-align:right"><strong>'.number_format($v['visitors']).'</strong></td>'
                .'<td style="padding:8px 12px 8px 0;border-top:1px solid #eef1f6;text-align:right">'.number_format($v['visits']).'</td>'
                .'<td style="padding:8px 0;border-top:1px solid #eef1f6;text-align:right">'.number_format($v['page_views']).'</td></tr>';
        }
        $text .= "\nTotal unique visitors: ".number_format($total)." (sum of each site's unique visitors)\n";
        $checked = array_filter(array_column($this->sites, 'checked_at'));
        $last = $checked ? max(array_map(fn ($t) => Carbon::parse($t)->getTimestamp(), $checked)) : null;
        $text .= 'Last health check: '.$time($last ? Carbon::createFromTimestamp($last) : null)."\nPortal: https://mail.madenorth.dev/portal/dashboard\n";

        $th = 'style="padding:0 12px 6px 0;text-align:%s;color:#526174;font-size:12px;font-weight:600"';
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#14202e;max-width:640px">'
            .'<h2 style="margin:0 0 4px">Daily site report</h2>'
            .'<p style="margin:0 0 16px;color:#526174">'.$e($at->format('l, M j, Y')).'</p>'
            .'<p style="margin:0 0 4px"><strong>Health:</strong> '.$e($summary).'</p>'
            .'<p style="margin:0 0 16px"><strong>Unique visitors, last 24 hours:</strong> '.number_format($total).' <span style="color:#7a8696;font-size:12px">(humans only, excluding your own visits)</span></p>'
            .'<table style="border-collapse:collapse;width:100%"><tr>'
            .sprintf('<th '.$th.'>Site</th>', 'left').sprintf('<th '.$th.'>Health</th>', 'left')
            .sprintf('<th '.$th.'>Visitors</th>', 'right').sprintf('<th '.$th.'>Visits</th>', 'right').sprintf('<th '.$th.'>Page views</th>', 'right')
            .'</tr>'.$rows
            .'<tr><td style="padding:8px 0;border-top:2px solid #dce3ed"><strong>Total</strong></td><td style="border-top:2px solid #dce3ed"></td>'
            .'<td style="padding:8px 12px 8px 0;border-top:2px solid #dce3ed;text-align:right"><strong>'.number_format($total).'</strong></td>'
            .'<td style="padding:8px 12px 8px 0;border-top:2px solid #dce3ed;text-align:right">'.number_format(array_sum(array_column($this->visitors, 'visits'))).'</td>'
            .'<td style="padding:8px 0;border-top:2px solid #dce3ed;text-align:right">'.number_format(array_sum(array_column($this->visitors, 'page_views'))).'</td></tr></table>'
            .'<p style="color:#7a8696;font-size:12px;margin-top:16px">Last health check: '.$e($time($last ? Carbon::createFromTimestamp($last) : null)).'. Total is the sum of each site\'s unique visitors.</p>'
            .'<p><a href="https://mail.madenorth.dev/portal/dashboard">Open the portal</a></p></div>';

        $this->subject('[Site report] '.$summary.' · '.number_format($total).' visitors · '.$at->format('M j'))->html($html);
        return $this->withSymfonyMessage(fn (Email $email) => $email->text($text));
    }
}
