<?php
namespace App\Repositories\Eloquent;

use App\Enums\SuggestionStatus;
use App\Models\Suggestion;
use App\Repositories\Interfaces\SuggestionRepositoryInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class SuggestionRepository implements SuggestionRepositoryInterface
{
    /** proposed_for values an admin can filter by. */
    public const TYPES = ['Bus', 'Stop', 'Route', 'Trip', 'Route Stop'];

    public function paginate(array $filters = [], int $perPage = 15, bool $withInfo = false): LengthAwarePaginator
    {
        $query = Suggestion::with(['reward']);

        if ($withInfo) {
            $query->with(['user', 'admin', 'suggestable']);
        }

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->latest()->paginate($perPage);
    }

    public function queue(array $filters, int $perPage = 30, ?string $cursor = null): CursorPaginator
    {
        $query = $this->filtered($filters)
            ->where('status', $this->status($filters))
            ->with(['user:id,name']);

        $direction = $this->direction($filters);

        return $query->orderBy('created_at', $direction)->orderBy('id', $direction)
            ->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    public function statusCounts(array $filters): array
    {
        $counts = array_fill_keys(array_map(fn ($s) => $s->value, SuggestionStatus::cases()), 0);

        $rows = $this->filtered($filters)->toBase()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        foreach ($rows as $status => $total) {
            if (array_key_exists($status, $counts)) {
                $counts[$status] = (int) $total;
            }
        }

        return $counts;
    }

    public function nextInQueue(array $filters, int $afterId): ?int
    {
        $pivot = Suggestion::withTrashed()->whereKey($afterId)->first(['id', 'created_at']);
        $direction = $this->direction($filters);
        $base = fn () => $this->filtered($filters)->where('status', $this->status($filters))->whereKeyNot($afterId);

        if ($pivot) {
            $op = $direction === 'asc' ? '>' : '<';
            $next = $base()
                ->where(fn (Builder $q) => $q->where('created_at', $op, $pivot->created_at)
                    ->orWhere(fn (Builder $q) => $q->where('created_at', $pivot->created_at)->where('id', $op, $pivot->id)))
                ->orderBy('created_at', $direction)->orderBy('id', $direction)
                ->value('id');

            if ($next) {
                return (int) $next;
            }
        }

        // Reached the end: wrap round to the start of the queue.
        $first = $base()->orderBy('created_at', $direction)->orderBy('id', $direction)->value('id');

        return $first ? (int) $first : null;
    }

    /** Type and search filters (not status), shared by the queue and the tab counts. */
    protected function filtered(array $filters): Builder
    {
        $query = Suggestion::query();

        $type = $filters['type'] ?? null;
        if (is_string($type) && in_array($type, self::TYPES, true)) {
            $query->where('proposed_for', $type);
        }

        $search = is_scalar($filters['search'] ?? null) ? trim((string) $filters['search']) : '';
        if ($search !== '') {
            if (preg_match('/^#(\d{1,9})$/', $search, $m)) {
                // "#123" means the suggestion id only.
                $query->whereKey((int) $m[1]);
            } else {
                $like = '%' . addcslashes(mb_strtolower($search), '%_\\') . '%';

                $query->where(function (Builder $q) use ($like, $search) {
                    if (ctype_digit($search) && strlen($search) <= 9) {
                        $q->orWhere('id', (int) $search);
                    }

                    $q->orWhereHas('user', fn (Builder $u) => $u->whereRaw('LOWER(name) LIKE ?', [$like])->orWhere('phone', 'like', $like))
                        ->orWhereRaw('LOWER(CAST(proposed_data AS CHAR)) LIKE ?', [$like]);
                });
            }
        }

        return $query;
    }

    protected function status(array $filters): string
    {
        return SuggestionStatus::tryFrom((string) ($filters['status'] ?? ''))?->value ?? SuggestionStatus::Pending->value;
    }

    /** Pending work is oldest first by default (first in, first reviewed); history is newest first. */
    protected function direction(array $filters): string
    {
        return match ($filters['sort'] ?? null) {
            'oldest' => 'asc',
            'newest' => 'desc',
            default => $this->status($filters) === SuggestionStatus::Pending->value ? 'asc' : 'desc',
        };
    }

    public function create(array $data): Suggestion
    {
        return Suggestion::create($data);
    }

    public function find(int $id): ?Suggestion
    {
        return Suggestion::with(['user', 'suggestable'])->find($id);
    }

    public function update(int $id, array $data): bool
    {
        $suggestion = $this->find($id);
        if (! $suggestion) {
            return false;
        }

        return $suggestion->update($data);
    }

    public function delete(int $id): bool
    {
        $suggestion = $this->find($id);
        if (! $suggestion) {
            return false;
        }

        return $suggestion->delete();
    }
}
