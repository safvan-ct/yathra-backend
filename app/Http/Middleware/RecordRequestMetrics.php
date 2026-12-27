<?php
namespace App\Http\Middleware;

use App\Models\ApiRequestLog;
use App\Models\SlowQuery;
use App\Support\Monitoring\RequestMetrics;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Measures every request and, after the response has been sent (terminate),
 * stores one api_request_logs row for API calls plus any slow queries.
 * Only the route pattern is stored - never query strings, bodies or bindings.
 */
class RecordRequestMetrics
{
    public function __construct(protected RequestMetrics $metrics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('metrics_started_at', microtime(true));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('security.monitoring.enabled')) {
            return;
        }

        $started = $request->attributes->get('metrics_started_at', defined('LARAVEL_START') ? LARAVEL_START : microtime(true));
        $route   = mb_substr($request->route()?->uri() ?? 'unmatched', 0, 191);

        $this->metrics->paused = true;

        try {
            if ($request->is('api/*')) {
                $actor = $request->user();

                ApiRequestLog::create([
                    'method'      => $request->method(),
                    'route'       => $route,
                    'status'      => $response->getStatusCode(),
                    'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                    'query_count' => $this->metrics->queryCount,
                    'query_ms'    => (int) round($this->metrics->queryMs),
                    'memory_kb'   => (int) round(memory_get_peak_usage(true) / 1024),
                    'actor_type'  => $actor ? ($actor instanceof \App\Models\Staff ? 'staff' : 'user') : null,
                    'actor_id'    => $actor?->getKey(),
                    'ip_address'  => $request->ip(),
                ]);
            }

            foreach ($this->metrics->slowQueries as $query) {
                SlowQuery::create([
                    'sql'         => mb_substr($query['sql'], 0, 5000),
                    'sql_hash'    => sha1($query['sql']),
                    'duration_ms' => (int) round($query['ms']),
                    'route'       => $route,
                ]);
            }
        } catch (Throwable $e) {
            // Monitoring must never break the app (e.g. before the migration has run).
            Log::warning('Request metrics not recorded: ' . $e->getMessage());
        } finally {
            $this->metrics->paused = false;
        }
    }
}
