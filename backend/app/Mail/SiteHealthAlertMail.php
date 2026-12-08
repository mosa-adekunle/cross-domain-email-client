<?php

namespace App\Mail;

use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Symfony\Component\Mime\Email;

class SiteHealthAlertMail extends Mailable
{
    public function __construct(public string $kind, public array $check, public ?CarbonInterface $since = null) {}

    public function headline(): string
    {
        $domain = $this->check['domain'];
        return match ($this->kind) {
            'down' => "{$domain} is DOWN",
            'slow' => "{$domain} is responding slowly",
            'recovered' => "{$domain} has recovered",
            'test' => 'Site health alerts are working',
            default => "{$domain} health changed",
        };
    }

    /**
     * Edmonton time with a fixed label. Alberta stopped changing clocks in 2026
     * (permanent UTC-6, "Alberta Time"), and tz data now abbreviates it
     * inconsistently (PHP says CST, browsers MDT), so name it ourselves.
     */
    public static function localTime($time, string $tz): string
    {
        $local = Carbon::parse($time)->setTimezone($tz);
        $label = $tz === 'America/Edmonton' ? 'ABT' : $local->format('T');
        return $local->format('M j, Y g:i:s A').' '.$label.' (UTC'.$local->format('P').')';
    }

    public function lines(): array
    {
        $tz = (string) config('site_health.timezone', 'America/Edmonton');
        $when = fn ($t) => self::localTime($t, $tz);
        $c = $this->check;
        $lines = [
            'Site' => $c['url'],
            'Status' => strtoupper($c['status']),
            'HTTP code' => $c['http_status'] !== null ? (string) $c['http_status'] : 'no response',
            'Response time' => $c['response_ms'] !== null ? number_format($c['response_ms']).' ms' : 'n/a',
            'Slow threshold' => number_format((int) config('site_health.slow_ms', 3000)).' ms',
            'Checked at' => $when($c['checked_at']),
        ];
        if (! empty($c['error'])) $lines['Error'] = $c['error'];
        if ($this->since && $this->kind === 'recovered') $lines['Problem started'] = $when($this->since);
        return $lines;
    }

    public function build(): static
    {
        $headline = $this->headline();
        $lines = $this->lines();
        $portal = 'https://mail.madenorth.dev/portal/dashboard?domain='.rawurlencode($this->check['domain']);
        $text = $headline."\n\n";
        foreach ($lines as $k => $v) $text .= "{$k}: {$v}\n";
        $text .= "\nPortal: {$portal}\n\nYou get one email when a site goes down or gets slow, and one when it recovers.\n";
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $color = match ($this->kind) { 'down' => '#c62828', 'slow' => '#b26a00', default => '#11734f' };
        $rows = '';
        foreach ($lines as $k => $v) {
            $rows .= '<tr><td style="padding:4px 14px 4px 0;color:#526174">'.$e($k).'</td><td style="padding:4px 0;color:#14202e"><strong>'.$e($v).'</strong></td></tr>';
        }
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#14202e">'
            .'<h2 style="margin:0 0 12px;color:'.$color.'">'.$e($headline).'</h2>'
            .'<table style="border-collapse:collapse">'.$rows.'</table>'
            .'<p style="margin:16px 0"><a href="'.$e($portal).'">Open the portal</a></p>'
            .'<p style="color:#7a8696;font-size:12px">You get one email when a site goes down or gets slow, and one when it recovers.</p></div>';

        $this->subject('[Site health] '.$headline)->html($html);
        return $this->withSymfonyMessage(fn (Email $email) => $email->text($text));
    }
}
