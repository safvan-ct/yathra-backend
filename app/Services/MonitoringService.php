<?php
namespace App\Services;

use App\Enums\SuggestionStatus;
use App\Models\ApiRequestLog;
use App\Models\SecurityEvent;
use App\Models\SlowQuery;
use App\Models\Suggestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Builds every number on the backend "System Health" page.
 * All results are cached for 60 seconds per range so the page stays cheap to open.
 */
class MonitoringService
{
    /** Range key => [label, hours, bucket]. */
    public const RANGES = [
        '24h' => ['Last 24 hours', 24, 'hour'],
        '7d'  => ['Last 7 days', 168, 'day'],
        '30d' => ['Last 30 days', 720, 'day'],
    ];

    // Thresholds behind the Healthy / Watch / Problem badges.
    public const P95_GOOD_MS   = 500;
    public const P95_WATCH_MS  = 1500;
    public const ERROR_GOOD    = 1.0; // % of requests that failed on our side (5xx)
    public const ERROR_WATCH   = 5.0;
    public const SECURITY_GOOD = 25;  // blocked / failed attempts in the range
    public const SECURITY_WATCH = 200;

    public function report(string $range): array
    {
        $range = array_key_exists($range, self::RANGES) ? $range : '24h';

        return Cache::remember("monitoring:report:{$range}", 60, function () use ($range) {
            [$label, $hours, $bucket] = self::RANGES[$range];
            $from = CarbonImmutable::now()->subHours($hours);

            $overview = $this->overview($from);

            return [
                'range'       => $range,
                'range_label' => $label,
                'generated'   => now(),
                'overview'    => $overview,
                'verdicts'    => $this->verdicts($overview),
                'timeline'    => $this->timeline($from, $hours, $bucket),
                'slowest'     => $this->slowestEndpoints($from),
                'failing'     => $this->failingEndpoints($from),
                'security'    => $this->security($from),
                'database'    => $this->database($from),
                'usage'       => $this->usage($from, $hours, $bucket),
            ];
        });
    }

