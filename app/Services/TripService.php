<?php
namespace App\Services;

use App\Models\Bus;
use App\Models\TransitRoute;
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

    public function create(array $data)
    {
        $data = $this->normalize($data);
        $this->validateTripInputs($data);

        $trip = $this->tripRepository->create($data);
        // if ($trip) {
        //     $this->activityLogService->log('trip_created', 'App\\Models\\Trip', $trip->id, $trip->toArray());
        // }
        return $trip;
    }

    public function update(int $id, array $data)
    {
        $existing = $this->tripRepository->find($id);
        if (! $existing) {
            return null;
        }

        $data   = $this->normalize($data);
        $merged = $this->normalize(array_merge($existing->toArray(), $data));
        $this->validateTripInputs($merged, $id);

        $trip = $this->tripRepository->update($id, $data);
        // if ($trip) {
        //     $this->activityLogService->log('trip_updated', 'App\\Models\\Trip', $id, $trip->toArray());
        // }

        return $trip;
    }

    public function delete(int $id)
    {
        $deleted = $this->tripRepository->delete($id);
        // if ($deleted) {
        //     $this->activityLogService->log('trip_deleted', 'App\\Models\\Trip', $id, null);
        // }

        return $deleted;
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
        $dayIndex               = (int) now()->dayOfWeek; // 0 (Sun) - 6 (Sat)
        $filters['day_index']   = $dayIndex;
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

    protected function validateTripInputs(array $data, ?int $excludeTripId = null): void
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

        $bus = Bus::with('operator')->find($data['bus_id']);
        if (! $bus || ! $bus->is_active) {
            throw ValidationException::withMessages(['bus_id' => ['Bus must exist and be active.']]);
        }

        if (! $bus->operator || ! $bus->operator->is_active) {
            throw ValidationException::withMessages(['bus_id' => ['Bus must belong to an active operator.']]);
        }

        $route = TransitRoute::find($data['route_id']);
        if (! $route || ! $route->is_active) {
            throw ValidationException::withMessages(['route_id' => ['Route must exist and be active.']]);
        }

        if ($this->tripRepository->existsDuplicate((int) $data['bus_id'], (int) $data['route_id'], (string) $data['departure_time'], $excludeTripId)) {
            throw ValidationException::withMessages(['departure_time' => ['Duplicate trip exists for the same bus, route and departure_time.']]);
        }

        if (($data['status'] ?? 'Active') !== 'Cancelled'
            && $this->tripRepository->hasOverlap((int) $data['bus_id'], (string) $data['departure_time'], (string) $data['arrival_time'], $excludeTripId, $days)) {
            throw ValidationException::withMessages(['departure_time' => ['Trip overlaps with an existing trip for this bus.']]);
        }

        if (($data['status'] ?? 'Active') === 'Active' && ! $bus->is_active) {
            throw ValidationException::withMessages(['status' => ['Inactive buses cannot have active trips.']]);
        }
    }
}
