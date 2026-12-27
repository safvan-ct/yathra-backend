<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\FleetEntry;
use App\Repositories\Interfaces\FleetEntryRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Collection, expenses and profit of an owner. */
class MoneyService
{
    public function __construct(protected FleetEntryRepositoryInterface $entries) {}

    /** $month: "2026-12". Totals of the month, per bus (best first, the whole business last), and every entry. */
    public function month(int $operatorId, string $month): array
    {
        $entries = $this->entries->between($operatorId, ...$this->range($month));
        $perBus  = $entries->groupBy(fn (FleetEntry $e) => $e->bus_id ?? 0)
            ->map(fn (Collection $rows) => ['bus' => $rows[0]->bus?->only(['id', 'bus_name', 'bus_number'])] + $this->totals($rows))
            ->sortBy([fn ($a, $b) => [$a['bus'] === null, -$a['profit']] <=> [$b['bus'] === null, -$b['profit']]])
            ->values()->all();

        return ['month' => $month] + $this->totals($entries) + ['buses' => $perBus, 'entries' => $entries];
    }

    /** Only the totals of the month: income, expense, profit. */
    public function monthTotals(int $operatorId, string $month): array
    {
        return $this->totals($this->entries->between($operatorId, ...$this->range($month)));
    }

    public function busMonth(int $operatorId, int $busId, string $month): array
    {
        return $this->totals($this->entries->between($operatorId, ...[...$this->range($month), $busId]));
    }

    /** Several amounts of one bus and date, all or none. */
    public function create(int $operatorId, array $data): Collection
    {
        $this->checkBus($operatorId, $data['bus_id'] ?? null);

        return DB::transaction(fn () => collect($data['items'])->map(fn ($item) => $this->entries->create([
            'operator_id' => $operatorId,
            'bus_id'      => $data['bus_id'] ?? null,
            'date'        => $data['date'],
            'type'        => FleetEntry::CATEGORIES[$item['category']],
            'category'    => $item['category'],
            'amount'      => $item['amount'],
            'note'        => $data['note'] ?? null,
        ])));
    }

    public function update(int $operatorId, int $id, array $data): ?FleetEntry
    {
        $entry = $this->editable($operatorId, $id);
        if (! $entry) {
            return null;
        }

        $busId = isset($data['bus_id']) ? (int) $data['bus_id'] : null;
        if ($busId !== $entry->bus_id) { // an entry of a removed bus can still be corrected
            $this->checkBus($operatorId, $busId);
        }
        $entry->update($data + ['type' => FleetEntry::CATEGORIES[$data['category']]]);

        return $entry->fresh('bus');
    }

    public function delete(int $operatorId, int $id): bool
    {
        return (bool) $this->editable($operatorId, $id)?->delete();
    }

    protected function editable(int $operatorId, int $id): ?FleetEntry
    {
        $entry = $this->entries->find($operatorId, $id);
        if ($entry?->bus_service_id) {
            throw ValidationException::withMessages(['amount' => ['This cost comes from the service log. Change it there.']]);
        }

        return $entry;
    }

    protected function checkBus(int $operatorId, ?int $busId): void
    {
        if ($busId && ! Bus::where('operator_id', $operatorId)->whereKey($busId)->exists()) {
            throw ValidationException::withMessages(['bus_id' => ['Pick one of your buses.']]);
        }
    }

    protected function range(string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', "{$month}-01");

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }

    /** Added up in paise, so there are no rounding errors. */
    protected function totals(Collection $entries): array
    {
        $sum     = fn (string $type) => $entries->where('type', $type)->sum(fn ($e) => (int) round($e->amount * 100));
        $income  = $sum('income');
        $expense = $sum('expense');

        return ['income' => $income / 100, 'expense' => $expense / 100, 'profit' => ($income - $expense) / 100];
    }
}