    protected function overview(CarbonImmutable $from): array
    {
        $base = ApiRequestLog::where('created_at', '>=', $from);

        $totals = (clone $base)->selectRaw('COUNT(*) as total, AVG(duration_ms) as avg_ms, AVG(query_count) as avg_queries,
                SUM(CASE WHEN status >= 500 THEN 1 ELSE 0 END) as server_errors,
                SUM(CASE WHEN status >= 400 AND status < 500 THEN 1 ELSE 0 END) as client_errors')
            ->first();

        $total = (int) $totals->total;

        return [
            'requests'      => $total,
            'avg_ms'        => (int) round((float) $totals->avg_ms),
            'p95_ms'        => $this->percentile($base, 0.95, $total),
            'avg_queries'   => round((float) $totals->avg_queries, 1),
            'server_errors' => (int) $totals->server_errors,
            'client_errors' => (int) $totals->client_errors,
            'error_rate'    => $total ? round($totals->server_errors / $total * 100, 2) : 0.0,
            'security'      => SecurityEvent::where('created_at', '>=', $from)->count(),
            'slow_queries'  => SlowQuery::where('created_at', '>=', $from)->count(),
        ];
    }

    /** Healthy / Watch / Problem for each headline number, with a plain-language sentence. */
    protected function verdicts(array $o): array
    {
        $grade = fn (float $v, float $good, float $watch) => $v <= $good ? 'good' : ($v <= $watch ? 'warning' : 'critical');

        $speed = $o['requests'] ? $grade($o['p95_ms'], self::P95_GOOD_MS, self::P95_WATCH_MS) : 'good';
        $errors = $o['requests'] ? $grade($o['error_rate'], self::ERROR_GOOD, self::ERROR_WATCH) : 'good';
        $security = $grade($o['security'], self::SECURITY_GOOD, self::SECURITY_WATCH);
        $database = $o['slow_queries'] === 0 ? 'good' : ($o['slow_queries'] <= 50 ? 'warning' : 'critical');

        $all     = [$speed, $errors, $security, $database];
        $overall = in_array('critical', $all, true) ? 'critical' : (in_array('warning', $all, true) ? 'warning' : 'good');

        return [
            'overall'  => $overall,
            'speed'    => $speed,
            'errors'   => $errors,
            'security' => $security,
            'database' => $database,
        ];
    }

    protected function timeline(CarbonImmutable $from, int $hours, string $bucket): array
    {
        $expr = $this->bucketExpr('created_at', $bucket);

        $rows = ApiRequestLog::where('created_at', '>=', $from)
            ->selectRaw("{$expr} as bucket, COUNT(*) as requests, AVG(duration_ms) as avg_ms,
                SUM(CASE WHEN status >= 500 THEN 1 ELSE 0 END) as errors")
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $points = [];
        foreach ($this->buckets($from, $hours, $bucket) as $key => $label) {
            $row      = $rows->get($key);
            $points[] = [
                'label'    => $label,
                'requests' => (int) ($row->requests ?? 0),
                'avg_ms'   => $row ? (int) round((float) $row->avg_ms) : null,
                'errors'   => (int) ($row->errors ?? 0),
            ];
        }

        return $points;
    }

    protected function slowestEndpoints(CarbonImmutable $from): array
    {
        return ApiRequestLog::where('created_at', '>=', $from)
            ->selectRaw('method, route, COUNT(*) as calls, AVG(duration_ms) as avg_ms, MAX(duration_ms) as max_ms,
                AVG(query_count) as avg_queries, SUM(CASE WHEN status >= 500 THEN 1 ELSE 0 END) as errors')
            ->groupBy('method', 'route')
            ->orderByDesc('avg_ms')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'endpoint'    => "{$r->method} /{$r->route}",
                'calls'       => (int) $r->calls,
                'avg_ms'      => (int) round((float) $r->avg_ms),
                'max_ms'      => (int) $r->max_ms,
                'avg_queries' => round((float) $r->avg_queries, 1),
                'errors'      => (int) $r->errors,
                'status'      => $r->avg_ms <= self::P95_GOOD_MS ? 'good' : ($r->avg_ms <= self::P95_WATCH_MS ? 'warning' : 'critical'),
                'many_queries'=> $r->avg_queries > 25,
            ])
            ->all();
    }

    protected function failingEndpoints(CarbonImmutable $from): array
    {
        return ApiRequestLog::where('created_at', '>=', $from)
            ->where('status', '>=', 400)
            ->whereNotIn('status', [401, 422]) // expected: expired logins and form mistakes
            ->selectRaw('method, route, status, COUNT(*) as hits, MAX(created_at) as last_seen')
            ->groupBy('method', 'route', 'status')
            ->orderByDesc('hits')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'endpoint'  => "{$r->method} /{$r->route}",
                'status'    => (int) $r->status,
                'meaning'   => $this->statusMeaning((int) $r->status),
                'hits'      => (int) $r->hits,
                'last_seen' => CarbonImmutable::parse($r->last_seen),
            ])
            ->all();
    }

    protected function security(CarbonImmutable $from): array
    {
        $base = SecurityEvent::where('created_at', '>=', $from);

        $byType = (clone $base)->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');

        $types = [];
        foreach (SecurityEventService::LABELS as $type => $label) {
            $types[] = ['type' => $type, 'label' => $label, 'total' => (int) ($byType[$type] ?? 0)];
        }

        $topIps = (clone $base)->whereNotNull('ip_address')
            ->selectRaw('ip_address, COUNT(*) as total, MAX(created_at) as last_seen')
            ->groupBy('ip_address')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($r) => [
                'ip'        => $r->ip_address,
                'total'     => (int) $r->total,
                'last_seen' => CarbonImmutable::parse($r->last_seen),
            ])->all();

        $recent = (clone $base)->latest('id')->limit(25)->get()->map(fn (SecurityEvent $e) => [
            'time'       => $e->created_at,
            'label'      => SecurityEventService::LABELS[$e->type] ?? $e->type,
            'type'       => $e->type,
            'identifier' => $e->identifier,
            'route'      => $e->route,
            'ip'         => $e->ip_address,
        ])->all();

        return ['types' => $types, 'top_ips' => $topIps, 'recent' => $recent];
    }

    protected function database(CarbonImmutable $from): array
    {
        $started = microtime(true);
        $driver  = DB::connection()->getDriverName();
        $version = null;
        $tables  = [];

        try {
            DB::select('SELECT 1');
            $pingMs = round((microtime(true) - $started) * 1000, 1);

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $version = DB::selectOne('SELECT VERSION() as v')->v ?? null;
                $tables  = collect(DB::select(
                    'SELECT table_name AS name, table_rows AS row_estimate,
                            ROUND((data_length + index_length) / 1024 / 1024, 2) AS size_mb
                     FROM information_schema.tables
                     WHERE table_schema = DATABASE()
                     ORDER BY (data_length + index_length) DESC
                     LIMIT 12'
                ))->map(fn ($t) => ['name' => $t->name, 'rows' => (int) $t->row_estimate, 'size_mb' => (float) $t->size_mb])->all();
            }
        } catch (Throwable) {
            $pingMs = null;
        }

        $slow = SlowQuery::where('created_at', '>=', $from)
            ->selectRaw('sql_hash, MAX(`sql`) as sample, COUNT(*) as seen, AVG(duration_ms) as avg_ms, MAX(duration_ms) as max_ms, MAX(route) as route, MAX(created_at) as last_seen')
            ->groupBy('sql_hash')
            ->orderByDesc('seen')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'sql'       => $r->sample,
                'seen'      => (int) $r->seen,
                'avg_ms'    => (int) round((float) $r->avg_ms),
                'max_ms'    => (int) $r->max_ms,
                'route'     => $r->route,
                'last_seen' => CarbonImmutable::parse($r->last_seen),
            ])->all();

        return [
            'driver'        => $driver,
            'version'       => $version,
            'ping_ms'       => $pingMs,
            'tables'        => $tables,
            'slow'          => $slow,
            'threshold_ms'  => (int) config('security.monitoring.slow_query_ms'),
        ];
    }

    protected function usage(CarbonImmutable $from, int $hours, string $bucket): array
    {
        $statusCounts = Suggestion::where('updated_at', '>=', $from)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        $expr      = $this->bucketExpr('created_at', $bucket);
        $submitted = Suggestion::where('created_at', '>=', $from)
            ->selectRaw("{$expr} as bucket, COUNT(*) as total")->groupBy('bucket')->pluck('total', 'bucket');

        $approvedExpr = $this->bucketExpr('updated_at', $bucket);
        $approved     = Suggestion::where('updated_at', '>=', $from)->where('status', SuggestionStatus::Approved->value)
            ->selectRaw("{$approvedExpr} as bucket, COUNT(*) as total")->groupBy('bucket')->pluck('total', 'bucket');

        $series = [];
        foreach ($this->buckets($from, $hours, $bucket) as $key => $label) {
            $series[] = ['label' => $label, 'submitted' => (int) ($submitted[$key] ?? 0), 'approved' => (int) ($approved[$key] ?? 0)];
        }

        $topContributors = User::query()
            ->select('users.id', 'users.name', 'users.phone', 'users.trust_level')
            ->join('suggestions', 'suggestions.user_id', '=', 'users.id')
            ->where('suggestions.created_at', '>=', $from)
            ->whereNull('suggestions.deleted_at')
            ->selectRaw('COUNT(suggestions.id) as submitted')
            ->selectRaw("SUM(CASE WHEN suggestions.status = 'Approved' THEN 1 ELSE 0 END) as approved")
            ->groupBy('users.id', 'users.name', 'users.phone', 'users.trust_level')
            ->orderByDesc('submitted')
            ->limit(8)
            ->get()
            ->map(fn ($u) => [
                'name'        => $u->name ?: 'User #' . $u->id,
                'phone'       => SecurityEventService::mask((string) $u->phone),
                'trust_level' => $u->trust_level,
                'submitted'   => (int) $u->submitted,
                'approved'    => (int) $u->approved,
            ])->all();

        return [
            'total_users'      => User::count(),
            'new_users'        => User::where('created_at', '>=', $from)->count(),
            'active_users'     => ApiRequestLog::where('created_at', '>=', $from)->where('actor_type', 'user')->distinct()->count('actor_id'),
            'pending'          => Suggestion::where('status', SuggestionStatus::Pending->value)->count(),
            'approved'         => (int) ($statusCounts[SuggestionStatus::Approved->value] ?? 0),
            'rejected'         => (int) ($statusCounts[SuggestionStatus::Rejected->value] ?? 0),
            'series'           => $series,
            'top_contributors' => $topContributors,
        ];
    }

    /** p-th percentile of duration_ms without loading every row. */
    protected function percentile($query, float $p, int $count): int
    {
        if ($count === 0) {
            return 0;
        }

        $offset = (int) floor($p * ($count - 1));

        return (int) (clone $query)->orderBy('duration_ms')->offset($offset)->limit(1)->value('duration_ms');
    }

    /** SQL that turns a timestamp into its bucket key ("2026-12-27 14:00" or "2026-12-27"). */
    protected function bucketExpr(string $column, string $bucket): string
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return $bucket === 'hour' ? "strftime('%Y-%m-%d %H:00', {$column})" : "strftime('%Y-%m-%d', {$column})";
        }

        if ($driver === 'pgsql') {
            return $bucket === 'hour' ? "to_char({$column}, 'YYYY-MM-DD HH24:00')" : "to_char({$column}, 'YYYY-MM-DD')";
        }

        return $bucket === 'hour' ? "DATE_FORMAT({$column}, '%Y-%m-%d %H:00')" : "DATE_FORMAT({$column}, '%Y-%m-%d')";
    }

    /** Every bucket in the range, oldest first: key => human label. */
    protected function buckets(CarbonImmutable $from, int $hours, string $bucket): array
    {
        $out    = [];
        $cursor = $bucket === 'hour' ? $from->startOfHour() : $from->startOfDay();
        $end    = CarbonImmutable::now();
        $step   = $bucket === 'hour' ? 'addHour' : 'addDay';

        while ($cursor <= $end) {
            $key       = $bucket === 'hour' ? $cursor->format('Y-m-d H:00') : $cursor->format('Y-m-d');
            $out[$key] = $bucket === 'hour' ? $cursor->format('H:00') : $cursor->format('d M');
            $cursor    = $cursor->$step();
        }

        return $out;
    }

    protected function statusMeaning(int $status): string
    {
        return match (true) {
            $status === 403 => 'Not allowed',
            $status === 404 => 'Not found',
            $status === 405 => 'Wrong method',
            $status === 429 => 'Rate limited',
            $status >= 500  => 'Server error (our bug)',
            default         => 'Client error',
        };
    }
}
