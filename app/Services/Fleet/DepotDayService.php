<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\Depot;
use App\Models\DepotSchedule;
use App\Models\Station;
use App\Models\Trip;
use App\Models\TripDayStatus;
use App\Models\TripSubstitution;
use App\Models\User;
use App\Services\BusService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A depot's day: every Government trip passing its station plus its own trips, and the changes of one day to its schedules. */
class DepotDayService
{
    public const TODAYS_BUS = "Today's bus"; // reason of a bus set by a depot

    public function __construct(
        protected FleetDayService $day,
        protected SubstitutionService $substitutions,
        protected DayStatusService $statuses,
        protected FleetBusService $buses,
        protected BusService $busNumbers
    ) {}

    /** Rows of FleetDayService::json() with the time at the station, by that time. */
    public function day(Depot $depot, CarbonInterface $date): array
    {
        $stops = Station::where('id', $depot->station_id)->orWhere('parent_id', $depot->station_id)->pluck('id')->all();
        $gov   = fn ($q) => $q->where('type', 'Government')->where('is_active', true);

        $trips = Trip::where(fn ($q) => $q
            ->where('depot_id', $depot->id)
            ->orWhere(fn ($w) => $w
                ->whereHas('route.nodes', fn ($n) => $n->whereIn('station_id', $stops))
                ->where(fn ($g) => $g
                    ->whereHas('bus', fn ($b) => $b->where('is_active', true)->whereHas('operator', $gov))
                    ->orWhere(fn ($d) => $d->whereNull('bus_id')->whereHas('depot', fn ($p) => $p->where('is_active', true)->whereHas('operator', $gov))))));

        $rows  = $this->day->run($trips, $date);
        $names = User::whereIn('id', $rows->pluck('changed_by')->filter()->unique())->pluck('name', 'id');

        return $rows->map(function (array $row) use ($depot, $stops, $names) {
            $trip = $row['trip'];
            $own  = $trip->depot_id === $depot->id;

            return $this->day->json($row) + [
                'service_type' => $trip->service_type,
                'operator'     => ($trip->depot?->operator ?? $trip->bus?->operator)?->name,
                'depot'        => $trip->depot?->only(['id', 'name']),
                'season'       => $trip->season,
                'schedule_id'  => $own ? $trip->schedule_id : null,
                'can_edit'     => $own,
                // Who changed it is shown inside the depot only.
                'changed_by'   => $own && $row['changed_by'] ? $names->get($row['changed_by']) : null,
                'station_time' => $this->timeAt($trip, $stops),
            ];
        })->map(fn ($r) => $r['can_edit'] ? $r : ['reason' => null] + $r)
            ->sortBy([fn ($a, $b) => ($a['station_time'] ?? $a['departure_time']) <=> ($b['station_time'] ?? $b['departure_time']), fn ($a, $b) => $a['id'] <=> $b['id']])
            ->values()->all();
    }

    /** Timetable time at the first of these stops, by distance. Null when the trip does not pass them. */
    protected function timeAt(Trip $trip, array $stops): ?string
    {
        $node  = $trip->route?->nodes->sortBy('stop_sequence')->first(fn ($n) => in_array($n->station_id, $stops, true));
        $total = (float) $trip->route?->distance;
        if (! $node) {
            return null;
        }

        $start = Carbon::parse($trip->departure_time);
        $share = $total > 0 ? min(1, $node->distance_from_origin / $total) : 0;

        return $start->copy()->addSeconds((int) round($start->diffInSeconds(Carbon::parse($trip->arrival_time)) * $share))->format('H:i:s');
    }

    public function buses(Depot $depot, array $filters, int $perPage)
    {
        return $this->buses->list($depot->operator_id, ['search' => $filters['search'] ?? null, 'depot_first' => $depot->id], $perPage);
    }

    /** Schedules with a trip on these day rows: usual bus, and the bus it had last, offered first. */
    public function schedules(Depot $depot, array $rows, CarbonInterface $date): array
    {
        $ids  = collect($rows)->where('can_edit', true)->pluck('schedule_id')->filter()->unique()->values();
        $last = TripSubstitution::with('substituteBus', 'trip:id,schedule_id')
            ->whereHas('trip', fn ($q) => $q->whereIn('schedule_id', $ids))
            ->whereDate('date', '<', $date->toDateString())->whereDate('date', '>=', $date->copy()->subDays(30)->toDateString())
            ->orderByDesc('date')->orderByDesc('id')->get()
            ->filter(fn ($s) => $s->substituteBus?->is_active)->unique('trip.schedule_id')->keyBy('trip.schedule_id');

        return DepotSchedule::with('bus')->whereKey($ids)->orderBy('name')->get()->map(fn (DepotSchedule $s) => [
            'id'           => $s->id,
            'name'         => $s->name,
            'service_type' => $s->service_type,
            'season'       => $s->season,
            'usual_bus'    => $s->bus?->only(['id', 'bus_number']),
            'last_bus'     => $last->get($s->id)?->substituteBus->only(['id', 'bus_number']),
        ])->all();
    }

