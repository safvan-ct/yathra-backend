<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\BusServiceRecord;
use App\Models\CrewMember;
use App\Models\Depot;
use App\Models\FleetDocument;
use App\Models\Operator;

use App\Services\Fleet\DashboardService;
use App\Services\Fleet\DocumentService;
use App\Services\Fleet\MoneyService;
use App\Services\OperatorAccountService;
use App\Services\OperatorBusService;
use App\Services\OperatorService;
use App\Services\SecurityEventService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Yajra\DataTables\Facades\DataTables;

/**
 * One operator in the admin panel: overview, owner login, buses, crew, papers, service log, money.
 * Also the "new operator" page (details + owner login + buses in one save).
 */
class OperatorPageController extends Controller
{
    /** Words for DashboardService "attention" items. */
    public const ATTENTION = [
        'no_driver'          => ['No driver on a bus running today', 'steering-wheel', 'warn'],
        'papers_expired'     => ['Papers expired', 'file-alert', 'bad'],
        'papers_ending'      => ['Papers ending within 30 days', 'file-text', 'warn'],
        'service_due'        => ['Service due', 'tool', 'warn'],
        'collection_missing' => ['No collection noted for yesterday', 'receipt', 'info'],
    ];

    public function __construct(protected OperatorService $operators) {}

    public function show(int $id, DashboardService $dashboard)
    {
        $operator = Operator::with('owner')->findOrFail($id);
        $owner    = $operator->owner;

        return view('backend.operators.show', [
            'operator'     => $operator,
            'owner'        => $owner,
            'ownerPhone'   => $owner ? SecurityEventService::mask((string) $owner->phone) : null,
            'ownerSeen'    => $owner ? PersonalAccessToken::where('tokenable_type', $owner::class)->where('tokenable_id', $owner->id)->max('last_used_at') : null,
            'blocked'      => $this->operators->ownerBlockedReason($operator),
            'canLogin'     => $this->canManageLogins(),
            'stats'        => $dashboard->get($operator->id),
            'crewCount'    => CrewMember::where('operator_id', $id)->where('is_active', true)->count(),
            'paperCounts'  => FleetDocument::where('operator_id', $id)->get()->countBy(fn ($d) => $d->state()),
            'depots'       => $operator->type === 'Government' ? Depot::where('operator_id', $id)->orderBy('name')->get(['id', 'name', 'code', 'is_active']) : collect(),
        ]);
    }

    public function create()
    {
        return view('backend.operators.create');
    }

