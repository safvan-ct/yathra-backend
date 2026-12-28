<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fleet\Depot\DraftTripsRequest;
use App\Http\Requests\Fleet\Depot\SaveScheduleRequest;
use App\Http\Resources\Fleet\ScheduleResource;
use App\Models\Bus;
use App\Models\Depot;
use App\Models\DepotSchedule;
use App\Models\Trip;
use App\Services\Fleet\ScheduleService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** KSRTC schedules of a depot (the trips one bus runs in a day). Same rules as the depot app. */
class ScheduleController extends Controller
{
    public function __construct(protected ScheduleService $schedules) {}

    public function index(Request $request)
    {
        $depot   = Depot::with(['operator', 'station'])->findOrFail($request->integer('depot_id'));
        $filters = $request->validate(['search' => 'nullable|string|max:100']);

        return view('backend.schedules.index', [
            'depot'     => $depot,
            'search'    => $filters['search'] ?? '',
            'schedules' => $this->schedules->list($depot, $filters, 20)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form(Depot::with('operator')->findOrFail($request->integer('depot_id')), null);
    }

    public function edit(int $id)
    {
        $schedule = $this->schedule($id);

        return $this->form($schedule->depot, $schedule);
    }

    protected function form(Depot $depot, ?DepotSchedule $schedule)
    {
        // The first buses for "Usual bus"; the rest are found by typing (buses/search).
        $buses = Bus::where('operator_id', $depot->operator_id)->where('is_active', true)->orderBy('bus_number')->limit(20)->get();
        if ($schedule?->bus && ! $buses->contains('id', $schedule->bus_id)) {
            $buses->prepend($schedule->bus);
        }

        return view('backend.schedules.form', [
            'depot'    => $depot,
            'schedule' => $schedule ? (new ScheduleResource($schedule->load(['trips.route.origin', 'trips.route.destination'])))->resolve() : null,
            'buses'    => $buses,
        ]);
    }

    public function draft(DraftTripsRequest $request)
    {
        $v = $request->validated();

        return response()->json($this->schedules->draft((int) $v['route_id'], $v['first'], (int) $v['length'], (int) $v['wait'], (int) $v['count']));
    }

    public function store(SaveScheduleRequest $request)
    {
        $depot = Depot::findOrFail($request->validate(['depot_id' => 'required|integer'])['depot_id']);
        $this->schedules->create($depot, $request->validated());

        return $this->saved($request, $depot, 'Schedule added');
    }

    public function update(SaveScheduleRequest $request, int $id)
    {
        $depot = $this->schedule($id)->depot;
        $this->schedules->update($depot, $id, $request->validated());

        return $this->saved($request, $depot, 'Schedule saved');
    }

    public function destroy(int $id)
    {
        $this->schedules->delete($this->schedule($id)->depot, $id);

        return response()->json(['message' => 'Schedule deleted']);
    }

    /** The trips a Government bus already has become schedules of a depot. */
    public function fromBus(Request $request)
    {
        $v = $request->validate([
            'bus_id'       => 'required|integer|exists:buses,id',
            'depot_id'     => 'required|integer|exists:depots,id',
            'name'         => 'required|string|max:55|not_regex:/[<>]/',
            'service_type' => ['required', Rule::in(Trip::SERVICE_TYPES)],
        ]);
        $depot = Depot::findOrFail($v['depot_id']);
        $made  = $this->schedules->adopt(Bus::findOrFail($v['bus_id']), $depot, $v['name'], $v['service_type']);

        return $this->saved($request, $depot, $made->count() === 1 ? 'Trips moved to schedule ' . $made[0]->name : 'Trips moved to ' . $made->count() . ' schedules, because they run on different days');
    }

    protected function schedule(int $id): DepotSchedule
    {
        return DepotSchedule::with(['depot.operator', 'bus'])->findOrFail($id);
    }

    protected function saved(Request $request, Depot $depot, string $message)
    {
        $request->session()->flash('success', $message);

        return response()->json(['message' => $message, 'redirect' => route('backend.schedules.index', ['depot_id' => $depot->id])]);
    }
}