    /**
     * The bus of a schedule on one date: all its trips still to finish, or those from one trip on (breakdown).
     * All or nothing. Null: not a schedule of this depot on that date.
     *
     * @return int|null trips changed
     */
    public function setBus(Depot $depot, int $userId, int $scheduleId, array $data): ?int
    {
        return $this->change($depot, $scheduleId, $data['date'], $data['from_trip_id'] ?? null, function (FleetScope $scope, Collection $rows, Carbon $date) use ($depot, $userId, $data) {
            $rows = $rows->where('status', '!=', TripDayStatus::CANCELLED);
            if ($rows->isEmpty()) {
                $this->fail('date', 'No trip is left to run on this day.');
            }

            $bus = $this->bus($depot, $data);
            Bus::whereKey($bus->id)->lockForUpdate()->first(); // two depots may pick the same bus
            $rows->each(fn ($r) => $r['substitution']?->delete());
            foreach ($rows as $row) {
                if ($row['trip']->bus_id === $bus->id) { // the usual bus again
                    $this->day->refuseIfBusy($bus, $row['trip'], $date, 'substitute_bus_id');
                    continue;
                }
                $this->substitutions->create($scope, $userId, [
                    'trip_id' => $row['trip']->id, 'substitute_bus_id' => $bus->id, 'date' => $data['date'], 'reason' => self::TODAYS_BUS,
                ]);
            }

            return $rows->count();
        });
    }

    /** Takes the bus of that day out again; the usual bus, if any, runs. */
    public function removeBus(Depot $depot, int $scheduleId, string $date): ?int
    {
        return $this->change($depot, $scheduleId, $date, null, function (FleetScope $scope, Collection $rows) {
            $rows = $rows->filter(fn ($r) => $r['substitution']);
            $rows->each(fn ($r) => $this->substitutions->cancel($scope, $r['substitution']->id));

            return $rows->count();
        });
    }

    /** Cancels every trip that has not left yet on that date. One already on the road is cancelled by itself. */
    public function cancelDay(Depot $depot, int $userId, int $scheduleId, string $date, ?string $reason): ?int
    {
        return $this->change($depot, $scheduleId, $date, null, function (FleetScope $scope, Collection $rows) use ($userId, $date, $reason) {
            $rows = $rows->where('status', '!=', TripDayStatus::CANCELLED)
                ->reject(fn ($r) => Carbon::parse("{$date} {$r['trip']->departure_time}")->isPast());
            if ($rows->isEmpty()) {
                $this->fail('date', 'No trip is left to cancel on this day.');
            }
            $rows->each(fn ($r) => $this->statuses->save($scope, $userId, $r['trip']->id, ['date' => $date, 'status' => TripDayStatus::CANCELLED, 'reason' => $reason]));

            return $rows->count();
        });
    }

    public function undoCancelDay(Depot $depot, int $scheduleId, string $date): ?int
    {
        return $this->change($depot, $scheduleId, $date, null, function (FleetScope $scope, Collection $rows) use ($date) {
            $rows = $rows->where('status', TripDayStatus::CANCELLED);
            $rows->each(fn ($r) => $this->statuses->undo($scope, $r['trip']->id, $date));

            return $rows->count();
        });
    }

    /** Runs $action on the schedule's trips of that date that are not over yet, in one transaction. */
    protected function change(Depot $depot, int $scheduleId, string $day, ?int $fromTripId, callable $action): ?int
    {
        $scope = FleetScope::depot($depot);
        $date  = Carbon::parse($day)->startOfDay();

        return DB::transaction(function () use ($scope, $scheduleId, $date, $fromTripId, $action) {
            $scope->lock();
            $rows = $this->day->tripsOn($scope, $date)->filter(fn ($r) => $r['trip']->schedule_id === $scheduleId)->values();
            if ($rows->isEmpty()) {
                return null;
            }
            if ($fromTripId) {
                $from = $rows->first(fn ($r) => $r['trip']->id === $fromTripId) ?? $this->fail('from_trip_id', 'Pick a trip of this schedule.');
                $rows = $rows->filter(fn ($r) => $r['trip']->departure_time >= $from['trip']->departure_time);
            }
            $rows = $rows->reject(fn ($r) => $this->day->isOver($r, $date))->values();
            if ($rows->isEmpty()) {
                $this->fail('date', 'The trips of this day are over.');
            }

            return $action($scope, $rows, $date);
        });
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    /** By id, or by a typed number: a number Yathra does not know yet becomes a bus of this operator. */
    protected function bus(Depot $depot, array $data): Bus
    {
        if (! empty($data['bus_id'])) {
            return Bus::where('operator_id', $depot->operator_id)->where('is_active', true)->find($data['bus_id'])
                ?? throw ValidationException::withMessages(['bus_id' => ['Pick a bus from the list.']]);
        }

        $known = Bus::where('bus_number_code', $this->busNumbers->normalizeBusNumber($data['bus_number']))->first();
        if ($known && ($known->operator_id !== $depot->operator_id || ! $known->is_active)) {
            throw ValidationException::withMessages(['bus_number' => [$known->is_active ? 'This number belongs to another operator.' : 'This bus is switched off in Yathra.']]);
        }

        if ($known) {
            return $known; // an existing bus keeps its home depot: buses help other depots for a day
        }
        $bus = $this->buses->create($depot->operator_id, ['bus_name' => $depot->operator->name, 'bus_number' => $data['bus_number'], 'total_seats' => 50]);
        $bus->update(['depot_id' => $depot->id]); // a new number typed by depot staff is a bus of this depot

        return $bus;
    }
}
