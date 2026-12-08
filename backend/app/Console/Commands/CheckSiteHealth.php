<?php

namespace App\Console\Commands;

use App\Support\SiteHealth\SiteHealthMonitor;
use Illuminate\Console\Command;

final class CheckSiteHealth extends Command
{
    protected $signature = 'site-health:check
        {--domain=* : Check only these domains}
        {--no-alerts : Record results without sending email}
        {--test-email : Send a test alert email and exit}';

    protected $description = 'Poll every portal site, store the result and email on outages, slowness and recovery';

    public function handle(SiteHealthMonitor $monitor): int
    {
        if ($this->option('test-email')) {
            $sender = $monitor->sender();
            $this->line('Sender: '.($sender ?: 'none found (set SITE_HEALTH_ALERT_FROM to a mailbox on an allowed domain)'));
            $this->line('SMTP configured: '.(\App\Support\OutboundMessageData::configured() ? 'yes' : 'no').
                ' (host '.(config('mail.mailers.smtp.host') ?: 'empty').', allowed domains: '.(implode(', ', config('outbound.allowed_domains', [])) ?: 'none').')');
            $this->line('Recipients: '.(implode(', ', config('site_health.alert_to', [])) ?: 'none (set SITE_HEALTH_ALERT_TO)'));
            $check = ['domain' => 'mail.madenorth.dev', 'url' => 'https://mail.madenorth.dev/', 'status' => 'up',
                'http_status' => 200, 'response_ms' => 0, 'error' => null, 'checked_at' => now()];
            $ok = $monitor->sendAlert('test', $check);
            $ok ? $this->info('Test email sent.') : $this->error('Test email was not sent; see the log above.');
            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $domains = $this->option('domain') ?: config('site_health.domains', []);
        foreach ($domains as $domain) {
            $check = $monitor->probe(strtolower($domain));
            $sent = $monitor->record($check, ! $this->option('no-alerts'));
            $this->line(sprintf('%-30s %-5s %4s %6s ms%s%s', $check['domain'], $check['status'],
                $check['http_status'] ?? '---', $check['response_ms'] ?? '-',
                $check['error'] ? '  '.$check['error'] : '', $sent ? "  [emailed: {$sent}]" : ''));
        }
        $monitor->prune();
        return self::SUCCESS;
    }
}