    /** Details + optional owner login (new or existing) + optional buses, all or nothing. */
    public function store(Request $request, OperatorAccountService $accounts, OperatorBusService $buses)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:255',
            'type'        => 'required|string|in:Government,Private',
            'phone'       => 'required|string|max:20',
            'email'       => 'nullable|email|max:255',
            'address'     => 'nullable|string|max:1000',
            'is_public'   => 'boolean',
            'owner_mode'  => 'required|in:none,new,link',
            'owner_name'  => 'exclude_unless:owner_mode,new|required|string|max:100|not_regex:/[<>]/',
            'owner_phone' => 'exclude_if:owner_mode,none|required|string|max:20',
            'bus_ids'     => 'nullable|array|max:200',
            'bus_ids.*'   => 'integer',
        ]);
        if ($data['owner_mode'] !== 'none' && ! $this->canManageLogins()) {
            abort(403, 'Only admins and developers can set up owner logins.');
        }

        $result = DB::transaction(function () use ($data, $accounts, $buses) {
            $operator = $this->operators->create(Arr::only($data, ['name', 'type', 'phone', 'email', 'address', 'is_public']) + ['is_active' => true]);

            $pin = null;
            if ($data['owner_mode'] === 'new') {
                $pin = $accounts->createOwner($operator, $data['owner_name'], $data['owner_phone'])['pin'];
            } elseif ($data['owner_mode'] === 'link') {
                $accounts->linkOwner($operator, $data['owner_phone']);
            }

            $moved = ! empty($data['bus_ids']) ? $buses->move($data['bus_ids'], $operator) : ['moved' => [], 'skipped' => []];

            return compact('operator', 'pin', 'moved');
        });

        // The PIN goes back once, in this response only (no-store), and is never saved in plain text.
        return response()->json([
            'message'  => "Operator {$result['operator']->name} created" . ($result['moved']['moved'] ? ' with ' . count($result['moved']['moved']) . ' buses' : '') . '.',
            'redirect' => route('backend.operators.show', $result['operator']->id),
            'pin'      => $result['pin'],
            'phone'    => $data['owner_mode'] === 'new' ? $this->operators->cleanPhone($data['owner_phone']) : null,
            'skipped'  => $result['moved']['skipped'],
        ])->header('Cache-Control', 'no-store');
    }

    // ---------------------------------------------------------------- tab data

    public function buses(int $id)
    {
        Operator::findOrFail($id);
        $query = Bus::where('operator_id', $id)->withCount('trips')->with('crew')->select('buses.*');

        return DataTables::eloquent($query)
            ->addColumn('bus', fn (Bus $b) => '<div class="y-cell"><span>' . e($b->bus_name) . '</span><span class="y-muted">' . e($b->bus_number) . '</span></div>')
            ->addColumn('trips', fn (Bus $b) => '<a class="y-trip-count" href="' . e(route('backend.trips.index', ['bus_id' => $b->id])) . '" title="Open timetable">'
                . '<i class="ti ti-clock" aria-hidden="true"></i>' . $b->trips_count . '</a>')
            ->addColumn('crew_names', function (Bus $b) {
                $driver = $b->crew->firstWhere('role', 'Driver');
                $other  = $b->crew->firstWhere(fn ($c) => $c->role !== 'Driver');

                return '<div class="y-cell"><span>' . ($driver ? e($driver->name) : '<span class="y-pill y-tone-warn"><i class="ti ti-alert-triangle"></i>No driver</span>')
                    . '</span><span class="y-muted">' . e($other ? $other->name . ' · ' . $other->role : '') . '</span></div>';
            })
            ->addColumn('status', fn (Bus $b) => $b->is_active
                ? '<span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>'
                : '<span class="y-pill y-tone-bad"><i class="ti ti-circle-x"></i>Off</span>')
            ->addColumn('action', function (Bus $b) {
                $driver = $b->crew->firstWhere('role', 'Driver');
                $other  = $b->crew->firstWhere(fn ($c) => $c->role !== 'Driver');
                $label  = e($b->bus_name . ' · ' . $b->bus_number);

                return '<div class="btn-group">'
                    . '<button type="button" class="btn btn-sm btn-light-primary" data-op-form="assign" data-id="' . $b->id . '" data-label="' . $label . '"'
                    . ' data-values=\'' . e(json_encode(['driver_id' => $driver?->id, 'staff_id' => $other?->id])) . '\' title="Crew" aria-label="Crew of ' . $label . '"><i class="ti ti-users"></i></button>'
                    . '<button type="button" class="btn btn-sm btn-light-danger" data-op-form="moveout" data-id="' . $b->id . '" data-label="' . $label . '"'
                    . ' title="Move to another operator" aria-label="Move ' . $label . ' to another operator"><i class="ti ti-switch-horizontal"></i></button>'
                    . '</div>';
            })
            ->filterColumn('bus', fn ($q, $k) => $q->where(fn ($w) => $w->where('bus_name', 'like', "%{$k}%")->orWhere('bus_number', 'like', "%{$k}%")))
            ->orderColumn('bus', 'bus_name $1')
            ->rawColumns(['bus', 'trips', 'crew_names', 'status', 'action'])
            ->only(['id', 'bus', 'trips', 'crew_names', 'status', 'action'])
            ->make(true);
    }

    /** Buses that can be moved to this operator (or any operator, for the new-operator page). */
    public function busCandidates(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:60', 'operator_id' => 'nullable|integer']);
        $term = trim((string) ($data['q'] ?? ''));

        return response()->json(Bus::with('operator.owner')
            ->when($data['operator_id'] ?? null, fn ($q, $op) => $q->where('operator_id', '!=', $op))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('bus_name', 'like', "%{$term}%")
                ->orWhere('bus_number', 'like', "%{$term}%")
                ->orWhere('bus_number_code', 'like', '%' . preg_replace('/\W/', '', $term) . '%')))
            ->orderBy('bus_name')->limit(30)->get()
            ->map(fn (Bus $b) => [
                'value'            => $b->id,
                'label'            => $b->bus_name . ' · ' . $b->bus_number . ' — ' . ($b->operator->name ?? 'no operator')
                    . ($b->operator?->owner ? ' (has its own owner)' : ''),
                'customProperties' => ['owned' => (bool) $b->operator?->owner],
            ]));
    }

    /** Choices for the forms on the page: buses, drivers, other crew. */
    public function options(int $id)
    {
        Operator::findOrFail($id);
        $crew = CrewMember::where('operator_id', $id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']);

        return response()->json([
            'buses'     => Bus::where('operator_id', $id)->orderBy('bus_name')->get(['id', 'bus_name', 'bus_number'])
                ->map(fn ($b) => ['value' => $b->id, 'label' => $b->bus_name . ' · ' . $b->bus_number]),
            'drivers'   => $crew->where('role', 'Driver')->values()->map(fn ($c) => ['value' => $c->id, 'label' => $c->name]),
            'staff'     => $crew->where('role', '!=', 'Driver')->values()->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ' · ' . $c->role]),
            'operators' => Operator::where('is_active', true)->whereKeyNot($id)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($o) => ['value' => $o->id, 'label' => $o->name]),
        ]);
    }

    public function crew(int $id)
    {
        Operator::findOrFail($id);
        $crew = CrewMember::with('bus')->where('operator_id', $id)->orderByDesc('is_active')->orderBy('name')->get();

        return view('backend.operators.partials.crew', ['crew' => $crew, 'operatorId' => $id]);
    }

    public function documents(int $id, DocumentService $documents)
    {
        Operator::findOrFail($id);
        $papers = $documents->list($id)->load(['bus', 'crewMember']);

        return view('backend.operators.partials.documents', ['papers' => $papers, 'operatorId' => $id]);
    }

    public function services(int $id)
    {
        Operator::findOrFail($id);
        $records = BusServiceRecord::with('bus')->where('operator_id', $id)->orderByDesc('date')->orderByDesc('id')->limit(100)->get();

        return view('backend.operators.partials.services', ['records' => $records]);
    }

    public function money(Request $request, int $id, MoneyService $money)
    {
        Operator::findOrFail($id);
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? now()->format('Y-m');

        return view('backend.operators.partials.money', ['data' => $money->month($id, $month), 'month' => $month]);
    }

    protected function canManageLogins(): bool
    {
        $staff = auth('staff')->user();

        return $staff && ($staff->hasRole('admin') || $staff->hasRole('developer'));
    }
}
