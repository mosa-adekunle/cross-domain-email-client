<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneAnalytics extends Command
{
    protected $signature = 'analytics:prune {--days= : Keep this many days (defaults to ANALYTICS_RETENTION_DAYS)}';

    protected $description = 'Delete visit journeys older than the analytics retention period';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('analytics.retention_days', 395)));
        $deleted = DB::table('analytics_visits')->where('started_at', '<', now()->subDays($days))->delete();
        $this->info("Deleted {$deleted} visits older than {$days} days.");
        return self::SUCCESS;
    }
}
