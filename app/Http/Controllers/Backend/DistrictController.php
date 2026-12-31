<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Services\DistrictService;
use App\Services\StateService;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class DistrictController extends Controller
{
    public function __construct(
        protected DistrictService $districtService,
        protected StateService $stateService
    ) {}

    public function index()
    {
        return view('backend.locations.district.index');
    }

    public function search(Request $request)
    {
        $term      = $request->get('q');
        $districts = $this->districtService->list(['search' => $term], 50)->getCollection();

        $results = $districts->map(function ($district) {
            $stateName = $district->state ? $district->state->name : 'N/A';
            return [
                'value' => $district->id,
                'label' => $district->name . " ($stateName)",
            ];
        });

        return response()->json($results);
    }

    public function datatable(Request $request)
    {
        $filters = [];
        if ($request->filled('filter')) {
            $filters['state_id'] = $request->filter;
        }

        $query = $this->districtService->list($filters, 1000)->getCollection();

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('state_name', function ($row) {
                return $row->state->name ?? 'N/A';
            })
            ->addColumn('action', function ($row) {
                return '<button class="btn btn-sm btn-primary edit-btn" data-id="' . $row->id . '">Edit</button>
                        <button class="btn btn-sm btn-danger delete-btn" data-id="' . $row->id . '">Delete</button>';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function toggleStatus(Request $request, $id)
    {
        $column = $request->get('column', 'is_active');
        $this->districtService->toggleStatus($id, $column);

        return response()->json(['message' => 'Status updated successfully']);
    }

    public function form($id = 0)
    {
        $district = null;
        $states   = collect();

        if ($id > 0) {
            $district = $this->districtService->get($id);
            if ($district && $district->state) {
                $states->push($district->state);
            }
        }

        return view('backend.locations.district.form', compact('district', 'id', 'states'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'       => 'required|string|not_regex:/[<>]/',
            'local_name' => 'nullable|string|not_regex:/[<>]/',
            'code'       => 'required|string|max:5|unique:districts,code',
            'state_id'   => 'required|exists:states,id',
        ]);

        $this->districtService->create($validated);

        return response()->json(['message' => 'District created successfully']);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name'       => 'required|string|not_regex:/[<>]/',
            'local_name' => 'nullable|string|not_regex:/[<>]/',
            'code'       => 'required|string|max:5|unique:districts,code,' . $id,
            'state_id'   => 'required|exists:states,id',
        ]);

        $this->districtService->update($id, $validated);

        return response()->json(['message' => 'District updated successfully']);
    }

    public function destroy($id)
    {
        $this->districtService->delete($id);

        return response()->json(['message' => 'District deleted successfully']);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|mimes:csv,txt']);

        $file    = $request->file('file');
        $csvData = file_get_contents($file);
        $rows    = array_map('str_getcsv', explode("\n", $csvData));
        $header  = array_shift($rows);

        $data = [];
        foreach ($rows as $row) {
            if (count($row) == count($header)) {
                $data[] = array_combine($header, $row);
            }
        }

        $results = $this->districtService->validateImport($data);

        return view('backend.locations.import_preview', [
            'type'    => 'District',
            'valid'   => $results['valid'],
            'invalid' => $results['invalid'],
            'headers' => $header,
        ]);
    }

    public function importCommit(Request $request)
    {
        // The rows went through the browser, so check them again. All or nothing.
        ['valid' => $data, 'invalid' => $invalid] = $this->districtService->checkPostedRows($request->input('data'));
        if ($invalid || ! $data) {
            $message = $invalid ? count($invalid) . ' rows are not valid. Nothing was saved. Please upload the file again.' : 'No valid data to import';

            return redirect()->route('backend.districts.index')->with('error', $message);
        }

        $this->districtService->bulkStore($data);

        return redirect()->route('backend.districts.index')->with('success', count($data) . ' Districts imported successfully');
    }
}
