<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\Depot;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Services\BusService;
use App\Services\TransitRouteService;
use App\Services\TripBusService;
use App\Services\TripService;
use App\Support\TripTimetable;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class TripController extends Controller
{
    public function __construct(
        protected TripService $tripService,
        protected BusService $busService,
        protected TransitRouteService $routeService
    ) {}

    /** With ?bus_id: the bus's timetable page. Without: every trip in one table. */
    public function index(Request $request)
    {
        if ($request->filled('bus_id')) {
            $bus = Bus::with('operator')->find($request->integer('bus_id'));
            abort_if(! $bus, 404);

            // A Government bus: its trips can move to a depot, where they are handled as schedules.
            $depots = $bus->operator?->type === 'Government' ? Depot::where('operator_id', $bus->operator_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect();

            return view('backend.trips.timetable', ['bus' => $bus, 'depots' => $depots] + TripTimetable::forBus($bus->id));
        }

        return view('backend.trips.index');
    }

    /** HTML partial: day bar + trip list for one bus (reloaded after every change). */
    public function list(int $busId)
    {
        $bus = Bus::find($busId);
        abort_if(! $bus, 404);

        return view('backend.trips.partials.list', ['bus' => $bus] + TripTimetable::forBus($bus->id));
    }

    public function datatable(Request $request)
    {
        $filters = [];
        if ($request->filled('bus_id')) {
            $filters['bus_id'] = $request->bus_id;
        }

        $query = $this->tripService->list($filters, 1000)->getCollection();

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('bus_label', fn ($row) => e($row->bus ? $row->bus->bus_name . ' · ' . $row->bus->bus_number : ($row->depot->name ?? '?') . ' depot · ' . $row->service_type))
            ->addColumn('time', fn ($row) => substr($row->departure_time, 0, 5) . ' → ' . substr($row->arrival_time, 0, 5))
            ->addColumn('route_label', fn ($row) => e(($row->route->origin->name ?? '?') . ' → ' . ($row->route->destination->name ?? '?')))
            ->addColumn('days_label', fn ($row) => e(TripTimetable::planLabel($row)))
            ->addColumn('status_pill', fn ($row) => view('backend.trips.partials.status', ['status' => $row->status])->render())
            ->addColumn('action', fn ($row) => '<a class="btn btn-sm btn-light-primary" href="' . ($row->schedule_id ? route('backend.schedules.edit', $row->schedule_id) : route('backend.trips.index', ['bus_id' => $row->bus_id])) . '" title="Open timetable" aria-label="Open timetable"><i class="ti ti-calendar-time"></i></a>')
            ->rawColumns(['status_pill', 'action'])
            ->make(true);
    }

    /**
     * Side-panel form. Modes (query): copy_of={id}&mode=duplicate|return.
     *  - duplicate: same route/days/status, departure left for the user, duration kept
     *  - return: reverse route, departs after the source's arrival + layover
     */
    public function form(Request $request, $id = 0)
    {
        $trip  = $id > 0 ? $this->tripService->get((int) $id) : null;
        $busId = (int) ($trip?->bus_id ?? $request->query('bus_id'));
        $mode  = $trip ? 'edit' : 'create';

        $prefill = [
            'route'     => $trip?->route,
            'departure' => $trip ? substr($trip->departure_time, 0, 5) : '',
            'arrival'   => $trip ? substr($trip->arrival_time, 0, 5) : '',
            'days'      => $trip ? array_map('intval', (array) $trip->days_of_week) : [1, 1, 1, 1, 1, 1, 1],
            'status'    => $trip->status ?? 'Active',
            'is_active' => $trip ? (bool) $trip->is_active : true,
            'duration'  => null,
            'layover'   => 15,
        ];
        $source = null;
        $noReverse = false;

        if (! $trip && $request->filled('copy_of') && ($source = $this->tripService->get($request->integer('copy_of')))) {
            $busId    = $source->bus_id;
            $mode     = $request->query('mode') === 'return' ? 'return' : 'duplicate';
            $duration = TripTimetable::minutes($source->arrival_time) - TripTimetable::minutes($source->departure_time);

            $prefill['days']     = array_map('intval', (array) $source->days_of_week);
            $prefill['status']   = $source->status === 'Cancelled' ? 'Active' : $source->status;
            $prefill['duration'] = $duration;

            if ($mode === 'duplicate') {
                $prefill['route'] = $source->route;
            } else {
                $prefill['route'] = $this->reverseRoute($source->route);
                $noReverse        = ! $prefill['route'];
                $dep              = TripTimetable::minutes($source->arrival_time) + $prefill['layover'];
                if ($dep + $duration < 24 * 60) {
                    $prefill['departure'] = TripTimetable::hhmm($dep);
                    $prefill['arrival']   = TripTimetable::hhmm($dep + $duration);
                }
            }
        }

        $prefill['route']?->loadMissing(['origin', 'destination']);

        return view('backend.trips.form', compact('trip', 'busId', 'mode', 'prefill', 'source', 'noReverse'));
    }

    public function store(Request $request)
    {
        $trip = $this->tripService->create($this->validated($request));

        return response()->json(['message' => 'Trip added', 'id' => $trip->id]);
    }

    public function update(Request $request, $id)
    {
        $trip = $this->tripService->update((int) $id, $this->validated($request));
        abort_if(! $trip, 404);

        return response()->json(['message' => 'Trip updated']);
    }

    public function repeat(Request $request)
    {
        $v = $request->validate([
            'bus_id'         => 'required|exists:buses,id',
            'route_id'       => 'required|exists:routes,id',
            'first'          => 'required|date_format:H:i',
            'length'         => 'required|integer|min:1|max:1200',
            'every'          => 'required|integer|min:5|max:720',
            'until'          => 'required|date_format:H:i',
            'days_of_week'   => 'required|array|size:7',
            'days_of_week.*' => 'in:0,1',
            'status'         => 'required|in:Active,Delayed,Cancelled',
        ], $this->messages());
        $this->assertSomeDay($v['days_of_week']);

        $created = $this->tripService->createRepeating(
            ['bus_id' => $v['bus_id'], 'route_id' => $v['route_id'], 'days_of_week' => $v['days_of_week'], 'status' => $v['status'], 'is_active' => true],
            $v['first'], (int) $v['length'], (int) $v['every'], $v['until']
        );

        return response()->json(['message' => count($created) . ' trips added', 'count' => count($created)]);
    }

    /** Buses a trip of this bus can move to: active buses of the same operator (none for Government). */
    public function otherBuses(int $busId)
    {
        $bus = Bus::with('operator')->find($busId);
        abort_if(! $bus, 404);
        if ($bus->operator?->type === 'Government') {
            return response()->json([]);
        }

        return response()->json(Bus::where('operator_id', $bus->operator_id)->whereKeyNot($bus->id)->where('is_active', true)
            ->withCount('trips')->orderBy('bus_name')->orderBy('id')->get()
            ->map(fn (Bus $b) => ['value' => $b->id, 'label' => "{$b->bus_number} · {$b->bus_name} — {$b->trips_count} " . str('trip')->plural($b->trips_count)]));
    }

    /** Move picked weekly trips to another bus of the same operator. */
    public function changeBus(Request $request, TripBusService $buses)
    {
        $v = $request->validate([
            'bus_id'     => 'required|integer',
            'to_bus_id'  => 'required|integer',
            'trip_ids'   => 'required|array|min:1|max:200',
            'trip_ids.*' => 'integer',
        ], ['trip_ids.required' => 'Tick at least one trip.', 'to_bus_id.required' => 'Pick the bus to move them to.']);
        $from = Bus::findOrFail($v['bus_id']);
        $to   = Bus::find($v['to_bus_id']) ?? abort(422, 'That bus no longer exists.');

        $result = $buses->change($from, $to, $v['trip_ids']);
        $count  = count($result['moved']);
        $message = $count ? "Moved {$count} " . str('trip')->plural($count) . " to {$to->bus_name}." : 'No trip was moved.';

        return response()->json(['message' => $message] + $result, $count ? 200 : 422);
    }

    public function toggleStatus(Request $request, $id)
    {
        $trip = $this->tripService->get((int) $id);
        abort_if(! $trip, 404);
        $this->tripService->update((int) $id, ['is_active' => ! $trip->is_active]);

        return response()->json(['message' => $trip->is_active ? 'Trip hidden from the app' : 'Trip shown in the app']);
    }

    public function destroy($id)
    {
        $this->tripService->delete((int) $id);

        return response()->json(['message' => 'Trip deleted']);
    }

    protected function validated(Request $request): array
    {
        $v = $request->validate([
            'bus_id'         => 'required|exists:buses,id',
            'route_id'       => 'required|exists:routes,id',
            'departure_time' => 'required|date_format:H:i',
            'arrival_time'   => 'required|date_format:H:i',
            'days_of_week'   => 'required|array|size:7',
            'days_of_week.*' => 'in:0,1',
            'status'         => 'required|in:Active,Delayed,Cancelled',
            'is_active'      => 'boolean',
        ], $this->messages());
        $this->assertSomeDay($v['days_of_week']);

        $v['days_of_week'] = array_map('intval', array_values($v['days_of_week']));
        $v['is_active']    = $request->boolean('is_active');

        return $v;
    }

    protected function assertSomeDay(array $days): void
    {
        if (! in_array(1, array_map('intval', $days), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['days_of_week' => ['Pick at least one day the trip runs.']]);
        }
    }

    protected function messages(): array
    {
        return [
            'route_id.required'        => 'Pick a route.',
            'departure_time.required'  => 'Enter the departure time.',
            'arrival_time.required'    => 'Enter the arrival time.',
            'first.required'           => 'Enter the first departure.',
            'until.required'           => 'Enter the last departure.',
        ];
    }

    /** Same stations swapped; prefer the same variant, then any active route. */
    protected function reverseRoute(?TransitRoute $route): ?TransitRoute
    {
        if (! $route) {
            return null;
        }

        return TransitRoute::where('origin_id', $route->destination_id)
            ->where('destination_id', $route->origin_id)
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN path_signature = ? THEN 0 ELSE 1 END', [$route->path_signature])
            ->first();
    }
}
