<?php

namespace App\Console\Commands;

use App\Mail\SiteHealthDigestMail;
use App\Support\SiteHealth\SiteHealthMonitor;
use Illuminate\Console\Command;

final class SendSiteHealthDigest extends Command
{
    protected $signature = 'site-health:digest {--to=* : Send to these addresses instead of SITE_HEALTH_ALERT_TO} {--dry-run : Print the report without sending}';

    protected $description = 'Email the daily report: health of every site and unique visitors in the last 24 hours';

    public function handle(SiteHealthMonitor $monitor): int
    {
        $sites = $monitor->latest();
        $visitors = $monitor->visitors(24);
        foreach ($sites as $s) {
            $this->line(sprintf('%-30s %-6s %5d visitors', $s['domain'], $s['status'] ?? '-', $visitors[$s['domain']]['visitors'] ?? 0));
        }
        $mail = new SiteHealthDigestMail($sites, $visitors);
        $this->line('Total unique visitors: '.$mail->totalVisitors());
        if ($this->option('dry-run')) return self::SUCCESS;
        $ok = $monitor->deliver($mail, ['kind' => 'digest'], $this->option('to'));
        $ok ? $this->info('Daily report sent.') : $this->error('Daily report was not sent; see the log above.');
        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
