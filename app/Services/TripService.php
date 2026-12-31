<?php
namespace App\Services;

use App\Models\Bus;
use App\Models\Depot;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\TripDate;
use App\Repositories\Interfaces\TripRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TripService
{
    public function __construct(
        protected TripRepositoryInterface $tripRepository,
        protected ActivityLogService $activityLogService,
        protected TripDayService $tripDay
    ) {}

    public function list(array $filters = [], int $perPage = 15)
    {
        return $this->tripRepository->paginate($filters, $perPage);
    }

    public function get(int $id)
    {
        return $this->tripRepository->find($id);
    }

    /** "6:30" / "06:30" / "06:30:00" -> "06:30:00" (stored format) so string comparisons are exact. */
    public static function normalizeTime(?string $time): ?string
    {
        if ($time === null || $time === '') {
            return $time;
        }
        if (! preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim($time), $m)) {
            return $time;
        }

        return sprintf('%02d:%02d:%02d', $m[1], $m[2], $m[3] ?? 0);
    }

    protected function normalize(array $data): array
    {
        foreach (['departure_time', 'arrival_time'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = self::normalizeTime($data[$key]);
            }
        }
        if (isset($data['days_of_week']) && is_array($data['days_of_week'])) {
            $data['days_of_week'] = array_map(fn ($d) => (int) (bool) $d, array_values($data['days_of_week']));
        }

        return $data;
    }

    /**
     * Create one trip every $everyMin minutes from $first until $until (last departure), each $lengthMin long.
     * All or nothing: if any trip clashes, none are created and the message names the time.
     */
    public function createRepeating(array $base, string $first, int $lengthMin, int $everyMin, string $until, int $max = 48): array
    {
        $toMin = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        $start = $toMin(self::normalizeTime($first));
        $end   = $toMin(self::normalizeTime($until));

        if ($everyMin < 5 || $lengthMin < 1) {
            throw ValidationException::withMessages(['every' => ['Repeat every 5 minutes or more, with a trip length of at least 1 minute.']]);
        }

        $times = [];
        for ($t = $start; $t <= $end; $t += $everyMin) {
            if ($t + $lengthMin >= 24 * 60) {
                throw ValidationException::withMessages(['until' => ['Trips must arrive before midnight. Pick an earlier last departure.']]);
            }
            $times[] = $t;
        }

        if (! $times) {
            throw ValidationException::withMessages(['until' => ['The last departure must be at or after the first departure.']]);
        }
        if (count($times) > $max) {
            throw ValidationException::withMessages(['every' => ["That would create " . count($times) . " trips; the limit is {$max} at once."]]);
        }

        $fmt = fn (int $m) => sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);

        return DB::transaction(function () use ($times, $base, $lengthMin, $fmt) {
            $created = [];
            foreach ($times as $t) {
                try {
                    $created[] = $this->create($base + ['departure_time' => $fmt($t), 'arrival_time' => $fmt($t + $lengthMin)]);
                } catch (ValidationException $e) {
                    $first = collect($e->errors())->flatten()->first();
                    throw ValidationException::withMessages(['departure_time' => [
                        'Nothing was created. The ' . substr($fmt($t), 0, 5) . ' trip failed: ' . $first,
                    ]]);
                }
            }
            return $created;
        });
    }

    /** $siblings: ids of the same depot schedule, already checked against this trip (ScheduleService). */
    public function create(array $data, array $siblings = [])
    {
        [$data, $special] = $this->withDates($this->normalize($data));

        return DB::transaction(function () use ($data, $special, $siblings) {
            $this->lockBus($data);
            $this->validateTripInputs($data, $siblings, $special ?? []);
            $trip = $this->tripRepository->create($data);
            $this->saveDates($trip, $special ?? []);

            return $trip;
        });
    }

    /** $siblings: null for everyone but ScheduleService, because a schedule's trips change together. */
    public function update(int $id, array $data, ?array $siblings = null)
    {
        $existing = $this->tripRepository->find($id);
        if (! $existing) {
            return null;
        }
        if ($siblings === null) {
            $this->refuseScheduled($existing);
        }

        [$data, $special] = $this->withDates($this->normalize($data));
        $merged = $this->normalize(array_merge($existing->toArray(), $data));

        return DB::transaction(function () use ($existing, $id, $data, $special, $merged, $siblings) {
            $this->lockBus($merged);
            $this->validateTripInputs($merged, [$id, ...($siblings ?? [])], $special ?? $existing->specialDates->mapWithKeys(fn ($d) => [$d->date->toDateString() => $d->runs])->all());
            if ($special !== null) {
                $this->saveDates($existing, $special);
            }

            return $this->tripRepository->update($id, $data);
        });
    }

    /** One save at a time per bus, so two trips saved together cannot both pass the clash checks. */
    protected function lockBus(array $data): void
    {
        if (! empty($data['bus_id'])) {
            Bus::whereKey($data['bus_id'])->lockForUpdate()->first();
        }
    }

    /**
     * Takes dates (runs only then) and off_dates (does not run then) out of $data.
     * Picked dates replace the weekly plan: no weekdays, and starts_on / ends_on are the first and last date.
     *
     * @return array{0: array, 1: ?array<string, bool>} null when the caller sent neither, so they stay as they are
     */
    protected function withDates(array $data): array
    {
        if (! array_key_exists('dates', $data) && ! array_key_exists('off_dates', $data)) {
            return [$data, null];
        }

        $dates = array_values(array_unique((array) ($data['dates'] ?? [])));
        $off   = $dates ? [] : (array) ($data['off_dates'] ?? []);
        unset($data['dates'], $data['off_dates']);

        if ($dates) {
            $data = ['days_of_week' => array_fill(0, 7, 0), 'starts_on' => min($dates), 'ends_on' => max($dates)] + $data;
        }

        return [$data, array_fill_keys($dates, true) + array_fill_keys($off, false)];
    }

    /** @param array<string, bool> $special date => runs */
    protected function saveDates(Trip $trip, array $special): void
    {
        $before = $trip->specialDates()->get()->mapWithKeys(fn ($d) => [$d->date->toDateString() => $d->runs])->all();
        ksort($special);
        if ($before === $special) {
            return;
        }

        $trip->specialDates()->delete();
        $trip->specialDates()->createMany(array_map(fn ($date, $runs) => ['date' => $date, 'runs' => $runs], array_keys($special), $special));
        $trip->unsetRelation('specialDates');
        $this->activityLogService->log('dates_changed', Trip::class, $trip->id, ['before' => $before, 'after' => $special]);
    }

    public function delete(int $id, bool $bySchedule = false)
    {
        if (! $bySchedule && ($trip = $this->tripRepository->find($id))) {
            $this->refuseScheduled($trip);
        }

        return $this->tripRepository->delete($id);
    }

    protected function refuseScheduled(Trip $trip): void
    {
        if ($trip->schedule_id) {
            throw ValidationException::withMessages(['id' => ["This trip is part of schedule {$trip->schedule?->name}. Change it there."]]);
        }
    }

    public function getByDayIndex(int $dayIndex, array $filters = [], int $perPage = 15)
    {
        if ($dayIndex < 0 || $dayIndex > 6) {
            throw ValidationException::withMessages(['day_index' => ['day_index must be between 0 and 6.']]);
        }

        $filters['day_index'] = $dayIndex;
        return $this->tripRepository->paginate($filters, $perPage);
    }

    public function listActive(array $filters = [], int $perPage = 15)
    {
        $filters['active_only'] = true;
        return $this->tripRepository->paginate($filters, $perPage);
    }

    public function listTodayRunning(array $filters = [], int $perPage = 15)
    {
        $filters['runs_today']  = true;
        $filters['active_only'] = true;
        return $this->tripRepository->paginate($filters, $perPage);
    }

    public function getBusesBetweenStations(int $from, int $to)
    {
        return $this->tripDay->apply($this->tripRepository->tripBusesWithoutWait($from, $to));
    }

    public function getTripsAtStation(int $stationId)
    {
        return $this->tripDay->apply($this->tripRepository->tripsAtStation($stationId));
    }

    protected function validateTripInputs(array $data, array $excludeTripId = [], array $special = []): void
    {
        if (($data['arrival_time'] ?? null) <= ($data['departure_time'] ?? null)) {
            throw ValidationException::withMessages(['arrival_time' => ['arrival_time must be greater than departure_time.']]);
        }

        $days = $data['days_of_week'] ?? null;
        if (! is_array($days) || count($days) !== 7) {
            throw ValidationException::withMessages(['days_of_week' => ['days_of_week must be an array of exactly 7 boolean values.']]);
        }

        foreach ($days as $value) {
            if (! is_bool($value) && ! in_array($value, [0, 1, '0', '1'], true)) {
                throw ValidationException::withMessages(['days_of_week' => ['days_of_week must contain only boolean values.']]);
            }
        }

        $starts = $data['starts_on'] ?? null;
        $ends   = $data['ends_on'] ?? null;
        if ((bool) $starts !== (bool) $ends || ($starts && $ends < $starts)) {
            throw ValidationException::withMessages(['ends_on' => ['Give the first and the last date of the season, in that order.']]);
        }

        $plan = (new Trip)->forceFill(['days_of_week' => $days, 'starts_on' => $starts, 'ends_on' => $ends]);
        $plan->setRelation('specialDates', collect($special)->map(fn ($runs, $date) => new TripDate(['date' => $date, 'runs' => $runs]))->values());

        $route = TransitRoute::find($data['route_id']);
        if (! $route || ! $route->is_active) {
            throw ValidationException::withMessages(['route_id' => ['Route must exist and be active.']]);
        }

        $stopped = ($data['status'] ?? 'Active') === 'Cancelled';
        $depot   = empty($data['depot_id']) ? null : Depot::with('operator')->find($data['depot_id']);
        if (! empty($data['depot_id'])) {
            if (! $depot?->is_active || ! $depot->operator?->is_active) {
                throw ValidationException::withMessages(['depot_id' => ['Pick a depot that is in use.']]);
            }
            if (! $stopped && $this->tripRepository->existsDepotDuplicate($depot->id, $route->id, (string) $data['departure_time'], $plan, $excludeTripId)) {
                throw ValidationException::withMessages(['departure_time' => ['This depot already has a trip on this route at that time.']]);
            }
        }
        if (empty($data['bus_id'])) {
            if (! $depot) {
                throw ValidationException::withMessages(['bus_id' => ['Pick a bus or a depot.']]);
            }

            return;
        }

        $bus = Bus::with('operator')->find($data['bus_id']);
        if (! $bus || ! $bus->is_active) {
            throw ValidationException::withMessages(['bus_id' => ['Bus must exist and be active.']]);
        }

        if (! $bus->operator || ! $bus->operator->is_active) {
            throw ValidationException::withMessages(['bus_id' => ['Bus must belong to an active operator.']]);
        }

        if ($depot && $depot->operator_id !== $bus->operator_id) {
            throw ValidationException::withMessages(['depot_id' => ['The depot and the bus belong to different operators.']]);
        }

        if ($this->tripRepository->existsDuplicate((int) $data['bus_id'], (int) $data['route_id'], (string) $data['departure_time'], $excludeTripId)) {
            throw ValidationException::withMessages(['departure_time' => ['Duplicate trip exists for the same bus, route and departure_time.']]);
        }

        if (! $stopped
            && $this->tripRepository->hasOverlap((int) $data['bus_id'], (string) $data['departure_time'], (string) $data['arrival_time'], $excludeTripId, $plan)) {
            throw ValidationException::withMessages(['departure_time' => ['Trip overlaps with an existing trip for this bus.']]);
        }

        if (($data['status'] ?? 'Active') === 'Active' && ! $bus->is_active) {
            throw ValidationException::withMessages(['status' => ['Inactive buses cannot have active trips.']]);
        }
    }
}
