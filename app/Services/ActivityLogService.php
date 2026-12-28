<?php
namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Staff;
use App\Support\ActivityLogFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

class ActivityLogService
{
    /**
     * Write one audit row.
     *
     * @param Model|null $subject the changed record, when the caller has it (names it without a query)
     * @param Model|null $actor   who did it, when not the authenticated user yet (e.g. at sign-in)
     */
    public function log(
        string $action,
        ?string $modelType = null,
        ?int $modelId = null,
        ?array $changes = null,
        ?Model $subject = null,
        ?Model $actor = null,
    ): ActivityLog {
        // Panel session first, then whoever the current request authenticated as (Sanctum token).
        $actor ??= Auth::guard('staff')->user() ?? Request::user();
        $route   = Request::route();

        return ActivityLog::create([
            'actor_type'    => $actor ? get_class($actor) : null,
            'actor_id'      => $actor?->getKey(),
            'actor_label'   => $this->safely(fn () => ActivityLogFormatter::personLabel($actor)),
            'action'        => $action,
            'model_type'    => $modelType,
            'model_id'      => $modelId,
            'subject_label' => $this->safely(fn () => $this->subjectLabel($modelType, $modelId, $changes, $subject)),
            'source'        => $this->source($actor, (bool) $route),
            'request_id'    => $this->requestId(),
            'method'        => $route ? Request::method() : null,
            'route'         => $route ? mb_substr($route->uri(), 0, 191) : $this->command(),
            'changes'       => $changes ? $this->sanitize($changes) : null,
            'ip_address'    => Request::ip(),
            'user_agent'    => mb_substr((string) Request::userAgent(), 0, 191),
        ]);
    }

    /**
     * Where the change came from. HTTP requests by their URL (the panel, the fleet app, staff
     * using the API, the passenger app); anything without a route is a server command.
     */
    public function source(?Model $actor, bool $isHttp): string
    {
        if (! $isHttp) {
            return app()->runningInConsole() ? 'console' : 'system';
        }

        $path = Request::path();

        return match (true) {
            str_starts_with($path, 'backend')                                 => 'panel',
            str_starts_with($path, 'api/v1/fleet')                            => 'fleet',
            $actor instanceof Staff || str_starts_with($path, 'api/v1/staff') => 'staff_api',
            str_starts_with($path, 'api')                                     => 'app',
            default                                                           => 'system',
        };
    }

    /**
     * One id per request (or per artisan command), kept on the request object, so every row a
     * single action writes (a bus and its trips) can be shown together.
     */
    public function requestId(): string
    {
        $request = Request::instance();
        $id      = $request->attributes->get('activity_request_id');
        if (! $id) {
            $id = (string) Str::uuid();
            $request->attributes->set('activity_request_id', $id);
        }

        return $id;
    }

    /** "artisan db:seed" / "artisan tinker" for rows written from the command line. */
    protected function command(): ?string
    {
        if (! app()->runningInConsole()) {
            return null;
        }
        $argv = array_slice((array) ($_SERVER['argv'] ?? []), 0, 2);

        return $argv ? mb_substr(implode(' ', array_map(fn ($a) => basename((string) $a), $argv)), 0, 191) : null;
    }

    protected function subjectLabel(?string $type, ?int $id, ?array $changes, ?Model $subject): ?string
    {
        if (! $type) {
            return null;
        }
        if ($subject) {
            return ActivityLogFormatter::subjectLabel($type, $id, $subject->getAttributes());
        }
        // Custom calls: the stored attributes if any (deleted rows), else the record as it is now.
        $attrs = $changes['old'] ?? $changes['new'] ?? null;
        if (is_array($attrs) && $attrs) {
            $label = ActivityLogFormatter::subjectLabel($type, $id, $attrs);
            if ($label) {
                return $label;
            }
        }

        return class_exists($type) ? ActivityLogFormatter::name($type, $id) : null;
    }

    /** A naming problem must never stop the change itself from being logged. */
    protected function safely(callable $fn): ?string
    {
        try {
            $value = $fn();

            return $value === null ? null : mb_substr((string) $value, 0, 191);
        } catch (\Throwable $e) {
            Log::warning('Activity log label failed: ' . $e->getMessage());

            return null;
        }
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
