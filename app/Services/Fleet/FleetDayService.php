<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\Operator;
use App\Models\Trip;
use App\Models\TripDayStatus;
use App\Repositories\Interfaces\TripDayStatusRepositoryInterface;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** What an operator runs on one date, after replacement buses, delays and cancellations of that date. */
class FleetDayService
{
    public function __construct(
        protected TripSubstitutionRepositoryInterface $substitutions,
        protected TripDayStatusRepositoryInterface $statuses
    ) {}

    /** First statement of a transaction that changes a day: one change at a time per operator. */
    public function lock(int $operatorId): void
    {
        Operator::whereKey($operatorId)->lockForUpdate()->first();
    }

    /**
     * Trips running on the date, by departure. A trip stopped in the weekly timetable (status Cancelled) is left out.
     * bus = the one really running; status = Active | Late | Cancelled on this date.
     * Days are filtered in PHP (an owner has few trips) so this also works on SQLite.
     *
     * @return Collection<int, array{trip: Trip, bus: Bus, substitution: ?\App\Models\TripSubstitution, status: string, delay: int, reason: ?string}>
     */
    public function tripsOn(int $operatorId, CarbonInterface $date): Collection
    {
        $trips = Trip::with(['bus.crew', 'route.origin', 'route.destination', 'route.nodes.station'])
            ->whereHas('bus', fn ($q) => $q->where('operator_id', $operatorId))
            ->where('is_active', true)
            ->where('status', '!=', 'Cancelled')
            ->orderBy('departure_time')->orderBy('id')
            ->get()
            ->filter(fn (Trip $trip) => ! empty(((array) $trip->days_of_week)[$date->dayOfWeek]))
            ->values();

        $swaps    = $this->substitutions->onDate($operatorId, $date->toDateString())->keyBy('trip_id');
        $statuses = $this->statuses->onDate($trips->modelKeys(), $date->toDateString())->keyBy('trip_id');

        return $trips->map(fn (Trip $trip) => [
            'trip'         => $trip,
            'bus'          => $swaps->get($trip->id)?->substituteBus ?? $trip->bus,
            'substitution' => $swaps->get($trip->id),
            'status'       => $statuses->get($trip->id)?->status ?? 'Active',
            'delay'        => $statuses->get($trip->id)?->delay_minutes ?? 0,
            'reason'       => $statuses->get($trip->id)?->reason,
        ]);
    }

    /** The trip's end time on that date, its delay included, has passed. */
    public function isOver(array $row, CarbonInterface $date): bool
    {
        return $date->copy()->setTimeFromTimeString($row['trip']->arrival_time)->addMinutes($row['delay'])->lte(now());
    }

    /** Refuses when the bus already runs another trip at the time of $trip. Uses timetable times, without delays. */
    public function refuseIfBusy(int $operatorId, Bus $bus, Trip $trip, CarbonInterface $date, string $field): void
    {
        $busy = $this->clashing($this->tripsOn($operatorId, $date), $trip)->first(fn ($r) => $r['bus']->id === $bus->id);

        if ($busy) {
            throw ValidationException::withMessages([$field => ["{$bus->bus_number} is on another trip at that time ("
                . substr($busy['trip']->departure_time, 0, 5) . '–' . substr($busy['trip']->arrival_time, 0, 5) . ').']]);
        }
    }

    /** Buses that cannot replace the bus of this trip on that date: its own bus, and those on another trip at that time. */
    public function unfitBusIds(int $operatorId, int $tripId, CarbonInterface $date): array
    {
        $rows = $this->tripsOn($operatorId, $date);
        $row  = $rows->first(fn ($r) => $r['trip']->id === $tripId);
        if (! $row) {
            throw ValidationException::withMessages(['free_for_trip' => ['This trip does not run on that date.']]);
        }

        return $this->clashing($rows, $row['trip'])->map(fn ($r) => $r['bus']->id)
            ->push($row['trip']->bus_id, $row['bus']->id)->unique()->values()->all();
    }

    /** The other running trips whose timetable times overlap those of $trip. */
    protected function clashing(Collection $rows, Trip $trip): Collection
    {
        return $rows->filter(fn ($r) => $r['trip']->id !== $trip->id
            && $r['status'] !== TripDayStatus::CANCELLED
            && $trip->departure_time < $r['trip']->arrival_time
            && $trip->arrival_time > $r['trip']->departure_time);
    }

    /** JSON rows for GET /fleet/day. */
    public function day(int $operatorId, CarbonInterface $date): array
    {
        $bus = function (Bus $b) {
            $person = fn ($c) => $c?->only(['id', 'name', 'phone', 'role']);

            return $b->only(['id', 'bus_name', 'bus_number', 'bus_color']) + [
                'driver' => $person($b->crew->first(fn ($c) => $c->isDriver())),
                'staff'  => $person($b->crew->first(fn ($c) => ! $c->isDriver())),
            ];
        };

        return $this->tripsOn($operatorId, $date)->map(fn ($row) => [
            'id'             => $row['trip']->id,
            'departure_time' => $row['trip']->departure_time,
            'arrival_time'   => $row['trip']->arrival_time,
            'status'         => $row['status'],
            'delay_minutes'  => $row['delay'],
            'reason'         => $row['reason'],
            'bus'            => $bus($row['bus']),
            'usual_bus'      => $row['substitution'] ? $row['trip']->bus->only(['id', 'bus_name', 'bus_number']) : null,
            'substitution'   => $row['substitution']?->only(['id', 'reason']),
            'route'          => [
                'id'             => $row['trip']->route_id,
                'origin'         => $row['trip']->route?->origin?->name,
                'destination'    => $row['trip']->route?->destination?->name,
                'path_signature' => $row['trip']->route?->path_signature,
                'distance'       => (float) $row['trip']->route?->distance,
                'stops'          => $row['trip']->route?->nodes->map(fn ($n) => [
                    'id'       => $n->id,
                    'name'     => $n->station?->name,
                    'distance' => (float) $n->distance_from_origin,
                ])->values() ?? [],
            ],
        ])->all();
    }
}
