<?php
namespace App\Support\Monitoring;

use Illuminate\Database\Events\QueryExecuted;

/**
 * Per-request collector (container singleton). DB::listen feeds it in
 * AppServiceProvider; RecordRequestMetrics flushes it after the response is sent.
 */
class RequestMetrics
{
    public int $queryCount = 0;

    public float $queryMs = 0;

    /** @var array<int, array{sql: string, ms: float}> */
    public array $slowQueries = [];

    public bool $paused = false;

    public function recordQuery(QueryExecuted $query): void
    {
        if ($this->paused) {
            return;
        }

        $this->queryCount++;
        $this->queryMs += $query->time;

        // Keep at most 20 slow queries per request; bindings (user data) are never kept.
        if ($query->time >= config('security.monitoring.slow_query_ms') && count($this->slowQueries) < 20) {
            $this->slowQueries[] = ['sql' => $query->sql, 'ms' => $query->time];
        }
    }
}
