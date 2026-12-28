<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Services\OperatorService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class OperatorController extends Controller
{
    public function __construct(
        protected OperatorService $operatorService
    ) {}

    public function index()
    {
        return view('backend.operators.index');
    }

    public function search(Request $request)
    {
        $term      = $request->get('q');
        $operators = $this->operatorService->query(['search' => $term])->limit(50)->get();

        $results = $operators->map(function ($operator) {
            return [
                'value' => $operator->id,
                'label' => $operator->name . ($operator->phone ? " ({$operator->phone})" : ''),
            ];
        });

        return response()->json($results);
    }

    public function datatable(Request $request)
    {
        $filters = [];

        $query = $this->operatorService->query($filters);

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('bus_count', function ($row) {
                return $row->buses()->count();
            })
            ->editColumn('name', fn ($row) => '<a href="' . e(route('backend.operators.show', $row->id)) . '" class="fw-semibold">' . e($row->name) . '</a>')
            ->addColumn('status', function ($row) {
                $checked = $row->is_active ? 'checked' : '';
                return '<div class="form-check form-switch cursor-pointer">
                            <input class="form-check-input" type="checkbox" ' . $checked . ' onclick="toggleActive(\'' . route('backend.operators.toggle-status', $row->id) . '\')">
                        </div>';
            })
            ->addColumn('action', function ($row) {
                return '<div class="btn-group">
                            <a class="btn btn-sm btn-light-primary" title="Open" aria-label="Open ' . e($row->name) . '" href="' . e(route('backend.operators.show', $row->id)) . '"><i class="ti ti-eye"></i></a>
                            <button class="btn btn-sm btn-light-primary" title="Edit" aria-label="Edit" onclick="CRUD.open(' . $row->id . ')"><i class="ti ti-edit"></i></button>
                            <button class="btn btn-sm btn-light-danger" title="Delete" aria-label="Delete" onclick="CRUD.delete(' . $row->id . ')"><i class="ti ti-trash"></i></button>
                        </div>';
            })
            ->rawColumns(['name', 'status', 'action'])
            ->make(true);
    }

    public function form($id = 0)
    {
        $operator = $id > 0 ? $this->operatorService->get($id) : null;
        return view('backend.operators.form', compact('operator', 'id'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'type'      => 'required|string|in:Government,Private',
            'phone'     => 'required|string|max:20',
            'email'     => 'nullable|email|max:255',
            'address'   => 'nullable|string',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'owner_phone' => 'nullable|string|max:20',
        ]);

        DB::transaction(function () use ($validated) {
            $operator = $this->operatorService->create(Arr::except($validated, 'owner_phone'));
            if (! empty($validated['owner_phone'])) {
                $this->operatorService->setOwner($operator, $validated['owner_phone']);
            }
        });

        return response()->json(['message' => 'Operator created successfully']);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'type'      => 'required|string|in:Government,Private',
            'phone'     => 'required|string|max:20',
            'email'     => 'nullable|email|max:255',
            'address'   => 'nullable|string',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
            'owner_phone' => 'nullable|string|max:20',
        ]);

        DB::transaction(function () use ($id, $validated) {
            $operator = $this->operatorService->update($id, Arr::except($validated, 'owner_phone'));
            // Only when the form sent the field, so other callers never unlink the owner.
            if ($operator && array_key_exists('owner_phone', $validated)) {
                $this->operatorService->setOwner($operator, $validated['owner_phone']);
            }
        });

        return response()->json(['message' => 'Operator updated successfully']);
    }

    public function toggleStatus(Request $request, $id)
    {
        $operator = $this->operatorService->get($id);
        $this->operatorService->update($id, ['is_active' => ! $operator->is_active]);

        return response()->json(['message' => 'Status updated successfully']);
    }

    public function destroy($id)
    {
        $this->operatorService->delete($id);
        return response()->json(['message' => 'Operator deleted successfully']);
    }
}
