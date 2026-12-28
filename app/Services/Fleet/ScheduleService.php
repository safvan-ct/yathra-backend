<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\Depot;
use App\Models\DepotSchedule;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\TripSubstitution;
use App\Services\TripService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A depot's timetable: schedules, each with the trips one bus runs in a day. Used by the depot app and the panel. */
class ScheduleService
{
    public const MAX_TRIPS = 40;

    private const RELATIONS = ['bus', 'trips.route.origin', 'trips.route.destination'];

    public function __construct(protected TripService $trips) {}

    /** Filters: search (name, service type, season, stops, bus number), plan = week | season | dates. */
    public function list(Depot $depot, array $filters, int $perPage)
    {
        return DepotSchedule::with(self::RELATIONS)->where('depot_id', $depot->id)
            ->when($filters['search'] ?? null, fn ($q, $words) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$words}%")->orWhere('service_type', 'like', "%{$words}%")->orWhere('season', 'like', "%{$words}%")
                ->orWhereHas('bus', fn ($b) => $b->where('bus_number', 'like', "%{$words}%"))
                ->orWhereHas('trips.route.nodes.station', fn ($s) => $s->where('name', 'like', "%{$words}%"))))
            ->when($filters['plan'] ?? null, fn ($q, $plan) => match ($plan) {
                'dates'  => $q->whereNotNull('dates'),
                'season' => $q->whereNotNull('starts_on'),
                default  => $q->whereNull('dates')->whereNull('starts_on'),
            })
            ->orderBy('name')->orderBy('id')
            ->paginate($perPage);
    }

    public function find(Depot $depot, int $id): ?DepotSchedule
    {
        return DepotSchedule::with(self::RELATIONS)->where('depot_id', $depot->id)->find($id);
    }

    /**
     * Up and down trips of one bus, to check before saving: nothing is stored.
     *
     * @return array<int, array{route_id: int, origin: ?string, destination: ?string, departure_time: string, arrival_time: string}>
     */
    public function draft(int $routeId, string $first, int $length, int $wait, int $count): array
    {
        $there = TransitRoute::with(['origin', 'destination'])->where('is_active', true)->find($routeId) ?? $this->fail('route_id', 'Pick a route from the list.');
        $back  = $count > 1 ? $this->returnRoute($there) : null;
        if ($count > 1 && ! $back) {
            $this->fail('route_id', "There is no route from {$there->destination?->name} back to {$there->origin?->name} yet. Add that route first, or enter 1 trip.");
        }

        $rows = [];
        $at   = (int) substr($first, 0, 2) * 60 + (int) substr($first, 3, 2);
        $time = fn (int $m) => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        for ($i = 0; $i < $count; $i++, $at += $length + $wait) {
            if ($at + $length >= 24 * 60) {
                $this->fail('count', 'Only ' . $i . ' ' . ($i === 1 ? 'trip fits' : 'trips fit') . ' before midnight. Enter fewer trips or an earlier first departure.');
            }
            $route  = $i % 2 ? $back : $there;
            $rows[] = [
                'route_id'       => $route->id,
                'origin'         => $route->origin?->name,
                'destination'    => $route->destination?->name,
                'departure_time' => $time($at),
                'arrival_time'   => $time($at + $length),
            ];
        }

        return $rows;
    }

    public function create(Depot $depot, array $data): DepotSchedule
    {
        return DB::transaction(fn () => $this->save(new DepotSchedule(['depot_id' => $depot->id]), $depot, $data));
    }

    public function update(Depot $depot, int $id, array $data): ?DepotSchedule
    {
        return DB::transaction(function () use ($depot, $id, $data) {
            $schedule = $this->find($depot, $id);

            return $schedule ? $this->save($schedule, $depot, $data) : null;
        });
    }

    public function delete(Depot $depot, int $id): bool
    {
        return DB::transaction(function () use ($depot, $id) {
            $schedule = $this->find($depot, $id);
            if (! $schedule) {
                return false;
            }
            $this->removeTrips($schedule->trips);

            return (bool) $schedule->delete();
        });
    }

    /** Puts a removed trip back into its schedule, which comes back too when it was removed. Times must still be free. */
    public function restoreTrip(Trip $trip): void
    {
        $schedule = DepotSchedule::withTrashed()->findOrFail($trip->schedule_id);
        $clash    = $schedule->trips()->where('departure_time', '<', $trip->arrival_time)->where('arrival_time', '>', $trip->departure_time)->exists();
        if ($clash) {
            $this->fail('id', "Schedule {$schedule->name} has another trip at that time now.");
        }
        if ($schedule->trashed()) {
            $schedule->restore();
        }
        $trip->restore();
        $this->trips->update($trip->id, $schedule->tripData(), $schedule->trips()->pluck('id')->all());
    }

    /**
     * Moves the trips a Government bus already has into schedules of a depot, with that bus as the usual bus.
     * Trips on different days become different schedules. Nothing changes for passengers.
     *
     * @return Collection<int, DepotSchedule>
     */
    public function adopt(Bus $bus, Depot $depot, string $name, string $serviceType): Collection
    {
        if ($bus->operator_id !== $depot->operator_id) {
            $this->fail('depot_id', 'The depot and the bus belong to different operators.');
        }

        return DB::transaction(function () use ($bus, $depot, $name, $serviceType) {
            $groups = Trip::where('bus_id', $bus->id)->whereNull('schedule_id')->orderBy('departure_time')->lockForUpdate()->get()
                ->groupBy(fn (Trip $t) => json_encode([array_map('boolval', (array) $t->days_of_week), $this->stopped($t)]))->values();
            if ($groups->isEmpty()) {
                $this->fail('depot_id', 'This bus has no trips to move.');
            }

            return $groups->map(function (Collection $trips, int $i) use ($bus, $depot, $name, $serviceType) {
                $schedule = DepotSchedule::create([
                    'depot_id'     => $depot->id,
                    'bus_id'       => $bus->id,
                    'name'         => $this->freeName($depot, $i ? "{$name} " . ($i + 1) : $name),
                    'service_type' => $serviceType,
                    'status'       => $this->stopped($trips[0]) ? 'Cancelled' : 'Active',
                    'days_of_week' => array_map(fn ($d) => (int) (bool) $d, array_values((array) $trips[0]->days_of_week)),
                ]);
                $trips->each(fn (Trip $t) => $t->update(['depot_id' => $depot->id, 'schedule_id' => $schedule->id, 'service_type' => $serviceType]
                    + ($this->stopped($t) ? ['status' => 'Cancelled', 'is_active' => true] : [])));

                return $schedule;
            });
        });
    }

    /** Hidden or cancelled trips become a stopped schedule. */
    protected function stopped(Trip $trip): bool
    {
        return $trip->status === 'Cancelled' || ! $trip->is_active;
    }

    protected function save(DepotSchedule $schedule, Depot $depot, array $data): DepotSchedule
    {
        Depot::whereKey($depot->id)->lockForUpdate()->first();
        $rows = collect($data['trips'])->sortBy('departure_time')->values();
        $this->refuseOverlaps($rows);

        if (! empty($data['bus_id']) && ! Bus::where('operator_id', $depot->operator_id)->where('is_active', true)->whereKey($data['bus_id'])->exists()) {
            $this->fail('bus_id', 'Pick a bus in use of the same operator.');
        }

        $plan = $data['plan'];
        $name = trim($data['name'] ?? '') ?: $this->nameFor($depot, $rows[0]['route_id'], $schedule->id);
        if (DepotSchedule::where('depot_id', $depot->id)->where('name', $name)->when($schedule->id, fn ($q, $id) => $q->whereKeyNot($id))->exists()) {
            $this->fail('name', 'This depot already has a schedule with this name.');
        }

        $schedule->fill([
            'name'         => $name,
            'service_type' => $data['service_type'],
            'status'       => $data['status'] ?? 'Active',
            'days_of_week' => $plan === 'dates' ? array_fill(0, 7, 0) : array_map(fn ($d) => (int) (bool) $d, array_values($data['days_of_week'])),
            'starts_on'    => $plan === 'season' ? $data['starts_on'] : null,
            'ends_on'      => $plan === 'season' ? $data['ends_on'] : null,
            'season'       => $plan === 'week' ? null : ($data['season'] ?? null),
            'dates'        => $plan === 'dates' ? collect($data['dates'])->unique()->sort()->values()->all() : null,
            'off_dates'    => $plan === 'dates' || empty($data['off_dates']) ? null : collect($data['off_dates'])->unique()->sort()->values()->all(),
        ] + (array_key_exists('bus_id', $data) ? ['bus_id' => $data['bus_id'] ?: null] : []))->save();

        $current = $schedule->trips()->get()->keyBy('id');
        $kept    = $rows->pluck('id')->filter()->all();
        if (array_diff($kept, $current->keys()->all())) {
            $this->fail('trips', 'Some trips were changed by someone else. Close the form and open it again.');
        }
        $this->removeTrips($current->except($kept));

        // The rows were checked against each other above, so old times of the same schedule must not count as a clash.
        $siblings = $current->keys()->all();
        foreach ($rows as $row) {
            $trip = Arr::only($row, ['route_id', 'departure_time', 'arrival_time']) + $schedule->tripData();
            try {
                if (! empty($row['id'])) {
                    $this->trips->update((int) $row['id'], $trip, $siblings);
                } else {
                    $siblings[] = $this->trips->create($trip + ['is_active' => true], $siblings)->id;
                }
            } catch (ValidationException $e) {
                $errors = $e->errors();
                isset($errors['bus_id'])
                    ? $this->fail('bus_id', $errors['bus_id'][0])
                    : $this->fail('trips', substr($row['departure_time'], 0, 5) . ' trip: ' . Arr::first(Arr::flatten($errors)));
            }
        }

        return $this->find($depot, $schedule->id);
    }

    /** One bus runs them all, so two trips can never be on the road together. */
    protected function refuseOverlaps(Collection $rows): void
    {
        foreach ($rows as $i => $row) {
            if ($i && $row['departure_time'] < $rows[$i - 1]['arrival_time']) {
                $this->fail('trips', "The {$row['departure_time']} trip starts before the {$rows[$i - 1]['departure_time']} trip has arrived. One bus runs a schedule, so put it in another schedule.");
            }
        }
    }

    protected function removeTrips(iterable $trips): void
    {
        foreach ($trips as $trip) {
            // Buses set for coming days become free.
            TripSubstitution::where('trip_id', $trip->id)->whereDate('date', '>=', today())->get()->each->delete();
            $this->trips->delete($trip->id, true);
        }
    }

    /** "Mannarkkad – Kozhikode", then "Mannarkkad – Kozhikode 2" */
    protected function nameFor(Depot $depot, int $routeId, ?int $except): string
    {
        $route = TransitRoute::with(['origin', 'destination'])->find($routeId);

        return $this->freeName($depot, mb_substr(($route?->origin?->name ?? 'Schedule') . ' – ' . ($route?->destination?->name ?? ''), 0, 55), $except);
    }

    protected function freeName(Depot $depot, string $name, ?int $except = null): string
    {
        $taken = DepotSchedule::where('depot_id', $depot->id)->when($except, fn ($q, $id) => $q->whereKeyNot($id))->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
        for ($n = 1, $try = $name; in_array(mb_strtolower($try), $taken, true); $try = $name . ' ' . ++$n);

        return $try;
    }

    /** The same stops the other way round; the same variant first. */
    protected function returnRoute(TransitRoute $route): ?TransitRoute
    {
        return TransitRoute::with(['origin', 'destination'])
            ->where('origin_id', $route->destination_id)->where('destination_id', $route->origin_id)->where('is_active', true)
            ->orderByRaw('CASE WHEN path_signature = ? THEN 0 ELSE 1 END', [$route->path_signature])
            ->first();
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
