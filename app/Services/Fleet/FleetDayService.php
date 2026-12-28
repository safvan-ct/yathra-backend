<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\Trip;
use App\Models\TripDayStatus;
use App\Models\TripSubstitution;
use App\Repositories\Interfaces\TripDayStatusRepositoryInterface;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** What an operator runs on one date, after replacement buses, delays and cancellations of that date. */
class FleetDayService
{
    public function __construct(
        protected TripSubstitutionRepositoryInterface $substitutions,
        protected TripDayStatusRepositoryInterface $statuses
    ) {}

    /**
     * Trips running on the date, by departure. A trip stopped in the weekly timetable (status Cancelled) is left out.
     * bus = the one really running (null: a depot trip whose bus is not known); status = Active | Late | Cancelled on this date.
     * Days are filtered in PHP (an owner has few trips) so this also works on SQLite.
     *
     * @return Collection<int, array{trip: Trip, bus: ?Bus, substitution: ?\App\Models\TripSubstitution, status: string, delay: int, reason: ?string, changed_by: ?int}>
     */
    public function tripsOn(FleetScope $scope, CarbonInterface $date): Collection
    {
        return $this->run($scope->trips(), $date);
    }

    /** The same for any trips. */
    public function run(Builder $query, CarbonInterface $date): Collection
    {
        $trips = $query->with(['bus.crew', 'bus.operator', 'depot.operator', 'specialDates', 'route.origin', 'route.destination', 'route.nodes.station'])
            ->where('is_active', true)
            ->where('status', '!=', 'Cancelled')
            ->orderBy('departure_time')->orderBy('id')
            ->get()
            ->filter(fn (Trip $trip) => $trip->runsOn($date))
            ->values();

        $swaps    = $this->substitutions->onDate($trips->modelKeys(), $date->toDateString())->keyBy('trip_id');
        $statuses = $this->statuses->onDate($trips->modelKeys(), $date->toDateString())->keyBy('trip_id');

        return $trips->map(fn (Trip $trip) => [
            'trip'         => $trip,
            'bus'          => $swaps->get($trip->id)?->substituteBus ?? $trip->bus,
            'substitution' => $swaps->get($trip->id),
            'status'       => $statuses->get($trip->id)?->status ?? 'Active',
            'delay'        => $statuses->get($trip->id)?->delay_minutes ?? 0,
            'reason'       => $statuses->get($trip->id)?->reason,
            'changed_by'   => $statuses->get($trip->id)?->created_by ?? $swaps->get($trip->id)?->created_by,
        ]);
    }

    /** The trip's end time on that date, its delay included, has passed. */
    public function isOver(array $row, CarbonInterface $date): bool
    {
        return $date->copy()->setTimeFromTimeString($row['trip']->arrival_time)->addMinutes($row['delay'])->lte(now());
    }

    /** Refuses when the bus already runs another trip at the time of $trip. Uses timetable times, without delays. */
    public function refuseIfBusy(Bus $bus, Trip $trip, CarbonInterface $date, string $field): void
    {
        // Every trip this bus could run then, whichever depot it is lent to.
        $trips = Trip::where(fn ($q) => $q->where('bus_id', $bus->id)
            ->orWhereIn('id', TripSubstitution::where('substitute_bus_id', $bus->id)->whereDate('date', $date->toDateString())->select('trip_id')));

        $busy = $this->clashing($this->run($trips, $date), $trip)->first(fn ($r) => $r['bus']?->id === $bus->id);

        if ($busy) {
            throw ValidationException::withMessages([$field => ["{$bus->bus_number} is on another trip at that time ("
                . substr($busy['trip']->departure_time, 0, 5) . '–' . substr($busy['trip']->arrival_time, 0, 5) . ').']]);
        }
    }

    /** Buses that cannot replace the bus of this trip on that date: its own bus, and those on another trip at that time. */
    public function unfitBusIds(FleetScope $scope, int $tripId, CarbonInterface $date): array
    {
        $rows = $this->tripsOn($scope, $date);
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
    public function day(FleetScope $scope, CarbonInterface $date): array
    {
        return $this->tripsOn($scope, $date)->map(fn ($row) => $this->json($row))->all();
    }

    public function json(array $row): array
    {
        $bus = function (Bus $b) {
            $person = fn ($c) => $c?->only(['id', 'name', 'phone', 'role']);

            return $b->only(['id', 'bus_name', 'bus_number', 'bus_color']) + [
                'driver' => $person($b->crew->first(fn ($c) => $c->isDriver())),
                'staff'  => $person($b->crew->first(fn ($c) => ! $c->isDriver())),
            ];
        };

        return [
            'id'             => $row['trip']->id,
            'departure_time' => $row['trip']->departure_time,
            'arrival_time'   => $row['trip']->arrival_time,
            'status'         => $row['status'],
            'delay_minutes'  => $row['delay'],
            'reason'         => $row['reason'],
            'bus'            => $row['bus'] ? $bus($row['bus']) : null,
            'usual_bus'      => $row['substitution'] ? $row['trip']->bus?->only(['id', 'bus_name', 'bus_number']) : null,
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
        ];
    }
}
