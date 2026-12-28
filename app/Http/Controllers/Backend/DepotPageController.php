<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\Depot;
use App\Models\DepotSchedule;
use App\Models\Operator;
use App\Models\User;
use App\Services\DepotAccountService;
use App\Services\DepotBusService;
use App\Services\DepotService;
use App\Services\SecurityEventService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Yajra\DataTables\Facades\DataTables;

/**
 * One depot in the admin panel: overview, staff logins, buses (home depot), schedules.
 * Also the "new depot" page (details + staff logins + buses in one save).
 * Staff go through DepotService::setStaff; trips only through ScheduleService (schedules page).
 */
class DepotPageController extends Controller
{
    public function show(int $id)
    {
        $depot = Depot::with(['operator', 'station'])->findOrFail($id);
        $staff = User::where('depot_id', $id)->orderBy('name')->get();
        $seen  = PersonalAccessToken::where('tokenable_type', User::class)->whereIn('tokenable_id', $staff->pluck('id'))
            ->groupBy('tokenable_id')->selectRaw('tokenable_id, MAX(last_used_at) as seen')->pluck('seen', 'tokenable_id');

        $schedules = DepotSchedule::with('bus')->withCount('trips')->where('depot_id', $id)->orderBy('name')->get();

        return view('backend.depots.show', [
            'depot'     => $depot,
            'staff'     => $staff->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name ?: 'No name', 'phone' => SecurityEventService::mask((string) $u->phone),
                'active' => $u->is_active, 'seen' => $seen[$u->id] ?? null,
            ]),
            'schedules' => $schedules,
            'busCount'  => Bus::where('depot_id', $id)->count(),
            'noBus'     => $schedules->whereNull('bus_id')->count(),
            'canLogin'  => $this->canManageLogins(),
        ]);
    }

    public function create()
    {
        return view('backend.depots.create', [
            'operators' => Operator::where('type', 'Government')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Details + staff logins (new or existing accounts) + buses, all or nothing. PINs go back once. */
    public function store(Request $request, DepotService $depots, DepotAccountService $accounts, DepotBusService $buses)
    {
        $data = $request->validate([
            'operator_id'    => 'required|integer|exists:operators,id',
            'station_id'     => 'required|integer|exists:stations,id',
            'name'           => 'required|string|max:100',
            'code'           => 'nullable|string|max:10',
            'phone'          => 'nullable|string|max:20',
            'staff'          => 'nullable|array|max:30',
            'staff.*.mode'   => 'required|in:new,link',
            'staff.*.name'   => 'exclude_unless:staff.*.mode,new|required|string|max:100|not_regex:/[<>]/',
            'staff.*.phone'  => 'required|string|max:20',
            'bus_ids'        => 'nullable|array|max:300',
            'bus_ids.*'      => 'integer',
        ]);
        if (! empty($data['staff']) && ! $this->canManageLogins()) {
            abort(403, 'Only admins and developers can set up staff logins.');
        }

        $result = DB::transaction(function () use ($data, $depots, $accounts, $buses) {
            $depot = $depots->create(Arr::only($data, ['operator_id', 'station_id', 'name', 'code', 'phone']) + ['is_active' => true]);

            $pins = [];
            foreach ($data['staff'] ?? [] as $row) {
                if ($row['mode'] === 'new') {
                    $made   = $accounts->createStaff($depot, $row['name'], $row['phone']);
                    $pins[] = ['name' => $made['user']->name, 'phone' => $made['user']->phone, 'pin' => $made['pin']];
                } else {
                    $accounts->linkStaff($depot, $row['phone']);
                }
            }

            $moved = ! empty($data['bus_ids']) ? $buses->assign($data['bus_ids'], $depot->load('operator')) : ['moved' => [], 'skipped' => []];

            return compact('depot', 'pins', 'moved');
        });

        return response()->json([
            'message'  => "Depot {$result['depot']->name} created" . ($result['moved']['moved'] ? ' with ' . count($result['moved']['moved']) . ' buses' : '') . '.',
            'redirect' => route('backend.depots.show', $result['depot']->id),
            'pins'     => $result['pins'],
            'skipped'  => $result['moved']['skipped'],
        ])->header('Cache-Control', 'no-store');
    }

    public function buses(int $id)
    {
        Depot::findOrFail($id);
        $query = Bus::where('depot_id', $id)->withCount('trips')->select('buses.*');

        return DataTables::eloquent($query)
            ->addColumn('bus', fn (Bus $b) => '<div class="y-cell"><span>' . e($b->bus_name) . '</span><span class="y-muted">' . e($b->bus_number) . '</span></div>')
            ->addColumn('usual_for', fn (Bus $b) => e(DepotSchedule::where('bus_id', $b->id)->orderBy('name')->pluck('name')->implode(', ')) ?: '<span class="y-muted">—</span>')
            ->addColumn('status', fn (Bus $b) => $b->is_active
                ? '<span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>'
                : '<span class="y-pill y-tone-bad"><i class="ti ti-circle-x"></i>Off</span>')
            ->addColumn('action', function (Bus $b) {
                $label = e($b->bus_name . ' · ' . $b->bus_number);

                return '<div class="btn-group">'
                    . '<button type="button" class="btn btn-sm btn-light-primary" data-dp-form="movebus" data-id="' . $b->id . '" data-label="' . $label . '"'
                    . ' title="Move to another depot" aria-label="Move ' . $label . ' to another depot"><i class="ti ti-switch-horizontal"></i></button>'
                    . '<button type="button" class="btn btn-sm btn-light-danger" data-dp-remove-bus="' . $b->id . '" data-label="' . $label . '"'
                    . ' title="Take out of this depot" aria-label="Take ' . $label . ' out of this depot"><i class="ti ti-x"></i></button>'
                    . '</div>';
            })
            ->filterColumn('bus', fn ($q, $k) => $q->where(fn ($w) => $w->where('bus_name', 'like', "%{$k}%")->orWhere('bus_number', 'like', "%{$k}%")))
            ->orderColumn('bus', 'bus_name $1')
            ->rawColumns(['bus', 'usual_for', 'status', 'action'])
            ->only(['id', 'bus', 'usual_for', 'status', 'action'])
            ->make(true);
    }

    /** Buses of one Government operator for the picker; each says which depot it is in now. */
    public function busCandidates(Request $request)
    {
        $data = $request->validate(['operator_id' => 'required|integer', 'depot_id' => 'nullable|integer', 'q' => 'nullable|string|max:60']);
        $term = trim((string) ($data['q'] ?? ''));

        return response()->json(Bus::with('depot:id,name')
            ->where('operator_id', $data['operator_id'])
            ->when($data['depot_id'] ?? null, fn ($q, $d) => $q->where(fn ($w) => $w->whereNull('depot_id')->orWhere('depot_id', '!=', $d)))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('bus_name', 'like', "%{$term}%")
                ->orWhere('bus_number', 'like', "%{$term}%")
                ->orWhere('bus_number_code', 'like', '%' . preg_replace('/\W/', '', $term) . '%')))
            ->orderByRaw('depot_id IS NOT NULL')->orderBy('bus_number')->orderBy('id')->limit(30)->get()
            ->map(fn (Bus $b) => [
                'value'            => $b->id,
                'label'            => $b->bus_number . ' · ' . $b->bus_name . ' — ' . ($b->depot ? 'now at ' . $b->depot->name : 'no depot yet'),
                'customProperties' => ['elsewhere' => (bool) $b->depot],
            ]));
    }

    /** Other depots of the same operator (for "Move to another depot"). */
    public function options(int $id)
    {
        $depot = Depot::findOrFail($id);

        return response()->json([
            'depots' => Depot::where('operator_id', $depot->operator_id)->whereKeyNot($id)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($d) => ['value' => $d->id, 'label' => $d->name]),
        ]);
    }

    protected function canManageLogins(): bool
    {
        $staff = auth('staff')->user();

        return $staff && ($staff->hasRole('admin') || $staff->hasRole('developer'));
    }
}
