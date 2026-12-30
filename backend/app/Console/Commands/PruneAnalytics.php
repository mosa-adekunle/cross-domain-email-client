<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneAnalytics extends Command
{
    protected $signature = 'analytics:prune
        {--days= : Keep this many days (defaults to ANALYTICS_RETENTION_DAYS)}
        {--domain= : Limit deletion to one exact lower-case domain (no wildcards)}
        {--dry-run : Count matching visits without deleting anything}';

    protected $description = 'Delete visit journeys older than the analytics retention period';

    public function handle(): int
    {
        // Missing domain preserves the existing manual all-domain command. An
        // explicitly empty/invalid filter must fail rather than prune globally.
        $domain = $this->option('domain');
        if ($domain !== null || $this->input->hasParameterOption('--domain', true)) {
            if (! is_string($domain)
                || strlen($domain) > 253
                || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $domain)
                || filter_var($domain, FILTER_VALIDATE_IP) !== false) {
                $this->error('Pass one exact lower-case domain, for example --domain=receiptboss.ca.');
                return self::INVALID;
            }
        }

        $days = max(1, (int) ($this->option('days') ?: config('analytics.retention_days', 395)));
        $query = DB::table('analytics_visits')->where('started_at', '<', now()->subDays($days));
        if ($domain !== null) {
            $query->where('domain', '=', $domain);
        }
        $scope = $domain === null ? '' : " for {$domain}";
        if ($this->option('dry-run')) {
            $count = $query->count();
            $this->info("Would delete {$count} visits older than {$days} days{$scope} (dry run).");
            return self::SUCCESS;
        }
        // The foreign key cascades deletion to the associated page views.
        $deleted = $query->delete();
        $this->info("Deleted {$deleted} visits older than {$days} days{$scope}.");
        return self::SUCCESS;
    }
}
