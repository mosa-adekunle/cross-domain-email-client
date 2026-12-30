<?php
// Exercise the real Artisan command and the production analytics migration
// against disposable SQLite only. Never load a production database connection.
require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

$assert = static function (bool $ok, string $name): void {
    if (! $ok) {
        throw new RuntimeException($name);
    }
};

if (! extension_loaded('pdo_sqlite')) {
    throw new RuntimeException('PDO SQLite is required for the isolated retention test.');
}
foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'analytics_test', 'DB_DATABASE' => ':memory:'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
$app = require __DIR__.'/../bootstrap/app.php';
$assert(! $app->configurationIsCached(), 'Run on an uncached development configuration only');
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config([
    'database.default' => 'analytics_test',
    'database.connections' => [
        'analytics_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ],
    ],
    'analytics.retention_days' => 395,
]);
DB::setDefaultConnection('analytics_test');
$assert(DB::connection()->getDriverName() === 'sqlite' && DB::connection()->getDatabaseName() === ':memory:', 'isolation');
$assert((int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys === 1, 'SQLite foreign keys enabled');

$migration = require __DIR__.'/../database/migrations/2026_12_07_000001_create_analytics_visit_tables.php';
$migration->up();
Carbon::setTestNow(Carbon::parse('2027-02-15 03:15:00', 'UTC'));
$cutoff = now()->subDays(395);
$insert = static function (string $domain, Carbon $startedAt): int {
    $id = DB::table('analytics_visits')->insertGetId([
        'public_id' => (string) Str::uuid(), 'domain' => $domain,
        'client_visit_id' => (string) Str::uuid(), 'visitor_hash' => str_repeat('a', 64),
        'started_at' => $startedAt, 'last_seen_at' => $startedAt,
        'entry_path' => '/', 'exit_path' => '/', 'page_count' => 1,
    ]);
    DB::table('analytics_page_views')->insert([
        'visit_id' => $id, 'sequence' => 1, 'path' => '/', 'viewed_at' => $startedAt,
    ]);
    return $id;
};
$old = $insert('receiptboss.ca', $cutoff->copy()->subSecond());
$boundary = $insert('receiptboss.ca', $cutoff->copy());
$fresh = $insert('receiptboss.ca', $cutoff->copy()->addSecond());
$other = $insert('ticketneon.com', $cutoff->copy()->subDays(10));
$lookalike = $insert('receiptboss.ca.example.com', $cutoff->copy()->subDays(10));
$scoped = ['--days' => 395, '--domain' => 'receiptboss.ca'];
$exists = static fn (string $table, string $key, int $id): bool => DB::table($table)->where($key, $id)->exists();

$assert($kernel->call('analytics:prune', $scoped + ['--dry-run' => true]) === 0, 'dry run success');
$assert(str_contains($kernel->output(), 'Would delete 1 visits'), 'dry run count');
$assert(DB::table('analytics_visits')->count() === 5 && DB::table('analytics_page_views')->count() === 5, 'dry run makes no changes');
foreach (['', ' ', '%', '*.ca', 'receiptboss.ca,other.ca', 'https://receiptboss.ca', 'ReceiptBoss.ca', 'receiptboss.ca.', '127.0.0.1'] as $invalid) {
    $assert($kernel->call('analytics:prune', ['--domain' => $invalid]) === 2, 'invalid filter rejected: '.$invalid);
}
$assert(DB::table('analytics_visits')->count() === 5 && DB::table('analytics_page_views')->count() === 5, 'invalid filters never delete globally');
$assert($kernel->call('analytics:prune --domain') === 2, 'missing explicitly supplied domain rejected');

config(['analytics.retention_days' => 1]);
$assert($kernel->call('analytics:prune', $scoped) === 0, 'scoped deletion succeeds');
$assert(! $exists('analytics_visits', 'id', $old) && ! $exists('analytics_page_views', 'visit_id', $old), 'old visit and child page view removed');
foreach ([$boundary, $fresh, $other, $lookalike] as $kept) {
    $assert($exists('analytics_visits', 'id', $kept) && $exists('analytics_page_views', 'visit_id', $kept), 'boundary/fresh/other domain retained: '.$kept);
}
$assert($kernel->call('analytics:prune', $scoped) === 0 && DB::table('analytics_visits')->count() === 4, 'scoped job idempotent');

// Existing manual operation remains global and honors its configured default.
config(['analytics.retention_days' => 395]);
$assert($kernel->call('analytics:prune') === 0, 'legacy manual deletion succeeds');
$assert(DB::table('analytics_visits')->count() === 2 && DB::table('analytics_page_views')->count() === 2, 'manual default deletes old visits across domains');

$scheduled = array_values(array_filter(Schedule::events(), static fn ($event) => str_contains($event->command ?? '', 'analytics:prune')));
$assert(count($scheduled) === 1, 'one automatic analytics prune only');
$assert(str_contains($scheduled[0]->command ?? '', 'analytics:prune --domain=receiptboss.ca --days=395'), 'automatic command fixed to ReceiptBoss and 395 days');
$assert($scheduled[0]->expression === '15 3 * * *', 'daily schedule');
Carbon::setTestNow();
echo "Analytics retention smoke checks passed.\n";
