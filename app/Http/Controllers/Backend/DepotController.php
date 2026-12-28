<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Depot;
use App\Services\DepotService;
use App\Services\OperatorService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class DepotController extends Controller
{
    public function __construct(protected DepotService $depots, protected OperatorService $operators) {}

    public function index()
    {
        return view('backend.depots.index');
    }

    /** Choices for the trip form: depots in use, of one operator. */
    public function search(Request $request)
    {
        return response()->json(Depot::where('is_active', true)
            ->when($request->integer('operator_id'), fn ($q, $id) => $q->where('operator_id', $id))
            ->where('name', 'like', '%' . $request->string('q') . '%')
            ->orderBy('name')->limit(50)->get()
            ->map(fn (Depot $d) => ['value' => $d->id, 'label' => $d->name . ($d->code ? " ({$d->code})" : '')]));
    }

    public function datatable()
    {
        return DataTables::eloquent(Depot::query()->select('depots.*')->with(['operator:id,name', 'station:id,name'])->withCount(['staff', 'schedules', 'buses']))
            ->addIndexColumn()
            ->editColumn('name', fn (Depot $d) => '<a class="fw-semibold" href="' . route('backend.depots.show', $d->id) . '">' . e($d->name) . '</a>')
            ->addColumn('operator_name', fn (Depot $d) => $d->operator?->name)
            ->addColumn('station_name', fn (Depot $d) => $d->station?->name)
            ->addColumn('status', fn (Depot $d) => '<div class="form-check form-switch cursor-pointer">
                    <input class="form-check-input" type="checkbox" aria-label="In use" ' . ($d->is_active ? 'checked' : '') . ' onclick="toggleActive(\'' . route('backend.depots.toggle-status', $d->id) . '\')">
                </div>')
            ->addColumn('action', fn (Depot $d) => '<div class="btn-group">
                    <a class="btn btn-sm btn-light-primary" title="Open" aria-label="Open ' . e($d->name) . '" href="' . route('backend.depots.show', $d->id) . '"><i class="ti ti-arrow-right"></i></a>
                    <a class="btn btn-sm btn-light-success" title="Schedules" aria-label="Schedules" href="' . route('backend.schedules.index', ['depot_id' => $d->id]) . '"><i class="ti ti-calendar-time"></i></a>
                    <button class="btn btn-sm btn-light-primary" title="Edit" aria-label="Edit" onclick="CRUD.open(' . $d->id . ')"><i class="ti ti-edit"></i></button>
                    <button class="btn btn-sm btn-light-danger" title="Delete" aria-label="Delete" onclick="CRUD.delete(' . $d->id . ')"><i class="ti ti-trash"></i></button>
                </div>')
            ->rawColumns(['name', 'status', 'action'])
            ->only(['DT_RowIndex', 'id', 'name', 'code', 'operator_name', 'station_name', 'staff_count', 'buses_count', 'schedules_count', 'status', 'action'])
            ->make(true);
    }

    public function form($id = 0)
    {
        return view('backend.depots.form', [
            'id'        => $id,
            'depot'     => $id > 0 ? $this->depots->get((int) $id) : null,
            'operators' => $this->operators->query([])->where('type', 'Government')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        DB::transaction(fn () => $this->depots->setStaff($this->depots->create(Arr::except($data, 'staff_phones')), $this->phones($data)));

        return response()->json(['message' => 'Depot added']);
    }

    public function update(Request $request, $id)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($id, $data) {
            $depot = $this->depots->update((int) $id, Arr::except($data, 'staff_phones'));
            abort_if(! $depot, 404);
            // Only when the form sent the field, so other callers never unlink anyone.
            if (array_key_exists('staff_phones', $data)) {
                $this->depots->setStaff($depot, $this->phones($data));
            }
        });

        return response()->json(['message' => 'Depot saved']);
    }

    public function toggleStatus($id)
    {
        $depot = $this->depots->get((int) $id);
        abort_if(! $depot, 404);
        $this->depots->update($depot->id, ['is_active' => ! $depot->is_active]);

        return response()->json(['message' => $depot->is_active ? 'Depot switched off: its trips are hidden and its staff cannot work' : 'Depot switched on']);
    }

    public function destroy($id)
    {
        abort_if(! $this->depots->delete((int) $id), 404);

        return response()->json(['message' => 'Depot deleted']);
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'operator_id'  => 'required|integer|exists:operators,id',
            'station_id'   => 'required|integer|exists:stations,id',
            'name'         => 'required|string|max:100',
            'code'         => 'nullable|string|max:10',
            'phone'        => 'nullable|string|max:20',
            'staff_phones' => 'nullable|string|max:2000',
        ], ['station_id.required' => 'Pick the station of this depot.']);
    }

    /** One number per line (commas work too). */
    protected function phones(array $data): array
    {
        return preg_split('/[\r\n,;]+/', (string) ($data['staff_phones'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    }
}
