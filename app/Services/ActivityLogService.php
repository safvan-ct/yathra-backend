<?php
namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class ActivityLogService
{
    public function log(string $action, ?string $modelType = null, ?int $modelId = null, ?array $changes = null): ActivityLog
    {
        $actorId   = null;
        $actorType = null;

        // Panel session first, then whoever the current request authenticated as (Sanctum token).
        $actor = Auth::guard('staff')->user() ?? Request::user();

        if ($actor) {
            $actorId   = $actor->getKey();
            $actorType = get_class($actor);
        }

        return ActivityLog::create([
            'actor_type' => $actorType,
            'actor_id'   => $actorId,
            'action'     => $action,
            'model_type' => $modelType,
            'model_id'   => $modelId,
            'changes'    => $changes ? $this->sanitize($changes) : null,
            'ip_address' => Request::ip(),
            'user_agent' => mb_substr((string) Request::userAgent(), 0, 191),
        ]);
    }

    /**
     * Drop secrets (security.never_log) and mask personal fields (security.mask_in_logs)
     * at any depth, e.g. ['new' => ['phone' => ...]] or ['phone' => ['old' => .., 'new' => ..]].
     */
    public function sanitize(array $data, ?string $parentKey = null): array
    {
        $never = config('security.never_log', []);
        $mask  = config('security.mask_in_logs', []);

        foreach ($data as $key => $value) {
            $field = is_string($key) && ! in_array($key, ['old', 'new'], true) ? $key : $parentKey;

            if (is_string($key) && in_array($key, $never, true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->sanitize($value, $field);
            } elseif ($field && in_array($field, $mask, true) && is_scalar($value) && $value !== '') {
                $data[$key] = SecurityEventService::mask((string) $value);
            }
        }

        return $data;
    }
}
