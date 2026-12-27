<?php
namespace App\Http\Controllers\Backend;

use App\Enums\SuggestionStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Bus;
use App\Models\Operator;
use App\Models\Station;
use App\Models\Suggestion;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Services\MonitoringService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Admin home: work to do, network counts, recent activity and (for admin/developer) a health summary.
 * Counts and the activity feed are cached for 60 seconds.
 */
class DashboardController extends Controller
{
    public function __construct(protected MonitoringService $monitoringService) {}

    public function index(): View
    {
        $staff      = auth('staff')->user();
        $canMonitor = $staff?->roles->whereIn('name', ['admin', 'developer'])->isNotEmpty();

        $data = Cache::remember('backend:dashboard', 60, fn () => [
            'network'  => $this->network(),
            'todo'     => $this->todo(),
            'activity' => $this->activity(),
        ]);

        return view('backend.dashboard', $data + [
            'staff'          => $staff,
            'canSeeActivity' => $canMonitor, // same roles as the activity-logs routes
            'greeting' => $this->greeting(),
            'health'   => $canMonitor ? $this->monitoringService->report('24h') : null,
        ]);
    }

    /** One COUNT/SUM query per table: total + active. */
    protected function network(): array
    {
        $count = fn (string $model) => $model::query()
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active')
            ->first();

        $tiles = [
            ['label' => 'Buses', 'icon' => 'bus', 'model' => Bus::class, 'route' => 'backend.buses.index'],
            ['label' => 'Stations', 'icon' => 'map-pin', 'model' => Station::class, 'route' => 'backend.stations.index'],
            ['label' => 'Routes', 'icon' => 'route', 'model' => TransitRoute::class, 'route' => 'backend.transit-routes.index'],
            ['label' => 'Trips', 'icon' => 'calendar-time', 'model' => Trip::class, 'route' => 'backend.buses.index'],
            ['label' => 'Operators', 'icon' => 'building-community', 'model' => Operator::class, 'route' => 'backend.operators.index'],
        ];

        return array_map(function ($tile) use ($count) {
            $row = $count($tile['model']);
            unset($tile['model']);

            return $tile + ['total' => (int) $row->total, 'active' => (int) $row->active, 'inactive' => (int) $row->total - (int) $row->active];
        }, $tiles);
    }

    protected function todo(): array
    {
        $oldestPending = Suggestion::where('status', SuggestionStatus::Pending->value)->min('created_at');

        return [
            'pending'          => Suggestion::where('status', SuggestionStatus::Pending->value)->count(),
            'oldest_pending'   => $oldestPending ? \Carbon\Carbon::parse($oldestPending) : null,
            'buses_no_trips'   => Bus::where('is_active', true)->doesntHave('trips')->count(),
            'inactive_routes'  => TransitRoute::where('is_active', false)->count(),
        ];
    }

    protected function activity(): array
    {
        return ActivityLog::with('actor')->latest('id')->limit(8)->get()->map(function (ActivityLog $log) {
            $model = $log->model_type ? Str::headline(class_basename($log->model_type)) : 'record';
            $verb  = match (true) {
                str_starts_with($log->action, 'create') => ['added', 'plus', 'y-tone-good'],
                str_starts_with($log->action, 'update') => ['updated', 'pencil', 'y-tone-info'],
                str_contains($log->action, 'delete')    => ['deleted', 'trash', 'y-tone-bad'],
                default                                 => [str_replace('_', ' ', $log->action), 'point', 'y-tone-brand'],
            };

            return [
                'id'    => $log->id,
                'actor' => $log->actor?->name ?: ($log->actor_type ? class_basename($log->actor_type) . ' #' . $log->actor_id : 'System'),
                'verb'  => $verb[0],
                'icon'  => $verb[1],
                'tone'  => $verb[2],
                'what'  => strtolower($model) . ($log->model_id ? ' #' . $log->model_id : ''),
                'when'  => $log->created_at,
            ];
        })->all();
    }

    protected function greeting(): string
    {
        $hour = (int) now()->format('G');

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default    => 'Good evening',
        };
    }
}
