<?php
namespace App\Services;

use App\Models\TripDayStatus;
use App\Models\TripSubstitution;
use App\Repositories\Interfaces\TripDayStatusRepositoryInterface;

/**
 * Today's changes by bus owners, for passengers. Adds to each trip:
 *   today: null | { status: null|Cancelled|Late, delay_minutes, replacement_bus: null|{ bus_name, bus_number, bus_color } }
 * Never add the owner's reason or crew here: these results are public.
 */
class TripDayService
{
    public function __construct(protected TripDayStatusRepositoryInterface $statuses) {}

    /** $trips: Trip models, or query rows that have a trip_id. Returns the same list. */
    public function apply(iterable $trips): iterable
    {
        $id  = fn ($trip) => (int) ($trip->trip_id ?? $trip->id);
        $ids = [];
        foreach ($trips as $trip) { // not collect(): a paginator would become its JSON form
            $ids[] = $id($trip);
        }
        if (! $ids) {
            return $trips;
        }

        $date     = today()->toDateString();
        $statuses = $this->statuses->onDate($ids, $date)->keyBy('trip_id');
        $swaps    = TripSubstitution::with('substituteBus')->whereIn('trip_id', $ids)->whereDate('date', $date)->get()->keyBy('trip_id');

        foreach ($trips as $trip) {
            $status      = $statuses->get($id($trip));
            $bus         = $swaps->get($id($trip))?->substituteBus;
            $trip->today = $status || $bus ? [
                'status'          => $status?->status,
                'delay_minutes'   => $status?->status === TripDayStatus::LATE ? $status->delay_minutes : 0,
                'replacement_bus' => $bus?->only(['bus_name', 'bus_number', 'bus_color']),
            ] : null;
        }

        return $trips;
    }
}
