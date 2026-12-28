<?php
namespace App\Services;

use App\Models\Bus;
use App\Models\Depot;
use Illuminate\Validation\ValidationException;

/**
 * Home depot of Government buses (admin panel). Only buses of the depot's own operator can be
 * allotted; a bus of another operator must first be moved on the operator page. Trips and
 * schedules are not touched: a depot may still borrow any bus of its operator for a day.
 */
class DepotBusService
{
    /** @return array{moved: string[], skipped: string[]} */
    public function assign(array $busIds, Depot $depot): array
    {
        $moved   = [];
        $skipped = [];
        $buses   = Bus::with('operator', 'depot')->whereIn('id', array_unique(array_map('intval', $busIds)))->orderBy('bus_name')->get();

        foreach ($buses as $bus) {
            $label  = trim($bus->bus_name . ' · ' . $bus->bus_number);
            $reason = match (true) {
                $bus->operator_id !== $depot->operator_id => 'belongs to ' . ($bus->operator->name ?? 'another operator') . '; move it to ' . ($depot->operator->name ?? 'this operator') . ' first',
                $bus->depot_id === $depot->id             => 'already here',
                default                                   => null,
            };
            if ($reason) {
                $skipped[] = "{$label} ({$reason})";
                continue;
            }
            $bus->update(['depot_id' => $depot->id]); // audit row: Depot A → B
            $moved[] = $label;
        }

        return ['moved' => $moved, 'skipped' => $skipped];
    }

    /** Take a bus out of this depot (it stays with the operator, without a home depot). */
    public function remove(Depot $depot, int $busId): Bus
    {
        $bus = Bus::where('depot_id', $depot->id)->find($busId)
            ?? throw ValidationException::withMessages(['bus_id' => ['This bus is not in this depot.']]);
        $bus->update(['depot_id' => null]);

        return $bus;
    }
}
