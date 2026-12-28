<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Bus;
use App\Models\Staff;
use App\Models\Suggestion;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\User;
use App\Support\ActivityLogFormatter as Fmt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Yajra\DataTables\Facades\DataTables;

/**
 * Audit log for investigations (admin + developer). Read-only: there is no edit or delete.
 * Filters live in the URL so a filtered view can be shared as a link.
 */
class ActivityLogController extends Controller
{
    public function index()
    {
        // Filter choices come from what is actually in the table (cached briefly; the table can be large).
        $options = Cache::remember('backend:activity-log-options', 300, fn () => [
            'actions' => ActivityLog::query()->distinct()->orderBy('action')->pluck('action')->all(),
            'types'   => ActivityLog::query()->whereNotNull('model_type')->distinct()->pluck('model_type')
                ->mapWithKeys(fn ($t) => [class_basename($t) => Fmt::type($t)])->sort()->all(),
        ]);

        return view('backend.activity-logs.index', [
            'actions' => collect($options['actions'])->mapWithKeys(fn ($a) => [$a => Fmt::action($a)[0]])->sort()->all(),
            'types'   => $options['types'],
            'sources' => collect(Fmt::SOURCES)->map(fn ($s) => $s[0])->all(),
            'staff'   => Staff::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function datatable(Request $request)
    {
        $filters = $this->filters($request);

        $query = ActivityLog::query()
            ->with('actor')
            ->select('activity_logs.*')
            ->tap(fn (Builder $q) => $this->applyFilters($q, $filters));

        return DataTables::eloquent($query)
            ->addColumn('when', fn (ActivityLog $l) => '<span title="' . e($l->created_at->format('d M Y, g:i:s A')) . '">'
                . e($l->created_at->format('d M, g:i A')) . '</span><span class="d-block y-muted small">' . e($l->created_at->diffForHumans()) . '</span>')
            ->addColumn('who', fn (ActivityLog $l) => $this->whoCell($l))
            ->addColumn('what', fn (ActivityLog $l) => Fmt::actionPill($l->action))
            ->addColumn('record', fn (ActivityLog $l) => $this->recordCell($l))
            ->addColumn('summary', fn (ActivityLog $l) => e(Fmt::summary($l)))
            ->addColumn('ip', fn (ActivityLog $l) => e((string) $l->ip_address))
            ->addColumn('view', fn (ActivityLog $l) => '<button type="button" class="btn btn-sm btn-light-primary y-log-view" data-id="' . $l->id . '"'
                . ' title="Details" aria-label="Details of entry ' . $l->id . '"><i class="ti ti-eye"></i></button>')
            ->orderColumn('when', 'activity_logs.id $1')
            ->filter(fn (Builder $q) => $this->search($q, (string) $request->input('search.value')), false)
            ->rawColumns(['when', 'who', 'what', 'record', 'view'])
            ->only(['id', 'when', 'who', 'what', 'record', 'summary', 'ip', 'view'])
            ->make(true);
    }

    public function show(int $id)
    {
        $log = ActivityLog::with('actor')->findOrFail($id);

        $related = $log->request_id
            ? ActivityLog::where('request_id', $log->request_id)->whereKeyNot($log->id)->orderBy('id')->limit(50)->get()
            : collect();

        $actorParam = $log->actor_type ? strtolower(class_basename($log->actor_type)) . ':' . $log->actor_id : null;

        return view('backend.activity-logs.show', [
            'log'        => $log,
            'who'        => $this->actorName($log),
            'record'     => $this->recordName($log),
            'type'       => Fmt::type($log->model_type),
            'source'     => Fmt::source($log->source),
            'rows'       => Fmt::rows($log->changes),
            'related'    => $related,
            'recordUrl'  => $this->recordUrl($log),
            'links'      => array_filter([
                'record' => $log->model_type && $log->model_id ? $this->indexUrl(['type' => class_basename($log->model_type), 'record' => $log->model_id]) : null,
                'actor'  => $actorParam ? $this->indexUrl(['actor' => $actorParam]) : null,
                'ip'     => $log->ip_address ? $this->indexUrl(['ip' => $log->ip_address]) : null,
                'people' => $log->actor_type === User::class ? route('backend.customers.show', $log->actor_id) : null,
            ]),
        ]);
    }

    // ---------------------------------------------------------------- filters

    /** Validated filters (query string): from/to dates, source, action, type, record, actor, ip, request. */
    protected function filters(Request $request): array
    {
        $f = $request->validate([
            'from'    => 'nullable|date_format:Y-m-d',
            'to'      => 'nullable|date_format:Y-m-d',
            'source'  => 'nullable|string|in:' . implode(',', array_keys(Fmt::SOURCES)) . ',none',
            'action'  => 'nullable|string|max:50',
            'type'    => 'nullable|string|alpha|max:50',
            'record'  => 'nullable|integer|min:1',
            'actor'   => ['nullable', 'string', 'regex:/^(none|(staff|user):\d+)$/'],
            'ip'      => 'nullable|string|max:45',
            'request' => 'nullable|uuid',
        ]);

        return array_filter($f, fn ($v) => $v !== null && $v !== '');
    }

    protected function applyFilters(Builder $q, array $f): void
    {
        if (isset($f['from'])) {
            $q->where('created_at', '>=', Carbon::parse($f['from'])->startOfDay());
        }
        if (isset($f['to'])) {
            $q->where('created_at', '<=', Carbon::parse($f['to'])->endOfDay());
        }
        if (isset($f['source'])) {
            $f['source'] === 'none' ? $q->whereNull('source') : $q->where('source', $f['source']);
        }
        if (isset($f['action'])) {
            $q->where('action', $f['action']);
        }
        if (isset($f['type'])) {
            // Stored as the full class name; match on the short name the page sends.
            $q->where(fn ($w) => $w->where('model_type', 'App\\Models\\' . $f['type'])->orWhere('model_type', $f['type']));
        }
        if (isset($f['record'])) {
            $q->where('model_id', $f['record']);
        }
        if (isset($f['actor'])) {
            if ($f['actor'] === 'none') {
                $q->whereNull('actor_id');
            } else {
                [$kind, $id] = explode(':', $f['actor']);
                $q->where('actor_type', $kind === 'staff' ? Staff::class : User::class)->where('actor_id', (int) $id);
            }
        }
        if (isset($f['ip'])) {
            $q->where('ip_address', $f['ip']);
        }
        if (isset($f['request'])) {
            $q->where('request_id', $f['request']);
        }
    }

    /** Box search: "#123" = record or entry id, an IP address, or text in names / action / route. */
    protected function search(Builder $q, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }
        if (preg_match('/^#(\d+)$/', $term, $m)) {
            $q->where(fn ($w) => $w->where('model_id', (int) $m[1])->orWhere('activity_logs.id', (int) $m[1]));

            return;
        }
        if (filter_var($term, FILTER_VALIDATE_IP)) {
            $q->where('ip_address', $term);

            return;
        }
        $like = '%' . addcslashes(mb_substr($term, 0, 100), '%_\\') . '%';
        $q->where(fn ($w) => $w->where('subject_label', 'like', $like)
            ->orWhere('actor_label', 'like', $like)
            ->orWhere('action', 'like', $like)
            ->orWhere('route', 'like', $like));
    }

    // ---------------------------------------------------------------- cells

    protected function whoCell(ActivityLog $l): string
    {
        [$source, $icon] = Fmt::source($l->source);
        $kind            = $l->actor_type === Staff::class ? 'Staff' : ($l->actor_type === User::class ? ($l->source === 'fleet' ? 'Fleet owner' : 'App user') : null);
        $sub             = '<i class="ti ti-' . $icon . '" aria-hidden="true"></i> ' . e($source) . ($kind ? ' · ' . $kind : '');

        return '<div class="y-cell"><span>' . e($this->actorName($l)) . '</span><span class="y-muted">' . $sub . '</span></div>';
    }

    protected function recordCell(ActivityLog $l): string
    {
        if (! $l->model_type) {
            return '<span class="y-muted">—</span>';
        }

        return '<div class="y-cell"><span>' . e($this->recordName($l)) . '</span><span class="y-muted">'
            . e(Fmt::type($l->model_type)) . ($l->model_id ? ' #' . $l->model_id : '') . '</span></div>';
    }

    /** Name kept in the row; for rows written before names were kept, the account as it is now. */
    protected function actorName(ActivityLog $l): string
    {
        if ($l->actor_label) {
            return $l->actor_label;
        }
        if (! $l->actor_type) {
            return $l->source === 'console' ? 'Server command' : 'System / not recorded';
        }

        return Fmt::personLabel($l->actor) ?? Fmt::type($l->actor_type) . ' #' . $l->actor_id . ' (deleted)';
    }

    protected function recordName(ActivityLog $l): string
    {
        return $l->subject_label
            ?? Fmt::subjectLabel($l->model_type, $l->model_id, $l->changes['old'] ?? $l->changes['new'] ?? [])
            ?? Fmt::type($l->model_type) . ' #' . $l->model_id;
    }

    /** Link to the record's own page in the panel, only while it still exists. */
    protected function recordUrl(ActivityLog $l): ?string
    {
        if (! $l->model_type || ! $l->model_id || ! class_exists($l->model_type)) {
            return null;
        }
        $class = $l->model_type;
        if (! $class::query()->whereKey($l->model_id)->exists()) {
            return null; // removed (soft-deleted rows are excluded here) or gone
        }

        return match ($class) {
            User::class         => route('backend.customers.show', $l->model_id),
            Bus::class          => route('backend.trips.index', ['bus_id' => $l->model_id]),
            Trip::class         => ($busId = Trip::whereKey($l->model_id)->value('bus_id')) ? route('backend.trips.index', ['bus_id' => $busId]) : null,
            TransitRoute::class => route('backend.transit-routes.edit', $l->model_id),
            Suggestion::class   => route('backend.suggestions.index', [
                'status' => Suggestion::whereKey($l->model_id)->first()?->status?->value ?? 'Pending', 'id' => $l->model_id,
            ]),
            default             => null,
        };
    }

    protected function indexUrl(array $params): string
    {
        return route('backend.activity-logs.index', $params + ['range' => 'all']);
    }
}
