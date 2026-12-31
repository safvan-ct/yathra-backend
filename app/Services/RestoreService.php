<?php
namespace App\Services;

use App\Models\Bus;
use App\Models\Trip;
use App\Repositories\Interfaces\TripRepositoryInterface;
use App\Services\Fleet\ScheduleService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin panel recovery of soft-deleted buses and trips ("Removed" page).
 * A fleet owner removing a bus soft-deletes the bus and all its trips in one transaction
 * (FleetBusService::delete); those trips are found again by their deleted_at being within
 * WINDOW_SECONDS of the bus's. Crew assignments and deleted substitutions are not brought back.
 */
class RestoreService
{
    public const WINDOW_SECONDS = 10;

    public function __construct(
        protected TripRepositoryInterface $trips,
        protected ActivityLogService $log,
        protected ScheduleService $schedules,
    ) {}

    /** Trashed trips of a trashed bus that were removed together with it. */
    public function tripsRemovedWith(Bus $bus): Collection
    {
        if (! $bus->deleted_at) {
            return collect();
        }

        return Trip::onlyTrashed()
            ->where('bus_id', $bus->id)
            ->whereBetween('deleted_at', [
                $bus->deleted_at->copy()->subSeconds(self::WINDOW_SECONDS),
                $bus->deleted_at->copy()->addSeconds(self::WINDOW_SECONDS),
            ])
            ->orderBy('departure_time')
            ->get();
    }

    /** @return array{bus: Bus, restored: int, skipped: string[]} */
    public function restoreBus(int $id): array
    {
        $bus = Bus::onlyTrashed()->with('operator')->find($id);
        if (! $bus) {
            throw ValidationException::withMessages(['id' => ['This bus is not in the removed list.']]);
        }
        if (! $bus->operator || ! $bus->operator->is_active) {
            throw ValidationException::withMessages(['id' => ['Its operator is missing or switched off. Turn the operator on first.']]);
        }

        return DB::transaction(function () use ($bus) {
            $trips = $this->tripsRemovedWith($bus);

            $bus->restore();
            $this->log->log('restored', Bus::class, $bus->id, []);

            $restored = 0;
            $skipped  = [];
            foreach ($trips as $trip) {
                if ($reason = $this->clash($trip)) {
                    $skipped[] = $this->time($trip) . ' (' . $reason . ')';
                    continue;
                }
                $trip->restore();
                $this->log->log('restored', Trip::class, $trip->id, ['with_bus' => $bus->id]);
                $restored++;
            }

            return ['bus' => $bus, 'restored' => $restored, 'skipped' => $skipped];
        });
    }

    public function restoreTrip(int $id): Trip
    {
        $trip = Trip::onlyTrashed()->find($id);
        if (! $trip) {
            throw ValidationException::withMessages(['id' => ['This trip is not in the removed list.']]);
        }

        $bus = $trip->bus_id ? Bus::withTrashed()->find($trip->bus_id) : null;
        if (! $trip->bus_id && (! $trip->depot || ! $trip->depot->is_active)) {
            throw ValidationException::withMessages(['id' => ['Its depot is removed or switched off. Turn the depot on first.']]);
        }
        if ($trip->bus_id && (! $bus || $bus->trashed())) {
            $name = $bus ? trim($bus->bus_name . ' ' . $bus->bus_number) : 'its bus';
            throw ValidationException::withMessages(['id' => ["Restore {$name} first. The trip's bus is removed."]]);
        }

        return DB::transaction(function () use ($trip) {
            if ($trip->bus_id) {
                Bus::whereKey($trip->bus_id)->lockForUpdate()->first(); // same lock as TripService
            }
            if ($reason = $this->clash($trip)) {
                throw ValidationException::withMessages(['id' => ["Can't restore: {$reason}. Change or remove that trip first."]]);
            }
            $trip->schedule_id ? $this->schedules->restoreTrip($trip) : $trip->restore();
            $this->log->log('restored', Trip::class, $trip->id, []);

            return $trip;
        });
    }

    /** Why this trip can't come back next to the bus's live trips, or null. Same rules as TripService. */
    protected function clash(Trip $trip): ?string
    {
        $dep = substr((string) $trip->departure_time, 0, 8);
        $arr = substr((string) $trip->arrival_time, 0, 8);

        if (! $trip->bus_id) {
            return $this->trips->existsDepotDuplicate($trip->depot_id, $trip->route_id, $dep, $trip, $trip->id)
                ? 'the same trip at ' . substr($dep, 0, 5) . ' is already in the timetable' : null;
        }
        if ($this->trips->existsDuplicate($trip->bus_id, $trip->route_id, $dep, $trip->id)) {
            return 'the same trip at ' . substr($dep, 0, 5) . ' is already in the timetable';
        }
        if (in_array($trip->status, ['Active', 'Delayed'], true)
            && $this->trips->hasOverlap($trip->bus_id, $dep, $arr, $trip->id, $trip)) {
            return 'another trip of this bus runs at that time';
        }

        return null;
    }

    protected function time(Trip $trip): string
    {
        return substr((string) $trip->departure_time, 0, 5) . '–' . substr((string) $trip->arrival_time, 0, 5);
    }
}
