<?php
namespace App\Http\Controllers\Backend;

use App\Enums\SuggestionStatus;
use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\City;
use App\Models\District;
use App\Models\RouteNode;
use App\Models\State;
use App\Models\Station;
use App\Models\Suggestion;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Repositories\Interfaces\SuggestionRepositoryInterface;
use App\Services\ActivityLogService;
use App\Services\SuggestionService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SuggestionController extends Controller
{
    /** Queue filters (list, and review so it can say which item comes next). */
    protected const FILTER_RULES = [
        'status' => 'nullable|in:Pending,Approved,Rejected,Flagged',
        'type'   => 'nullable|in:Bus,Stop,Route,Trip,Route Stop',
        'sort'   => 'nullable|in:oldest,newest',
        'search' => 'nullable|string|max:100',
    ];

    public function __construct(
        protected SuggestionRepositoryInterface $suggestionRepository,
        protected SuggestionService $suggestionService
    ) {}

    public function index()
    {
        return view('backend.suggestions.index');
    }

    /** The live queue: one page (30 rows) of HTML plus the cursor for the next page and the tab counts. */
    public function getList(Request $request)
    {
        $request->validate([
            'cursor' => 'nullable|string|max:500',
            ...self::FILTER_RULES,
        ]);

        $filters = $this->queueFilters($request);
        $page    = $this->suggestionRepository->queue($filters, 30, $request->input('cursor'));
        $counts  = $this->suggestionRepository->statusCounts($filters);

        return response()->json([
            'html'        => view('backend.suggestions.partials.list_card', [
                'suggestions' => $page->items(),
                'status'      => $filters['status'],
            ])->render(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'counts'      => $counts,
            'total'       => $counts[$filters['status']] ?? 0,
        ]);
    }

    public function show($id)
    {
        $suggestion = $this->suggestionRepository->find($id);

        if (! $suggestion) {
            return response('<div class="card y-sg-detail-empty"><div class="y-sg-empty"><i class="ti ti-search"></i><p class="mb-0">This suggestion no longer exists.</p></div></div>', 404);
        }

        $similarItems = collect();
        $icon         = 'ti-map-pin';
        $title        = 'Potential Existing Entries';

        $metadata = [];

        if ($suggestion->proposed_for === 'Bus') {
            $name   = $suggestion->proposed_data['bus_name'] ?? '';
            $number = $suggestion->proposed_data['bus_number'] ?? '';

            if (filled($name) || filled($number)) {
                $similarItems = Bus::where(function ($q) use ($name, $number) {
                    if (filled($name)) {
                        $q->orWhere('bus_name', 'LIKE', $this->like($name));
                    }
                    if (filled($number)) {
                        $q->orWhere('bus_number', 'LIKE', $this->like($number));
                    }
                })
                    ->take(5)->get()
                    ->map(fn($item) => ['primary' => $item->bus_name, 'secondary' => $item->bus_number]);

                $icon = 'ti-bus';
            }
        } elseif ($suggestion->proposed_for === 'Stop') {
            foreach (['state_id' => State::class, 'district_id' => District::class, 'city_id' => City::class] as $key => $model) {
                if (! empty($suggestion->proposed_data[$key])) {
                    $item = $model::find($suggestion->proposed_data[$key]);

                    if ($item) {
                        $metadata[$key] = $item->name;
                    }
                }
            }

            $name = $suggestion->proposed_data['name'] ?? '';
            $code = $suggestion->proposed_data['code'] ?? '';

            if (filled($name) || filled($code)) {
                $similarItems = Station::where(function ($q) use ($name, $code) {
                    if (filled($name)) {
                        $q->orWhere('name', 'LIKE', $this->like($name));
                    }
                    if (filled($code)) {
                        $q->orWhere('code', 'LIKE', $this->like($code));
                    }
                })
                    ->take(5)->get()
                    ->map(fn($item) => ['primary' => $item->name, 'secondary' => $item->local_name ?? $item->code]);

                $icon = 'ti-map-pin';
            }
        } elseif ($suggestion->proposed_for === 'Route') {
            $originId                = $suggestion->proposed_data['origin_id'] ?? null;
            $destinationId           = $suggestion->proposed_data['destination_id'] ?? null;
            $metadata['origin']      = Station::find($originId);
            $metadata['destination'] = Station::find($destinationId);

            if ($originId || $destinationId) {
                $q = TransitRoute::with(['origin', 'destination']);
                if ($originId) {
                    $q->where('origin_id', $originId);
                }

                if ($destinationId) {
                    $q->where('destination_id', $destinationId);
                }

                $similarItems = $q->take(5)->get()
                    ->map(fn($item) => [
                        'primary'   => ($item->origin->name ?? '') . ' to ' . ($item->destination->name ?? ''),
                        'secondary' => $item->path_signature . ' (' . (int) $item->distance . 'KM)',
                    ]);

                $icon = 'ti-route';
            }
        } elseif ($suggestion->proposed_for === 'Trip') {
            $busId             = $suggestion->proposed_data['bus_id'] ?? null;
            $routeId           = $suggestion->proposed_data['route_id'] ?? null;
            $metadata['bus']   = Bus::find($busId);
            $metadata['route'] = TransitRoute::with(['origin', 'destination'])->find($routeId);

            $days = $suggestion->proposed_data['days_of_week'] ?? null;

            if ($days !== null) {
                if (is_array($days)) {
                    $dayNames               = [];
                    $allDays                = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
                    $metadata['days_array'] = $days;

                    if (count($days) === 7) {
                        foreach ($days as $index => $active) {
                            if ($active == 1 && isset($allDays[$index])) {
                                $dayNames[] = $allDays[$index];
                            }
                        }

                        if (count($dayNames) === 7) {
                            $metadata['day_name'] = 'Daily';
                        } elseif (count($dayNames) === 0) {
                            $metadata['day_name'] = 'None';
                        } else {
                            $metadata['day_name'] = implode(', ', $dayNames);
                        }
                    } else {
                        $metadata['day_name'] = implode(', ', array_map(fn($d) => is_numeric($d) ? Carbon::now()->startOfWeek()->addDays($d)->format('D') : $d, $days));
                    }
                } elseif (is_numeric($days)) {
                    $metadata['day_name'] = Carbon::now()->startOfWeek()->addDays($days)->format('l');
                } else {
                    $metadata['day_name'] = $days;
                }
            }

            $bus   = $suggestion->proposed_data['bus_id'] ?? null;
            $route = $suggestion->proposed_data['route_id'] ?? null;

            if ($bus || $route) {
                $q = Trip::with(['bus', 'route.origin', 'route.destination']);
                if ($bus) {
                    $q->where('bus_id', $bus);
                }

                if ($route) {
                    $q->where('route_id', $route);
                }

                $similarItems = $q->take(24)->get()
                    ->map(fn($item) => [
                        'primary'   => ($item->bus->bus_name ?? 'Bus') . ' @ ' . Carbon::parse($item->departure_time)->format('h:i A'),
                        // 'primary'   => ($item->bus->bus_name ?? 'Bus') . ' @ ' . Carbon::parse($item->departure_time)->format('h:i A') . ' to ' . Carbon::parse($item->arrival_time)->format('h:i A'),
                        'secondary' => ($item->route->origin->name ?? '') . ' to ' . ($item->route->destination->name ?? ''),
                    ]);

                $icon = 'ti-clock';
            }
        } elseif ($suggestion->proposed_for === 'Route Stop') {
            $routeId             = $suggestion->proposed_data['route_id'] ?? null;
            $stationId           = $suggestion->proposed_data['station_id'] ?? null;
            $routeNodeId         = $suggestion->proposed_data['before_node_id'] ?? null;
            $stopSequence        = $suggestion->proposed_data['stop_sequence'] ?? 0;
            $metadata['route']   = TransitRoute::with(['origin', 'destination'])->find($routeId);
            $metadata['station'] = Station::find($stationId);

            if ($routeId) {
                $metadata['before_stop'] = RouteNode::with('station')->where('route_id', $routeId)->where('id', $routeNodeId)->first();
            }

            if ($routeId && $stationId) {
                $similarItems = RouteNode::with(['station', 'route'])
                    ->where('route_id', $routeId)
                    ->where('station_id', $stationId)
                    ->take(5)->get()
                    ->map(fn($item) => [
                        'primary'   => 'Station: ' . ($item->station->name ?? ''),
                        'secondary' => 'Seq: ' . $item->stop_sequence . ' | Dist: ' . $item->distance_from_origin . 'km',
                    ]);

                $icon = 'ti-map-pins';
            }
        }

        // Duplicates only matter before a decision; once approved the "duplicate" is the record it created.
        if ($suggestion->status !== SuggestionStatus::Pending) {
            $similarItems = collect();
        }

        $suggestion->loadMissing('admin:id,name');
        $created = $this->createdRecord($suggestion);

        return view('backend.suggestions.partials.detail_card', compact('suggestion', 'similarItems', 'icon', 'title', 'metadata', 'created'))->render();
    }

    /** The user's full phone number, shown on request. Every reveal is written to the activity log. */
    public function phone(int $id)
    {
        $suggestion = Suggestion::with('user:id,phone')->find($id);
        if (! $suggestion || ! $suggestion->user) {
            return response()->json(['message' => 'Suggestion not found.'], 404);
        }

        app(ActivityLogService::class)->log('viewed_phone', Suggestion::class, $suggestion->id, []);

        return response()->json(['phone' => $suggestion->user->phone]);
    }

    /** What an approval created: ['label' => …, 'url' => …], or null. */
    protected function createdRecord(Suggestion $suggestion): ?array
    {
        if ($suggestion->status !== SuggestionStatus::Approved || ! $suggestion->suggestable_id) {
            return null;
        }

        $id = (int) $suggestion->suggestable_id;

        return match ($suggestion->suggestable_type) {
            Bus::class => ($bus = Bus::find($id))
                ? ['label' => "Bus {$bus->bus_name} ({$bus->bus_number})", 'url' => route('backend.trips.index', ['bus_id' => $bus->id])]
                : null,
            Station::class => ($station = Station::find($id))
                ? ['label' => "Stop {$station->name}", 'url' => route('backend.stations.index')]
                : null,
            TransitRoute::class => ($route = TransitRoute::with(['origin:id,name', 'destination:id,name'])->find($id))
                ? ['label' => 'Route ' . ($route->origin->name ?? '?') . ' → ' . ($route->destination->name ?? '?'), 'url' => route('backend.transit-routes.edit', $id)]
                : null,
            RouteNode::class => ($node = RouteNode::with('station:id,name')->find($id))
                ? ['label' => 'Stop ' . ($node->station->name ?? "#{$id}") . ' on the route', 'url' => route('backend.transit-routes.edit', $node->route_id)]
                : null,
            Trip::class => ($trip = Trip::find($id))
                ? ['label' => "Trip at " . Carbon::parse($trip->departure_time)->format('H:i'), 'url' => $trip->schedule_id ? route('backend.schedules.edit', $trip->schedule_id) : route('backend.trips.index', ['bus_id' => $trip->bus_id])]
                : null,
            default => null,
        };
    }

    public function review(Request $request, $id)
    {
        $request->validate([
            'status'      => 'required|in:Approved,Rejected,Flagged',
            'review_note' => 'nullable|string|max:1000',
            'queue'       => 'nullable|array',
            ...$this->prefixed('queue.', self::FILTER_RULES),
        ]);

        $status  = SuggestionStatus::tryFrom($request->status);
        $adminId = auth('staff')->id();

        try {
            $this->suggestionService->reviewSuggestion((int) $id, $status, $adminId, $request->review_note);
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        } finally {
            Cache::forget('backend:pending-suggestions');
        }

        return response()->json([
            'message' => 'Suggestion ' . strtolower($status->value) . '.',
            'next_id' => $this->suggestionRepository->nextInQueue($this->queueFilters($request, 'queue.'), (int) $id),
        ]);
    }

    /** Reject or flag up to 100 pending suggestions at once. Approve stays one by one (it writes real data). */
    public function bulkReview(Request $request)
    {
        $request->validate([
            'ids'         => 'required|array|min:1|max:100',
            'ids.*'       => 'integer|distinct',
            'status'      => 'required|in:Rejected,Flagged',
            'review_note' => 'nullable|string|max:1000',
        ]);

        $status  = SuggestionStatus::from($request->status);
        $adminId = auth('staff')->id();
        $done    = 0;
        $skipped = [];

        foreach ($request->ids as $id) {
            try {
                // Each one is its own locked transaction, so a processed item is skipped, never done twice.
                $this->suggestionService->reviewSuggestion((int) $id, $status, $adminId, $request->review_note);
                $done++;
            } catch (Exception $e) {
                $skipped[] = ['id' => (int) $id, 'reason' => $e->getMessage()];
            }
        }

        Cache::forget('backend:pending-suggestions');

        $message = $done . ' ' . Str::plural('suggestion', $done) . ' ' . strtolower($status->value) . '.';
        if ($skipped) {
            $message .= ' ' . count($skipped) . ' skipped (already processed or not found).';
        }

        return response()->json(['message' => $message, 'done' => $done, 'skipped' => $skipped]);
    }

    /** Filters from the request (optionally under a prefix such as "queue."): known keys only, scalars only. */
    protected function queueFilters(Request $request, string $prefix = ''): array
    {
        $filters = [];
        foreach (array_keys(self::FILTER_RULES) as $key) {
            $value         = $request->input($prefix . $key);
            $filters[$key] = is_scalar($value) && $value !== '' ? (string) $value : null;
        }
        $filters['status'] ??= SuggestionStatus::Pending->value;

        return $filters;
    }

    protected function prefixed(string $prefix, array $rules): array
    {
        return collect($rules)->mapWithKeys(fn ($rule, $key) => [$prefix . $key => $rule])->all();
    }

    protected function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }
}
