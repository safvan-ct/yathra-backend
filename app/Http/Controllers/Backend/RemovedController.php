<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Bus;
use App\Models\Depot;
use App\Models\Operator;
use App\Models\Staff;
use App\Models\Trip;
use App\Models\User;
use App\Services\RestoreService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/** "Removed" page: soft-deleted buses and trips, with Restore (RestoreService). */
class RemovedController extends Controller
{
    private const DAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

    public function __construct(protected RestoreService $restore) {}

    public function index()
    {
        return view('backend.removed.index', ['operators' => Operator::orderBy('name')->get(['id', 'name'])]);
    }

    public function buses(Request $request)
    {
        $operatorId = $request->validate(['operator_id' => 'nullable|integer'])['operator_id'] ?? null;

        $query = Bus::onlyTrashed()->with('operator:id,name')->select('buses.*')
            ->when($operatorId, fn ($q) => $q->where('operator_id', $operatorId));

        return DataTables::eloquent($query)
            ->addColumn('bus', fn (Bus $b) => $this->cell($b->bus_name, $b->bus_number))
            ->addColumn('operator_name', fn (Bus $b) => e($b->operator->name ?? '—'))
            ->addColumn('removed', fn (Bus $b) => $this->cell($b->deleted_at?->format('d M Y, g:i A'), 'by ' . $this->removedBy(Bus::class, $b->id)))
            ->addColumn('trips_with_it', fn (Bus $b) => $this->restore->tripsRemovedWith($b)->count())
            ->addColumn('action', fn (Bus $b) => $this->button('bus', $b->id, "Restore bus {$b->bus_name}?"))
            ->rawColumns(['bus', 'operator_name', 'removed', 'action'])
            ->only(['id', 'bus', 'bus_name', 'bus_number', 'operator_name', 'removed', 'deleted_at', 'trips_with_it', 'action'])
            ->make(true);
    }

    public function trips(Request $request)
    {
        $operatorId = $request->validate(['operator_id' => 'nullable|integer'])['operator_id'] ?? null;

        $query = Trip::onlyTrashed()->select('trips.*')
            ->with(['bus' => fn ($q) => $q->withTrashed()->select('id', 'bus_name', 'bus_number', 'deleted_at'), 'depot' => fn ($q) => $q->withTrashed(), 'route.origin:id,name', 'route.destination:id,name'])
            ->when($operatorId, fn ($q) => $q->where(fn ($w) => $w->whereIn('bus_id', Bus::withTrashed()->where('operator_id', $operatorId)->select('id'))
                ->orWhereIn('depot_id', Depot::withTrashed()->where('operator_id', $operatorId)->select('id'))));

        return DataTables::eloquent($query)
            ->addColumn('bus_label', function (Trip $t) {
                $bus = $t->bus;
                if (! $bus) {
                    return $t->depot ? $this->cell($t->depot->name . ' depot', $t->service_type) : '—';
                }
                $sub = $bus->trashed()
                    ? '<span class="y-pill y-tone-bad"><i class="ti ti-trash"></i>Bus removed</span>'
                    : e($bus->bus_number);

                return '<div class="y-cell"><span>' . e($bus->bus_name) . '</span><span class="y-muted">' . $sub . '</span></div>';
            })
            ->addColumn('trip', fn (Trip $t) => $this->cell(
                substr((string) $t->departure_time, 0, 5) . '–' . substr((string) $t->arrival_time, 0, 5) . ' · ' . $this->days((array) $t->days_of_week),
                $t->route ? ($t->route->origin->name ?? '?') . ' → ' . ($t->route->destination->name ?? '?') : 'Route removed'))
            ->addColumn('removed', fn (Trip $t) => $this->cell($t->deleted_at?->format('d M Y, g:i A'), 'by ' . $this->removedBy(Trip::class, $t->id)))
            ->addColumn('action', fn (Trip $t) => $this->button('trip', $t->id,
                'Restore the ' . substr((string) $t->departure_time, 0, 5) . ' trip?', (bool) $t->bus?->trashed()))
            ->rawColumns(['bus_label', 'trip', 'removed', 'action'])
            ->only(['id', 'bus_label', 'trip', 'removed', 'action'])
            ->make(true);
    }

    /** Two-line table cell: main text over a muted line (both escaped). */
    protected function cell(?string $main, ?string $sub): string
    {
        return '<div class="y-cell"><span>' . e($main ?? '—') . '</span><span class="y-muted">' . e($sub ?? '') . '</span></div>';
    }

    public function restoreBus(int $id)
    {
        try {
            ['bus' => $bus, 'restored' => $restored, 'skipped' => $skipped] = $this->restore->restoreBus($id);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        $message = "Bus {$bus->bus_name} is back with {$restored} " . ($restored === 1 ? 'trip' : 'trips') . '.';
        if ($skipped) {
            $message .= ' Not restored because they clash: ' . implode('; ', $skipped) . '.';
        }
        $message .= ' Crew and replacement-bus entries are not restored; set them again in Yathra Fleet.';

        return response()->json(['message' => $message, 'restored_trips' => $restored, 'skipped' => $skipped]);
    }

    public function restoreTrip(int $id)
    {
        try {
            $this->restore->restoreTrip($id);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['message' => 'Trip restored. It shows in search and the timetable again.']);
    }

    /** "Fleet owner · Name" / "Staff · Name" from the latest delete log row. */
    protected function removedBy(string $type, int $id): string
    {
        $log = ActivityLog::where('model_type', $type)->where('model_id', $id)->where('action', 'deleted')
            ->latest('id')->first(['actor_type', 'actor_id']);
        if (! $log || ! $log->actor_type) {
            return 'Unknown';
        }

        return match ($log->actor_type) {
            User::class  => 'Fleet owner · ' . (User::find($log->actor_id)?->name ?: 'no name'),
            Staff::class => 'Staff · ' . (Staff::find($log->actor_id)?->name ?? 'unknown'),
            default      => class_basename($log->actor_type),
        };
    }

    protected function days(array $flags): string
    {
        if (count(array_filter($flags)) === 7) {
            return 'Every day';
        }

        return collect(self::DAYS)->filter(fn ($d, $i) => ! empty($flags[$i]))->implode(' ') ?: '—';
    }

    protected function button(string $kind, int $id, string $title, bool $disabled = false): string
    {
        $url = route($kind === 'bus' ? 'backend.removed.restore-bus' : 'backend.removed.restore-trip', $id);

        if ($disabled) {
            return '<button type="button" class="btn btn-sm btn-light" disabled title="Restore its bus first">'
                . '<i class="ti ti-arrow-back-up me-1"></i>Restore</button>';
        }

        return '<button type="button" class="btn btn-sm btn-light-primary" data-restore="' . e($url) . '" data-kind="' . $kind . '"'
            . ' data-title="' . e($title) . '"><i class="ti ti-arrow-back-up me-1"></i>Restore</button>';
    }
}
