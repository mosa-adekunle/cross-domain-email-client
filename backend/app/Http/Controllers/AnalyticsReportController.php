<?php

namespace App\Http\Controllers;

use App\Support\Analytics\VisitClassifier as Classifier;
use App\Support\Analytics\VisitSort;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Admin-only (auth:web) read API for the portal dashboard. */
final class AnalyticsReportController
{
    private const ACTIVE_SECONDS = 90;

    public function summary(Request $request): JsonResponse
    {
        [$domains, $selected] = $this->domains($request);
        $days = max(1, min(90, (int) $request->query('days', 14)));
        $tz = $this->timezone($request);
        $tracked = (array) config('analytics.domains', []);
        if ($selected !== null && ! in_array($selected, $tracked, true)) {
            return $this->json(['tracked' => false, 'domain' => $selected, 'tracked_domains' => $tracked]);
        }
        $since = Carbon::now($tz)->startOfDay()->subDays($days - 1);
        $sinceUtc = $since->copy()->utc();
        $base = fn (): Builder => DB::table('analytics_visits')->whereIn('domain', $domains)->where('started_at', '>=', $sinceUtc);
        $visits = fn (): Builder => $this->filters($base(), $request);
        $pages = fn (): Builder => $this->filters(DB::table('analytics_page_views as p')->join('analytics_visits as v', 'v.id', '=', 'p.visit_id')
            ->whereIn('v.domain', $domains)->where('v.started_at', '>=', $sinceUtc), $request, 'v.');
        // Counts for the Humans / Bots switch (owner filter applied, traffic not).
        $traffic = $this->filters($base(), $request, '', false)
            ->selectRaw('coalesce(sum(case when is_bot then 0 else 1 end),0) as humans, coalesce(sum(case when is_bot then 1 else 0 end),0) as bots')->first();

        $totals = $visits()->selectRaw('count(*) as visits, count(distinct coalesce(visitor_id, visitor_hash)) as visitors, coalesce(sum(page_count),0) as page_views,'
            .' coalesce(avg(extract(epoch from (coalesce(ended_at, last_seen_at) - started_at))),0) as avg_seconds,'
            .' coalesce(sum(case when page_count <= 1 then 1 else 0 end),0) as bounces,'
            .' coalesce(sum(case when is_owner then 1 else 0 end),0) as owner_visits')->first();
        $byDay = $visits()->selectRaw('(started_at at time zone ?)::date as day, count(*) as visits, count(distinct coalesce(visitor_id, visitor_hash)) as visitors', [$tz])
            ->groupBy('day')->get()->keyBy(fn ($row) => (string) $row->day);
        $daily = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $since->copy()->addDays($i)->toDateString();
            $daily[] = ['date' => $date, 'visitors' => (int) ($byDay[$date]->visitors ?? 0), 'visits' => (int) ($byDay[$date]->visits ?? 0)];
        }
        $rank = static fn ($query, string $column): array => $query->selectRaw("$column as label, count(*) as count")
            ->groupByRaw($column)->orderByDesc('count')->orderBy('label')->limit(6)->get()
            ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->count])->all();

        $result = [
            'tracked' => true,
            'domain' => $selected,
            'tracked_domains' => $tracked,
            'days' => $days,
            'filters' => ['traffic' => $this->traffic($request), 'includeOwner' => $request->boolean('include_owner')],
            'trafficCounts' => ['humans' => (int) $traffic->humans, 'bots' => (int) $traffic->bots],
            'timezone' => $tz,
            'totals' => [
                'visits' => (int) $totals->visits,
                'visitors' => (int) $totals->visitors,
                'pageViews' => (int) $totals->page_views,
                'avgSessionSeconds' => (int) round((float) $totals->avg_seconds),
                'bounceRate' => $totals->visits ? round($totals->bounces / $totals->visits, 3) : 0,
                'ownerVisits' => (int) $totals->owner_visits,
            ],
            'daily' => $daily,
            'topPages' => $rank($pages(), 'p.path'),
            'entryPages' => $rank($visits(), 'entry_path'),
            'exitPages' => $rank($visits(), 'exit_path'),
            'referrers' => $rank($visits(), "coalesce(referrer_host, 'Direct')"),
            'devices' => $rank($visits(), "coalesce(device, 'Unknown')"),
            'browsers' => $rank($visits(), "coalesce(browser, 'Other')"),
            'countries' => $rank($visits(), "coalesce(country, 'Unknown')"),
        ];
        if ($selected === null) {
            $result['perDomain'] = $visits()->selectRaw('domain, count(*) as visits, count(distinct coalesce(visitor_id, visitor_hash)) as visitors, coalesce(sum(page_count),0) as page_views,'
                .' coalesce(avg(extract(epoch from (coalesce(ended_at, last_seen_at) - started_at))),0) as avg_seconds')
                ->groupBy('domain')->get()->map(fn ($row) => [
                    'domain' => $row->domain, 'visits' => (int) $row->visits, 'visitors' => (int) $row->visitors,
                    'pageViews' => (int) $row->page_views, 'avgSessionSeconds' => (int) round((float) $row->avg_seconds),
                ])->all();
        }
        return $this->json($result);
    }

    public function visits(Request $request): JsonResponse
    {
        [$domains] = $this->domains($request);
        $perPage = max(5, min(100, (int) $request->query('per_page', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $visitor = strtolower((string) $request->query('visitor', ''));
        $query = $this->filters(DB::table('analytics_visits')->whereIn('domain', $domains), $request)
            ->when(preg_match('/^[0-9a-f]{8,64}$/', $visitor) === 1, fn ($q) => $q->where('visitor_id', 'like', $visitor.'%'));
        $total = (clone $query)->count();
        $sort = VisitSort::key($request->query('sort'));
        $direction = VisitSort::direction($request->query('dir'));
        foreach (VisitSort::expressions($sort) as $expression) {
            // NULLs (e.g. visits recorded before visitor ids) always sort last.
            $query->orderByRaw($expression.' '.$direction.' NULLS LAST');
        }
        $rows = $query->orderByDesc('started_at')->orderByDesc('id')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $counts = $this->visitCounts($rows);
        return $this->json([
            'visits' => $rows->map(fn ($row) => $this->visit($row, $counts))->all(),
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'sort' => $sort,
            'dir' => $direction,
        ]);
    }

    public function show(string $publicId): JsonResponse
    {
        $row = DB::table('analytics_visits')->where('public_id', $publicId)
            ->whereIn('domain', (array) config('analytics.domains', []))->first();
        if (! $row) return $this->json(['message' => 'Visit not found.'], 404);
        $views = DB::table('analytics_page_views')->where('visit_id', $row->id)->orderBy('sequence')->get();
        $leftAt = $this->leftAt($row);
        $pages = [];
        foreach ($views as $index => $view) {
            $next = $views[$index + 1] ?? null;
            $end = $view->left_at ? Carbon::parse($view->left_at) : ($next ? Carbon::parse($next->viewed_at) : $leftAt);
            $pages[] = [
                'sequence' => (int) $view->sequence,
                'path' => $view->path,
                'title' => $view->title,
                'viewedAt' => Carbon::parse($view->viewed_at)->toIso8601String(),
                'leftAt' => $end?->toIso8601String(),
                'seconds' => $end ? max(0, (int) Carbon::parse($view->viewed_at)->diffInSeconds($end, true)) : null,
                'engagedSeconds' => (int) $view->engaged_seconds,
            ];
        }
        return $this->json(['visit' => $this->visit($row, $this->visitCounts(collect([$row]))) + ['pages' => $pages]]);
    }

    /** Owner's private "this is me" links, one per tracked site. */
    public function ownerLinks(): JsonResponse
    {
        $secret = AnalyticsCollectController::secret();
        $links = array_map(fn (string $domain) => [
            'domain' => $domain,
            'url' => 'https://'.$domain.'/#mn-owner='.Classifier::ownerToken($secret, $domain),
            'forgetUrl' => 'https://'.$domain.'/#mn-owner=off',
        ], (array) config('analytics.domains', []));
        return $this->json(['links' => $links]);
    }

    /** @return array<string, array{total: int, ordinals: array<int, int>}> visits per visitor and each visit's number */
    private function visitCounts($rows): array
    {
        $ids = $rows->pluck('visitor_id')->filter()->unique()->values()->all();
        if (! $ids) return [];
        $all = DB::table('analytics_visits')->whereIn('visitor_id', $ids)->orderBy('started_at')->orderBy('id')->get(['id', 'visitor_id']);
        $result = [];
        foreach ($all as $visit) {
            $entry = $result[$visit->visitor_id] ?? ['total' => 0, 'ordinals' => []];
            $entry['total']++;
            $entry['ordinals'][(int) $visit->id] = $entry['total'];
            $result[$visit->visitor_id] = $entry;
        }
        return $result;
    }

    /** humans (default) | bots | all */
    private function traffic(Request $request): string
    {
        $value = (string) $request->query('traffic', 'humans');
        return in_array($value, ['humans', 'bots', 'all'], true) ? $value : 'humans';
    }

    /**
     * Owner visits are excluded unless include_owner=1 (owner decision 2026-12-08),
     * and only humans are shown unless traffic=bots|all.
     */
    private function filters(Builder $query, Request $request, string $prefix = '', bool $withTraffic = true): Builder
    {
        if (! $request->boolean('include_owner')) $query->where($prefix.'is_owner', false);
        if ($withTraffic) {
            $traffic = $this->traffic($request);
            if ($traffic !== 'all') $query->where($prefix.'is_bot', $traffic === 'bots');
        }
        return $query;
    }

    private function visit(object $row, array $counts = []): array
    {
        $started = Carbon::parse($row->started_at);
        $active = $row->ended_at === null && Carbon::parse($row->last_seen_at)->gt(now()->subSeconds(self::ACTIVE_SECONDS));
        $left = $this->leftAt($row);
        return [
            'id' => $row->public_id,
            'domain' => $row->domain,
            // Short pseudonymous label; null for visits recorded before 2026-12-08.
            'visitor' => $row->visitor_id ? substr($row->visitor_id, 0, 8) : null,
            'visitorVisits' => $row->visitor_id ? ($counts[$row->visitor_id]['total'] ?? 1) : null,
            'visitNumber' => $row->visitor_id ? ($counts[$row->visitor_id]['ordinals'][(int) $row->id] ?? null) : null,
            'isOwner' => (bool) $row->is_owner,
            'isBot' => (bool) ($row->is_bot ?? false),
            'botReason' => $row->bot_reason ?? null,
            'startedAt' => $started->toIso8601String(),
            'leftAt' => $active ? null : $left->toIso8601String(),
            // "reported" = the browser told us it left; "estimated" = last heartbeat.
            'leftAtSource' => $active ? null : ($row->ended_at ? 'reported' : 'estimated'),
            'active' => $active,
            'durationSeconds' => max(0, (int) $started->diffInSeconds($active ? now() : $left, true)),
            'pageCount' => (int) $row->page_count,
            'entryPath' => $row->entry_path,
            'exitPath' => $row->exit_path,
            'referrer' => $row->referrer_host ?? 'Direct',
            'utm' => array_filter(['source' => $row->utm_source, 'medium' => $row->utm_medium, 'campaign' => $row->utm_campaign]),
            'country' => $row->country,
            'device' => $row->device,
            'browser' => $row->browser,
            'os' => $row->os,
        ];
    }

    private function leftAt(object $row): Carbon
    {
        return Carbon::parse($row->ended_at ?? $row->last_seen_at);
    }

    /** @return array{0: list<string>, 1: ?string} */
    private function domains(Request $request): array
    {
        $tracked = (array) config('analytics.domains', []);
        $domain = strtolower(trim((string) $request->query('domain', '')));
        if ($domain === '') return [$tracked, null];
        return [in_array($domain, $tracked, true) ? [$domain] : [], $domain];
    }

    private function timezone(Request $request): string
    {
        $tz = (string) $request->query('tz', 'UTC');
        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC';
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }
}
