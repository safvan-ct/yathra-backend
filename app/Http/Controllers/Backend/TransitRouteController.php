<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Services\StationService;
use App\Services\TransitRouteService;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class TransitRouteController extends Controller
{
    public function __construct(
        protected TransitRouteService $routeService,
        protected StationService $stationService
    ) {}

    public function index()
    {
        return view('backend.routes.index');
    }

    public function datatable(Request $request)
    {
        $filters = $request->only(['origin_id', 'destination_id', 'is_active', 'search']);
        $query   = $this->routeService->list($filters, 1000)->getCollection();

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('origin_name', fn($row) => $row->origin->name ?? 'N/A')
            ->addColumn('destination_name', fn($row) => $row->destination->name ?? 'N/A')
            ->addColumn('stops_count', fn($row) => $row->nodes->count())
            ->addColumn('action', function ($row) {
                return '<button class="btn btn-sm btn-primary edit-btn" data-id="' . $row->id . '">Edit</button>
                        <button class="btn btn-sm btn-danger delete-btn" data-id="' . $row->id . '">Delete</button>';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    /** Choices.js search for the "Import stops" picker: [{value, label}]. */
    public function search(Request $request)
    {
        $term = $request->get('q');
        $term = is_scalar($term) ? trim((string) $term) : '';

        $routes = $this->routeService->list(['search' => $term], 30)->getCollection()
            ->when($request->integer('exclude'), fn ($c, $exclude) => $c->where('id', '!=', $exclude))
            ->loadCount('nodes');

        return response()->json($routes->map(fn ($r) => [
            'value' => $r->id,
            'label' => ($r->origin->name ?? '?') . ' → ' . ($r->destination->name ?? '?')
                . ' · ' . $r->path_signature . ' · ' . $r->nodes_count . ' stops',
        ])->values());
    }

    /** Ordered stops of one route, for importing into another. */
    public function stops(int $id)
    {
        $route = $this->routeService->get($id);
        abort_if(! $route, 404);

        $route->loadMissing('nodes.station.city');

        return response()->json([
            'stops' => $route->nodes->sortBy('stop_sequence')->values()->map(fn ($n) => [
                'station_id' => $n->station_id,
                'label'      => ($n->station->name ?? 'Station #' . $n->station_id)
                    . ($n->station?->city?->name ? ' (' . $n->station->city->name . ')' : ''),
                'distance'   => (float) $n->distance_from_origin,
                'is_active'  => (bool) $n->is_active,
            ]),
        ]);
    }

    /** Full-page editor (was a modal): new route. */
    public function create()
    {
        return view('backend.routes.editor', ['route' => null]);
    }

    /** Full-page editor: existing route with its stops (station selects preload only the stations in use). */
    public function edit(int $id)
    {
        $route = $this->routeService->get($id);
        abort_if(! $route, 404);

        $route->loadMissing(['origin.city', 'destination.city', 'nodes.station.city']);

        return view('backend.routes.editor', compact('route'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'origin_id'                    => 'required|exists:stations,id',
            'destination_id'               => 'required|exists:stations,id|different:origin_id',
            'variant'                      => 'required|string|max:50',
            'distance'                     => 'required|numeric|min:0',
            'nodes'                        => 'required|array|min:2',
            'nodes.*.station_id'           => 'required|exists:stations,id',
            'nodes.*.stop_sequence'        => 'required|integer|min:1',
            'nodes.*.distance_from_origin' => 'required|numeric|min:0',
            'nodes.*.is_active'            => 'nullable|boolean',
        ]);

        $this->routeService->create($validated);

        session()->flash('success', 'Route created');

        return response()->json(['message' => 'Route created', 'redirect' => route('backend.transit-routes.index')]);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'origin_id'                    => 'required|exists:stations,id',
            'destination_id'               => 'required|exists:stations,id|different:origin_id',
            'variant'                      => 'required|string|max:50',
            'distance'                     => 'required|numeric|min:0',
            'nodes'                        => 'required|array|min:2',
            'nodes.*.id'                   => 'nullable|integer',
            'nodes.*.station_id'           => 'required|exists:stations,id',
            'nodes.*.stop_sequence'        => 'required|integer|min:1',
            'nodes.*.distance_from_origin' => 'required|numeric|min:0',
            'nodes.*.is_active'            => 'nullable|boolean',
        ]);

        $this->routeService->update($id, $validated);

        session()->flash('success', 'Route updated');

        return response()->json(['message' => 'Route updated', 'redirect' => route('backend.transit-routes.index')]);
    }

    public function destroy($id)
    {
        $this->routeService->delete($id);

        return response()->json(['message' => 'Route deleted successfully']);
    }

    public function toggleStatus(Request $request, $id)
    {
        $column = $request->get('column', 'is_active');
        $this->routeService->toggleStatus($id, $column);

        return response()->json(['message' => 'Status updated successfully']);
    }
}
