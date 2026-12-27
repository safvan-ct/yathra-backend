<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Monitoring row for the System Health dashboard.
 * Not observed by ActivityLogObserver. Pruned daily by `model:prune`
 * after security.monitoring.retention_days.
 */
class ApiRequestLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $table = 'api_request_logs';

    protected $fillable = ['method', 'route', 'status', 'duration_ms', 'query_count', 'query_ms', 'memory_kb', 'actor_type', 'actor_id', 'ip_address'];

    protected $casts = ['created_at' => 'datetime'];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(config('security.monitoring.retention_days', 30)));
    }
}
