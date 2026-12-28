<?php
namespace App\Services;

use App\Models\Trip;
use App\Models\TripDate;
use App\Models\TripDayStatus;
use App\Models\TripSubstitution;
use App\Repositories\Interfaces\TripDayStatusRepositoryInterface;

/**
 * Today, for passengers. Adds to each trip:
 *   today: null | { status: null|Cancelled|Late, delay_minutes, replacement_bus: null|{ bus_name, bus_number, bus_color } }
 *   is_running_today: 1|0 (season, picked dates and days off included)
 *   only_on: null | the coming dates of a trip that runs on picked dates (at most 5)
 * A trip without a fixed bus gets a name ("KSRTC Fast Passenger") and today's bus number when the depot set one.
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
        $special  = TripDate::whereIn('trip_id', $ids)->orderBy('date')->get()->groupBy('trip_id');

        foreach ($trips as $trip) {
            $status = $statuses->get($id($trip));
            $bus    = $swaps->get($id($trip))?->substituteBus;
            if ($noBus = $this->hasNoBus($trip)) {
                $this->nameIt($trip, $bus?->bus_number);
            }

            $swap        = $noBus ? null : $bus;
            $trip->today = $status || $swap ? [
                'status'          => $status?->status,
                'delay_minutes'   => $status?->status === TripDayStatus::LATE ? $status->delay_minutes : 0,
                'replacement_bus' => $swap?->only(['bus_name', 'bus_number', 'bus_color']),
            ] : null;

            $this->addPlan($trip, $special->get($id($trip), collect()));
        }

        return $trips;
    }

    protected function hasNoBus(object $trip): bool
    {
        return $trip instanceof Trip ? ! $trip->bus_id : property_exists($trip, 'depot_operator') && ! $trip->bus_id;
    }

    /** Query rows get the bus fields the apps already read; for models TripResource builds them from day_bus. */
    protected function nameIt(object $trip, ?string $busNumber): void
    {
        if ($trip instanceof Trip) {
            $trip->day_bus = $busNumber ?? '';

            return;
        }
        $trip->bus_name   = Trip::serviceName($trip->depot_operator, $trip->service_type);
        $trip->bus_number = $busNumber ?? '';
        $trip->bus_color  = null;
    }

    protected function addPlan(object $trip, $special): void
    {
        if (! $trip instanceof Trip && ! isset($trip->days_of_week)) {
            return;
        }

        $plan = $trip instanceof Trip ? $trip : (new Trip)->forceFill([
            'days_of_week' => json_decode($trip->days_of_week, true),
            'starts_on'    => $trip->starts_on ?? null,
            'ends_on'      => $trip->ends_on ?? null,
        ]);
        $plan->setRelation('specialDates', $special);

        $trip->is_running_today = (int) $plan->runsOn(today());
        $trip->only_on          = $plan->plan() === 'dates'
            ? $special->filter(fn ($d) => $d->runs && $d->date->gte(today()))->take(5)->map(fn ($d) => $d->date->toDateString())->values()->all()
            : null;
    }
}
