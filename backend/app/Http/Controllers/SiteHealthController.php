<?php

namespace App\Http\Controllers;

use App\Support\SiteHealth\SiteHealthMonitor;
use App\Support\SiteHealth\SiteHealthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

final class SiteHealthController
{
    public function index(SiteHealthMonitor $monitor): JsonResponse
    {
        $sites = array_map(static function (array $site): array {
            foreach (['checked_at', 'status_since'] as $key) {
                $site[$key] = $site[$key] ? Carbon::parse($site[$key])->toIso8601String() : null;
            }
            return $site;
        }, $monitor->latest());
        $checked = array_values(array_filter(array_column($sites, 'checked_at')));
        $statuses = array_values(array_filter(array_column($sites, 'status')));
        return response()->json([
            'sites' => $sites,
            'overall' => [
                'status' => SiteHealthRules::overall($statuses),
                'checked_at' => $checked ? max($checked) : null,
                'counts' => array_count_values($statuses) + ['up' => 0, 'slow' => 0, 'down' => 0],
            ],
            'slow_ms' => (int) config('site_health.slow_ms', 3000),
            'timezone' => (string) config('site_health.timezone', 'America/Edmonton'),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
