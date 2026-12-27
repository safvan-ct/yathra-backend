<?php
namespace App\Repositories\Interfaces;

use App\Models\Suggestion;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;

interface SuggestionRepositoryInterface
{
    public function paginate(array $filters = [], int $perPage = 15, bool $withInfo = false): LengthAwarePaginator;

    /** Admin queue: filters status, type, search, sort; cursor-paged for infinite scroll. */
    public function queue(array $filters, int $perPage = 30, ?string $cursor = null): CursorPaginator;

    /** Number of suggestions per status for the given type/search filters. */
    public function statusCounts(array $filters): array;

    /** The id of the next item in the queue after the given one (same filters), or null. */
    public function nextInQueue(array $filters, int $afterId): ?int;

    public function create(array $data): Suggestion;
    public function find(int $id): ?Suggestion;
    public function update(int $id, array $data): bool;
    public function delete(int $id): bool;
}
