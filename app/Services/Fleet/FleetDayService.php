<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\Trip;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** What an operator runs on one date, after replacement buses are applied. */
class FleetDayService
{
    public function __construct(protected TripSubstitutionRepositoryInterface $substitutions) {}

    /**
     * Trips running on the date, by departure: [{ trip, bus (the one really running), substitution|null }].
     * Days are filtered in PHP (an owner has few trips) so this also works on SQLite.
     *
     * @return Collection<int, array{trip: Trip, bus: Bus, substitution: ?\App\Models\TripSubstitution}>
     */
    public function tripsOn(int $operatorId, CarbonInterface $date): Collection
    {
        $swaps = $this->substitutions->onDate($operatorId, $date->toDateString())->keyBy('trip_id');

        return Trip::with(['bus.crew', 'route.origin', 'route.destination', 'route.nodes.station'])
            ->whereHas('bus', fn ($q) => $q->where('operator_id', $operatorId))
            ->where('is_active', true)
            ->orderBy('departure_time')->orderBy('id')
            ->get()
            ->filter(fn (Trip $trip) => ! empty(((array) $trip->days_of_week)[$date->dayOfWeek]))
            ->map(fn (Trip $trip) => [
                'trip'         => $trip,
                'bus'          => $swaps->get($trip->id)?->substituteBus ?? $trip->bus,
                'substitution' => $swaps->get($trip->id),
            ])
            ->values();
    }

    /** JSON rows for GET /fleet/today. */
    public function today(int $operatorId): array
    {
        $bus = function (Bus $b) {
            $person = fn ($c) => $c?->only(['id', 'name', 'phone', 'role']);

            return $b->only(['id', 'bus_name', 'bus_number', 'bus_color']) + [
                'driver' => $person($b->crew->first(fn ($c) => $c->isDriver())),
                'staff'  => $person($b->crew->first(fn ($c) => ! $c->isDriver())),
            ];
        };

        return $this->tripsOn($operatorId, today())->map(fn ($row) => [
            'id'             => $row['trip']->id,
            'departure_time' => $row['trip']->departure_time,
            'arrival_time'   => $row['trip']->arrival_time,
            'status'         => $row['trip']->status,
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

    public function dashboard(int $operatorId): array
    {
        $rows    = $this->tripsOn($operatorId, today());
        $running = $rows->filter(fn ($r) => $r['trip']->status !== 'Cancelled');

        return [
            'buses'        => Bus::where('operator_id', $operatorId)->count(),
            'trips_today'  => $running->count(),
            'crew_on_duty' => $running->flatMap(fn ($r) => $r['bus']->crew->pluck('id'))->unique()->count(),
            'alerts'       => $this->alerts($rows),
        ];
    }

    /** Problems first, then replacements, then trips on the road now. */
    protected function alerts(Collection $rows): array
    {
        $now   = now()->format('H:i:s');
        $route = fn ($r) => ($r['trip']->route?->origin?->name ?? '?') . ' → ' . ($r['trip']->route?->destination?->name ?? '?');
        $alert = fn (string $type, array $r, string $text) => [
            'type' => $type, 'trip_id' => $r['trip']->id, 'text' => $text, 'time' => $r['trip']->departure_time,
        ];
        $left = $rows->filter(fn ($r) => $r['trip']->arrival_time > $now);

        $noDriver = $left->filter(fn ($r) => $r['trip']->status !== 'Cancelled' && ! $r['bus']->crew->contains(fn ($c) => $c->isDriver()))
            ->unique(fn ($r) => $r['bus']->id)
            ->map(fn ($r) => $alert('no_driver', $r, "{$r['bus']->bus_number} has trips today but no driver"));

        $status = $left->whereIn('trip.status', ['Cancelled', 'Delayed'])
            ->map(fn ($r) => $alert(strtolower($r['trip']->status), $r, "{$r['bus']->bus_number} · {$route($r)}"));

        $swaps = $left->filter(fn ($r) => $r['substitution'])
            ->map(fn ($r) => $alert('substitution', $r, "{$r['bus']->bus_number} replaces {$r['trip']->bus->bus_number} · {$route($r)}"));

        $onRoad = $left->filter(fn ($r) => $r['trip']->status !== 'Cancelled' && $r['trip']->departure_time <= $now)
            ->map(fn ($r) => $alert('on_trip', $r, "{$r['bus']->bus_number} · {$route($r)}"));

        return $noDriver->concat($status)->concat($swaps)->concat($onRoad)->values()->all();
    }
}
