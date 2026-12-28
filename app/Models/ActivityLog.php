<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Audit trail. Written only through ActivityLogService (observer + explicit calls); never edited.
 * Pruned after security.activity_logs.retention_days (routes/console.php).
 */
#[Fillable([
    'actor_type', 'actor_id', 'actor_label', 'action', 'model_type', 'model_id', 'subject_label',
    'source', 'request_id', 'method', 'route', 'changes', 'ip_address', 'user_agent',
])]
class ActivityLog extends Model
{
    use HasFactory, MassPrunable;

    protected function casts(): array
    {
        return [
            'changes' => 'json',
        ];
    }

    /** Who made the change (Staff or User); null for console/system changes. */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(max(30, (int) config('security.activity_logs.retention_days', 365))));
    }
}
