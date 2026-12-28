<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Services\BusService;
use App\Services\OperatorService;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class BusController extends Controller
{
    public function __construct(
        protected BusService $busService,
        protected OperatorService $operatorService
    ) {}

    public function index()
    {
        return view('backend.buses.index');
    }

    /** Choices for "Usual bus" on the schedule form: buses in use, of one operator. */
    public function search(Request $request)
    {
        $request->validate(['operator_id' => 'required|integer', 'q' => 'nullable|string|max:100']);
        $words = trim((string) $request->query('q'));
        $code  = preg_replace('/[^A-Z0-9]/', '', strtoupper($words)); // "kl-15 a" finds "KL 15 A 1234"

        return response()->json(Bus::where('operator_id', $request->integer('operator_id'))
            ->where('is_active', true)
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('bus_name', 'like', "%{$words}%")
                ->when($code !== '', fn ($c) => $c->orWhere('bus_number_code', 'like', "%{$code}%"))))
            ->orderBy('bus_number')->limit(50)->get()
            ->map(fn (Bus $bus) => ['value' => $bus->id, 'label' => "{$bus->bus_number} · {$bus->bus_name}"])
            ->prepend(['value' => '', 'label' => 'No usual bus']));
    }

    public function datatable(Request $request)
    {
        $filters = [];
        if ($request->filled('operator_id')) {
            $filters['operator_id'] = $request->operator_id;
        }

        // trips_count: one grouped COUNT query for the whole page (soft-deleted trips excluded).
        $query = $this->busService->list($filters, 1000)->getCollection()->loadCount('trips');

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('operator_name', function ($row) {
                return $row->operator->name ?? 'N/A';
            })
            ->addColumn('status', function ($row) {
                $checked = $row->is_active ? 'checked' : '';
                return '<div class="form-check form-switch cursor-pointer">
                            <input class="form-check-input" type="checkbox" ' . $checked . ' onclick="toggleActive(\'' . route('backend.buses.toggle-status', $row->id) . '\')">
                        </div>';
            })
            ->addColumn('action', function ($row) {
                return '<div class="btn-group">
                            <button class="btn btn-sm btn-light-success trips-btn" data-id="' . $row->id . '" title="Manage trips" aria-label="Manage trips"><i class="ti ti-calendar"></i></button>
                            <button class="btn btn-sm btn-light-primary" title="Edit" aria-label="Edit" onclick="CRUD.open(' . $row->id . ')"><i class="ti ti-edit"></i></button>
                            <button class="btn btn-sm btn-light-danger" title="Delete" aria-label="Delete" onclick="CRUD.delete(' . $row->id . ')"><i class="ti ti-trash"></i></button>
                        </div>';
            })
            ->rawColumns(['status', 'action'])
            ->make(true);
    }

    public function form($id = 0)
    {
        $bus       = $id > 0 ? $this->busService->get($id) : null;
        $operators = collect();
        if ($bus && $bus->operator) {
            $operators->push($bus->operator);
        }
        return view('backend.buses.form', compact('bus', 'id', 'operators'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'operator_id' => 'required|exists:operators,id',
            'bus_name'    => 'required|string|max:255|not_regex:/[<>]/',
            'bus_number'  => 'required|string|max:5|unique:buses,bus_number',
            'category'    => 'required|string|in:Sleeper,Seater,AC,Ordinary',
            'bus_color'   => 'required|string|in:Blue,Green,Red,White',
            'total_seats' => 'required|integer|min:1',
            'is_active'   => 'boolean',
        ]);

        $this->busService->create($validated);

        return response()->json(['message' => 'Bus created successfully']);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'operator_id' => 'required|exists:operators,id',
            'bus_name'    => 'required|string|max:255|not_regex:/[<>]/',
            'bus_number'  => 'required|string|max:5|unique:buses,bus_number,' . $id,
            'category'    => 'required|string|in:Sleeper,Seater,AC,Ordinary',
            'bus_color'   => 'required|string|in:Blue,Green,Red,White',
            'total_seats' => 'required|integer|min:1',
            'is_active'   => 'boolean',
        ]);

        $this->busService->update($id, $validated);

        return response()->json(['message' => 'Bus updated successfully']);
    }

    public function toggleStatus(Request $request, $id)
    {
        $bus = $this->busService->get($id);
        $this->busService->update($id, ['is_active' => ! $bus->is_active]);

        return response()->json(['message' => 'Bus status updated successfully']);
    }

    public function destroy($id)
    {
        $this->busService->delete($id);
        return response()->json(['message' => 'Bus deleted successfully']);
    }
}
