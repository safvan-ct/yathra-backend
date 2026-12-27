<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\SecurityEventService;
use App\Services\UserAdminService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Yajra\DataTables\Facades\DataTables;

/**
 * Customers = app users (phone + PIN accounts). Admin + developer only (routes/backend.php).
 * Phones are always masked; "Show" (phone()) reveals one and writes a viewed_phone log.
 */
class CustomerController extends Controller
{
    public function __construct(protected UserAdminService $admin) {}

    public function index()
    {
        return view('backend.customers.index');
    }

    public function datatable(Request $request)
    {
        $filters = $request->validate([
            'status' => 'nullable|in:active,blocked,locked',
            'trust'  => 'nullable|in:low,medium,high',
            'owners' => 'nullable|boolean',
        ]);

        $query = User::query()
            ->select('users.*')
            ->with('operator:id,name')
            ->withCount(['suggestions', 'suggestions as approved_count' => fn (Builder $q) => $q->where('status', 'Approved')])
            ->withSum('rewards as points', 'points')
            ->addSelect(['last_seen' => $this->lastSeenQuery()]);

        match ($filters['status'] ?? null) {
            'active'  => $query->where('is_active', true),
            'blocked' => $query->where('is_active', false),
            'locked'  => $query->where('login_attempts', '>=', UserAdminService::LOCK_ATTEMPTS)
                ->where('last_login_attempt', '>=', now()->subMinutes(UserAdminService::LOCK_MINUTES)),
            default   => null,
        };
        if (! empty($filters['trust'])) {
            $query->where('trust_level', $filters['trust']);
        }
        if (! empty($filters['owners'])) {
            $query->whereNotNull('operator_id');
        }

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->filterColumn('name', function (Builder $q, $keyword) {
                $q->where('name', 'like', '%' . addcslashes((string) $keyword, '%_\\') . '%');
            })
            ->filterColumn('phone', function (Builder $q, $keyword) {
                $digits = preg_replace('/\D/', '', (string) $keyword);
                if ($digits !== '') {
                    $q->where('phone', 'like', '%' . $digits . '%');
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->editColumn('name', fn (User $u) => '<a href="' . e(route('backend.customers.show', $u->id)) . '" class="fw-semibold">'
                . e($u->name ?: 'No name') . '</a>')
            ->editColumn('phone', fn (User $u) => SecurityEventService::mask((string) $u->phone))
            ->addColumn('trust', fn (User $u) => view('backend.customers.partials.trust', ['user' => $u])->render())
            ->addColumn('suggestions', fn (User $u) => $u->suggestions_count
                ? $u->suggestions_count . ' · ' . $u->approved_count . ' approved' : '0')
            ->editColumn('points', fn (User $u) => (int) $u->points)
            ->addColumn('owner_of', fn (User $u) => $u->operator?->name ?? '—')
            ->addColumn('status', fn (User $u) => view('backend.customers.partials.status', ['user' => $u])->render())
            ->editColumn('created_at', fn (User $u) => $u->created_at?->format('d M Y'))
            ->editColumn('last_seen', fn (User $u) => $u->last_seen ? \Illuminate\Support\Carbon::parse($u->last_seen)->diffForHumans() : 'Never')
            ->rawColumns(['name', 'trust', 'status'])
            // Only these keys leave the server (never the raw phone or other columns).
            ->only(['DT_RowIndex', 'id', 'name', 'phone', 'trust', 'suggestions', 'points', 'owner_of', 'status', 'created_at', 'last_seen'])
            ->make(true);
    }

    public function show(int $id)
    {
        $user = User::with('operator:id,name,type,is_active')->find($id);
        abort_unless($user, 404);

        $byStatus = $user->suggestions()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $counts   = [
            'total'    => (int) $byStatus->sum(),
            'approved' => (int) ($byStatus['Approved'] ?? 0),
            'pending'  => (int) ($byStatus['Pending'] ?? 0),
            'refused'  => (int) (($byStatus['Rejected'] ?? 0) + ($byStatus['Flagged'] ?? 0)),
        ];

        return view('backend.customers.show', [
            'user'        => $user,
            'counts'      => $counts,
            'points'      => (int) $user->rewards()->sum('points'),
            'lastSeen'    => PersonalAccessToken::where('tokenable_type', User::class)->where('tokenable_id', $user->id)->max('last_used_at'),
            'locked'      => UserAdminService::isLocked($user),
            'suggestions' => $user->suggestions()->latest('id')->limit(20)->get(['id', 'proposed_for', 'proposed_data', 'status', 'created_at']),
        ]);
    }

    public function phone(int $id)
    {
        $user = User::find($id, ['id', 'phone']);
        if (! $user) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }

        app(ActivityLogService::class)->log('viewed_phone', User::class, $user->id, []);

        return response()->json(['phone' => $user->phone]);
    }

    public function block(int $id)
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }
        $this->admin->block($user);

        return response()->json(['message' => 'Blocked. They are signed out and cannot log in until unblocked.']);
    }

    public function unblock(int $id)
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }
        $this->admin->unblock($user);

        return response()->json(['message' => 'Unblocked. They can log in again.']);
    }

    public function clearLock(int $id)
    {
        $user = User::find($id);
        if (! $user) {
            return response()->json(['message' => 'Customer not found.'], 404);
        }
        $this->admin->clearLock($user);

        return response()->json(['message' => 'Login lock cleared. They can try their PIN again.']);
    }

    /** Short label for a suggestion row, from its proposed data. */
    public static function suggestionLabel(Suggestion $s): string
    {
        $d = is_array($s->proposed_data) ? $s->proposed_data : [];

        return match ($s->proposed_for) {
            'Bus'        => trim(($d['bus_name'] ?? 'Bus') . ' · ' . ($d['bus_number'] ?? ''), ' ·'),
            'Stop'       => $d['name'] ?? 'Stop',
            'Route'      => trim(($d['origin_name'] ?? '?') . ' → ' . ($d['destination_name'] ?? '?')),
            'Trip'       => trim(($d['departure_time'] ?? '') . '–' . ($d['arrival_time'] ?? '') . ' ' . ($d['route_name'] ?? ''), ' –'),
            'Route Stop' => trim(($d['stop_name'] ?? 'Stop') . ' on ' . ($d['route_name'] ?? 'route')),
            default      => (string) $s->proposed_for,
        };
    }

    protected function lastSeenQuery()
    {
        return PersonalAccessToken::query()
            ->selectRaw('MAX(last_used_at)')
            ->whereColumn('tokenable_id', 'users.id')
            ->where('tokenable_type', User::class);
    }
}
