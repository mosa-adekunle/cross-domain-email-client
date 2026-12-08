<?php

namespace App\Http\Controllers;

use App\Support\SiteHealth\SiteHealthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SiteHealthController
{
    public function index(): JsonResponse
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
                'checked_at' => isset($check->checked_at) ? Carbon::parse($check->checked_at)->toIso8601String() : null,
                'status_since' => isset($state->status_since) ? Carbon::parse($state->status_since)->toIso8601String() : null,
            ];
        }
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
