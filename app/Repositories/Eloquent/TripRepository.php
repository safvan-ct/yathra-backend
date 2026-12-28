<?php
namespace App\Repositories\Eloquent;

use App\Models\Trip;
use App\Models\TripDate;
use App\Repositories\Interfaces\TripRepositoryInterface;
use Illuminate\Support\Facades\DB;

class TripRepository implements TripRepositoryInterface
{
    private const RELATIONS = ['bus.operator', 'depot.operator', 'route.origin', 'route.destination', 'specialDates'];

    public function paginate(array $filters = [], int $perPage = 15)
    {
        $query = Trip::query()->with(self::RELATIONS);

        if (! empty($filters['route_id'])) {
            $query->where('route_id', $filters['route_id']);
        }

        if (! empty($filters['bus_id'])) {
            $query->where('bus_id', $filters['bus_id']);
        }

        if (! empty($filters['operator_id'])) {
            $query->where(fn ($q) => $q->whereHas('bus', fn ($b) => $b->where('operator_id', $filters['operator_id']))
                ->orWhereHas('depot', fn ($d) => $d->where('operator_id', $filters['operator_id'])));
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['active_only']) && (bool) $filters['active_only']) {
            $query->whereIn('status', ['Active', 'Delayed']);
        }

        if (! empty($filters['current'])) { // without seasons that are over
            $query->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
        }

        // Same rule as Trip::runsOn(), in SQL so the pages are right.
        if (! empty($filters['runs_today'])) {
            $today = today()->toDateString();
            $day   = today()->dayOfWeek;
            $on    = fn (bool $runs) => TripDate::whereColumn('trip_id', 'trips.id')->whereDate('date', $today)->where('runs', $runs);
            $query->whereNotExists($on(false))->where(fn ($q) => $q->whereExists($on(true))
                ->orWhere(fn ($w) => $w->whereRaw("JSON_EXTRACT(days_of_week, '$[$day]') = true")
                    ->where(fn ($s) => $s->whereNull('starts_on')->orWhereDate('starts_on', '<=', $today))
                    ->where(fn ($s) => $s->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))));
        }

        if (isset($filters['day_index'])) {
            $dayIndex = (int) $filters['day_index'];
            $query->whereRaw("JSON_EXTRACT(days_of_week, '$[$dayIndex]') = true");
        }

        return $query->orderBy('departure_time')->paginate($perPage);
    }

    public function find(int $id)
    {
        return Trip::with(self::RELATIONS)->find($id);
    }

    public function create(array $data)
    {
        return Trip::create($data);
    }

    public function update(int $id, array $data)
    {
        $trip = Trip::find($id);
        if (! $trip) {
            return null;
        }

        $trip->update($data);
        return $trip->fresh(self::RELATIONS);
    }

    public function delete(int $id)
    {
        $trip = Trip::find($id);
        if (! $trip) {
            return false;
        }

        return $trip->delete();
    }

    public function existsDuplicate(int $busId, int $routeId, string $departureTime, int|array|null $excludeId = null): bool
    {
        $query = Trip::query()
            ->where('bus_id', $busId)
            ->where('route_id', $routeId)
            ->where('departure_time', $departureTime)
            ->whereNull('deleted_at');

        if ($excludeId) {
            $query->whereNotIn('id', (array) $excludeId);
        }

        return $query->exists();
    }

    /**
     * Same bus, overlapping times, and (when $plan is given) at least one date on which both run.
     * Trips on different days or in different seasons at the same time do not clash.
     */
    public function hasOverlap(int $busId, string $departureTime, string $arrivalTime, int|array|null $excludeId = null, ?Trip $plan = null): bool
    {
        $query = Trip::query()
            ->where('bus_id', $busId)
            ->whereNull('deleted_at')
            ->whereIn('status', ['Active', 'Delayed'])
            ->whereRaw('? < arrival_time AND ? > departure_time', [$departureTime, $arrivalTime]);

        if ($excludeId) {
            $query->whereNotIn('id', (array) $excludeId);
        }

        if ($plan === null) {
            return $query->exists();
        }

        return $query->with('specialDates')->get()->contains(fn (Trip $trip) => $trip->sharesDayWith($plan));
    }

    /** The depot already has this route at this time on a shared date. */
    public function existsDepotDuplicate(int $depotId, int $routeId, string $departureTime, Trip $plan, int|array|null $excludeId = null): bool
    {
        return Trip::with('specialDates')
            ->where('depot_id', $depotId)->where('route_id', $routeId)->where('departure_time', $departureTime)
            ->where('status', '!=', 'Cancelled')
            ->when($excludeId, fn ($q) => $q->whereNotIn('id', (array) $excludeId))
            ->get()->contains(fn (Trip $trip) => $trip->sharesDayWith($plan));
    }

    /** Not removed, not a season that is over. A trip without a bus needs a depot in use. */
    protected function visible($query, bool $activeBus = false): void
    {
        $query->whereNull('ts.deleted_at')
            ->where(fn ($q) => $q->whereNull('ts.ends_on')->orWhere('ts.ends_on', '>=', today()->toDateString()))
            ->where(fn ($q) => $q
                ->where(fn ($b) => $b->whereNotNull('b.id')->whereNull('b.deleted_at')->when($activeBus, fn ($a) => $a->where('b.is_active', true)))
                ->orWhere(fn ($d) => $d->whereNull('ts.bus_id')->where('ts.is_active', true)->where('dep.is_active', true)->whereNull('dep.deleted_at')));
    }

    public function tripBusesByWaitTime(int $from, int $to)
    {
        $waitInSec = 45;

        return DB::table('trips as ts')
            ->leftJoin('buses as b', 'b.id', '=', 'ts.bus_id')
            ->leftJoin('depots as dep', 'dep.id', '=', 'ts.depot_id')
            ->leftJoin('operators as dop', 'dop.id', '=', 'dep.operator_id')
            ->join('routes as r', 'r.id', '=', 'ts.route_id')
            ->join('route_nodes as rn_from', fn($join) => $join->on('rn_from.route_id', '=', 'ts.route_id')->where('rn_from.station_id', $from))
            ->join('route_nodes as rn_to', fn($join) => $join->on('rn_to.route_id', '=', 'ts.route_id')->where('rn_to.station_id', $to))

            ->whereColumn('rn_from.stop_sequence', '<', 'rn_to.stop_sequence')
            ->whereIn('ts.status', ['Active', 'Delayed']) // Cancelled = stopped
            ->where(fn ($q) => $this->visible($q))

            ->select([
                'ts.id as trip_id',
                'ts.bus_id',
                'b.bus_name',
                'b.bus_number',
                'b.bus_color',
                'ts.days_of_week', // JSON array Sun..Sat
                'ts.starts_on',
                'ts.ends_on',
                'ts.season',
                'ts.service_type',
                'dop.name as depot_operator',
                'r.distance as total_distance_km',

                // distance between stops
                DB::raw("(rn_to.distance_from_origin - rn_from.distance_from_origin) as trip_distance_km"),

                // check if the trip is running today
                DB::raw("JSON_EXTRACT(ts.days_of_week, CONCAT('$[', DAYOFWEEK(CURDATE()) - 1, ']')) as is_running_today"),

                // total trip seconds (overnight safe)
                // DB::raw("
                //     TIME_TO_SEC(
                //         IF(
                //             ts.arrival_time >= ts.departure_time,
                //             TIMEDIFF(ts.arrival_time, ts.departure_time),
                //             TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                //         )
                //     ) as total_trip_seconds
                // "),

                // wait BETWEEN from → to (exclude both ends)
                DB::raw("GREATEST((rn_to.stop_sequence - rn_from.stop_sequence - 1), 0) * $waitInSec as wait_between_seconds"),

                // wait BEFORE from (exclude origin stop)
                DB::raw("GREATEST((rn_from.stop_sequence - 1), 0) * $waitInSec as wait_before_from_seconds"),

                // wait Total (exclude origin and end stop)
                // DB::raw("GREATEST((rn_to.stop_sequence - 2), 0) * $waitInSec as total_wait_seconds"),

                // average speed in km/h
                DB::raw("
                    ROUND(
                        (
                            r.distance /
                            NULLIF(
                                (
                                    TIME_TO_SEC(
                                        IF(
                                            ts.arrival_time >= ts.departure_time,
                                            TIMEDIFF(ts.arrival_time, ts.departure_time),
                                            TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                        )
                                    )
                                    +
                                    (GREATEST((rn_to.stop_sequence - rn_from.stop_sequence - 1), 0) * $waitInSec)
                                ),
                            0)
                        ) * 3600,
                        2
                    ) as speed_kmh
                "),

                // raw departure (A → FROM + wait before FROM)
                DB::raw("
                    ADDTIME(
                        ts.departure_time,
                        SEC_TO_TIME(
                            (
                                rn_from.distance_from_origin /
                                (
                                    r.distance /
                                    NULLIF(
                                        TIME_TO_SEC(
                                            IF(
                                                ts.arrival_time >= ts.departure_time,
                                                TIMEDIFF(ts.arrival_time, ts.departure_time),
                                                TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                            )
                                        ),
                                    0)
                                )
                            )
                            +
                            (GREATEST((rn_from.stop_sequence - 1), 0) * $waitInSec)
                        )
                    ) as departure_time_raw
                "),

                // formatted departure
                DB::raw("
                    DATE_FORMAT(
                        ADDTIME(
                            ts.departure_time,
                            SEC_TO_TIME(
                                (
                                    rn_from.distance_from_origin /
                                    (
                                        r.distance /
                                        NULLIF(
                                            TIME_TO_SEC(
                                                IF(
                                                    ts.arrival_time >= ts.departure_time,
                                                    TIMEDIFF(ts.arrival_time, ts.departure_time),
                                                    TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                                )
                                            ),
                                        0)
                                    )
                                )
                                +
                                (GREATEST((rn_from.stop_sequence - 1), 0) * $waitInSec)
                            )
                        ),
                        '%h:%i %p'
                    ) as departure_time
                "),

                // formatted arrival (A → TO + wait before TO)
                DB::raw("
                    DATE_FORMAT(
                        ADDTIME(
                            ts.departure_time,
                            SEC_TO_TIME(
                                (
                                    rn_to.distance_from_origin /
                                    (
                                        r.distance /
                                        NULLIF(
                                            TIME_TO_SEC(
                                                IF(
                                                    ts.arrival_time >= ts.departure_time,
                                                    TIMEDIFF(ts.arrival_time, ts.departure_time),
                                                    TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                                )
                                            ),
                                        0)
                                    )
                                )
                                +
                                (GREATEST((rn_to.stop_sequence - rn_from.stop_sequence - 1), 0) * $waitInSec)
                            )
                        ),
                        '%h:%i %p'
                    ) as arrival_time
                "),

                // time taken (FROM → TO + only intermediate wait)
                DB::raw("
                    SEC_TO_TIME(
                        (
                            (
                                (rn_to.distance_from_origin - rn_from.distance_from_origin) / r.distance
                            ) *
                            TIME_TO_SEC(
                                IF(
                                    ts.arrival_time >= ts.departure_time,
                                    TIMEDIFF(ts.arrival_time, ts.departure_time),
                                    TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                )
                            )
                        )
                        +
                        (GREATEST((rn_to.stop_sequence - rn_from.stop_sequence - 1), 0) * $waitInSec)
                    ) as time_taken_raw
                "),

                // formatted time_taken
                DB::raw("
                    CONCAT(
                        FLOOR(
                            (
                                (
                                    (
                                        (rn_to.distance_from_origin - rn_from.distance_from_origin) / r.distance
                                    ) *
                                    TIME_TO_SEC(
                                        IF(
                                            ts.arrival_time >= ts.departure_time,
                                            TIMEDIFF(ts.arrival_time, ts.departure_time),
                                            TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                        )
                                    )
                                )
                                +
                                (GREATEST((rn_to.stop_sequence - rn_from.stop_sequence - 1), 0) * $waitInSec)
                            ) / 3600
                        ),
                        'h ',
                        FLOOR(
                            MOD(
                                (
                                    (
                                        (
                                            (rn_to.distance_from_origin - rn_from.distance_from_origin) / r.distance
                                        ) *
                                        TIME_TO_SEC(
                                            IF(
                                                ts.arrival_time >= ts.departure_time,
                                                TIMEDIFF(ts.arrival_time, ts.departure_time),
                                                TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                            )
                                        )
                                    )
                                    +
                                    (GREATEST((rn_to.stop_sequence - rn_from.stop_sequence - 1), 0) * $waitInSec)
                                ),
                                3600
                            ) / 60
                        ),
                        'm'
                    ) as time_taken
                "),
            ])

            ->orderByRaw("CASE WHEN departure_time_raw >= CURTIME() THEN 0 ELSE 1 END")
        // ->orderBy('departure_time_raw')
            ->get();
    }

    public function tripBusesWithoutWait(int $from, int $to)
    {
        $now      = now();
        $dayIndex = $now->dayOfWeek;
        $time     = $now->subMinutes(15)->format('H:i:s');

        return DB::table('trips as ts')
            ->leftJoin('buses as b', 'b.id', '=', 'ts.bus_id')
            ->leftJoin('depots as dep', 'dep.id', '=', 'ts.depot_id')
            ->leftJoin('operators as dop', 'dop.id', '=', 'dep.operator_id')
            ->join('routes as r', 'r.id', '=', 'ts.route_id')
            ->join('route_nodes as rn_from', fn($join) => $join->on('rn_from.route_id', '=', 'ts.route_id')->where('rn_from.station_id', $from))
            ->join('route_nodes as rn_to', fn($join) => $join->on('rn_to.route_id', '=', 'ts.route_id')->where('rn_to.station_id', $to))

            ->whereColumn('rn_from.stop_sequence', '<', 'rn_to.stop_sequence')
            ->whereIn('ts.status', ['Active', 'Delayed']) // Cancelled = stopped
            ->where(fn ($q) => $this->visible($q))

            ->select([
                'ts.id as trip_id',
                'ts.bus_id',
                'b.bus_name',
                'b.bus_number',
                'b.bus_color',
                'ts.days_of_week', // JSON array Sun..Sat
                'ts.starts_on',
                'ts.ends_on',
                'ts.season',
                'ts.service_type',
                'dop.name as depot_operator',
                'r.distance as total_distance_km',

                // distance between the two stations
                DB::raw("(rn_to.distance_from_origin - rn_from.distance_from_origin) as trip_distance_km"),

                // check if the trip is running today
                // DB::raw("JSON_EXTRACT(ts.days_of_week, CONCAT('$[', DAYOFWEEK(CURDATE()) - 1, ']')) as is_running_today"),
                DB::raw("JSON_EXTRACT(ts.days_of_week, '$[$dayIndex]') as is_running_today"),

                // total trip seconds
                // DB::raw("
                //     TIME_TO_SEC(
                //         IF(
                //             ts.arrival_time >= ts.departure_time,
                //             TIMEDIFF(ts.arrival_time, ts.departure_time),
                //             TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                //         )
                //     ) as total_trip_seconds
                // "),

                // speed (km/h)
                DB::raw("
                    ROUND(
                        (
                            r.distance /
                            NULLIF(
                                TIME_TO_SEC(
                                    IF(
                                        ts.arrival_time >= ts.departure_time,
                                        TIMEDIFF(ts.arrival_time, ts.departure_time),
                                        TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                    )
                                ),
                            0)
                        ) * 3600,
                        2
                    ) as speed_kmh
                "),

                // raw departure time (for sorting)
                DB::raw("
                    ADDTIME(
                        ts.departure_time,
                        SEC_TO_TIME(
                            rn_from.distance_from_origin /
                            (
                                r.distance /
                                NULLIF(
                                    TIME_TO_SEC(
                                        IF(
                                            ts.arrival_time >= ts.departure_time,
                                            TIMEDIFF(ts.arrival_time, ts.departure_time),
                                            TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                        )
                                    ),
                                0)
                            )
                        )
                    ) as departure_time_raw
                "),

                // formatted departure
                DB::raw("
                    DATE_FORMAT(
                        ADDTIME(
                            ts.departure_time,
                            SEC_TO_TIME(
                                rn_from.distance_from_origin /
                                (
                                    r.distance /
                                    NULLIF(
                                        TIME_TO_SEC(
                                            IF(
                                                ts.arrival_time >= ts.departure_time,
                                                TIMEDIFF(ts.arrival_time, ts.departure_time),
                                                TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                            )
                                        ),
                                    0)
                                )
                            )
                        ),
                        '%h:%i %p'
                    ) as departure_time
                "),

                // formatted arrival
                DB::raw("
                    DATE_FORMAT(
                        ADDTIME(
                            ts.departure_time,
                            SEC_TO_TIME(
                                rn_to.distance_from_origin /
                                (
                                    r.distance /
                                    NULLIF(
                                        TIME_TO_SEC(
                                            IF(
                                                ts.arrival_time >= ts.departure_time,
                                                TIMEDIFF(ts.arrival_time, ts.departure_time),
                                                TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                            )
                                        ),
                                    0)
                                )
                            )
                        ),
                        '%h:%i %p'
                    ) as arrival_time
                "),

                // time taken to travel between the two stations
                DB::raw("
                    SEC_TO_TIME(
                        (
                            (rn_to.distance_from_origin - rn_from.distance_from_origin) / r.distance
                        ) *
                        TIME_TO_SEC(
                            IF(
                                ts.arrival_time >= ts.departure_time,
                                TIMEDIFF(ts.arrival_time, ts.departure_time),
                                TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                            )
                        )
                    ) as time_taken_raw
                "),

                DB::raw("
                    CONCAT(
                        FLOOR(
                            (
                                (
                                    (rn_to.distance_from_origin - rn_from.distance_from_origin) / r.distance
                                ) *
                                TIME_TO_SEC(
                                    IF(
                                        ts.arrival_time >= ts.departure_time,
                                        TIMEDIFF(ts.arrival_time, ts.departure_time),
                                        TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                    )
                                )
                            ) / 3600
                        ),
                        'h ',
                        FLOOR(
                            MOD(
                                (
                                    (
                                        (rn_to.distance_from_origin - rn_from.distance_from_origin) / r.distance
                                    ) *
                                    TIME_TO_SEC(
                                        IF(
                                            ts.arrival_time >= ts.departure_time,
                                            TIMEDIFF(ts.arrival_time, ts.departure_time),
                                            TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)
                                        )
                                    )
                                ),
                                3600
                            ) / 60
                        ),
                        'm'
                    ) as time_taken
                "),
            ])

            ->orderByRaw("CASE WHEN departure_time_raw >= ? THEN 0 ELSE 1 END", [$time])
            // ->orderByRaw("CASE WHEN departure_time_raw >= SUBTIME(CURTIME(), '00:15:00') THEN 0 ELSE 1 END") // upcoming first, past later
            ->orderBy('departure_time_raw')
            ->orderBy('ts.id') // same time: always the same order
            ->get();
    }

    /**
     * Active trips whose route passes the station (or one of its child stops),
     * with the estimated time at that station: trip departure + distance / average speed.
     * Ordered by the time at the station.
     */
    public function tripsAtStation(int $stationId)
    {
        $dayIndex = now()->dayOfWeek;

        // whole-trip seconds (handles an arrival after midnight)
        $tripSeconds = "TIME_TO_SEC(IF(ts.arrival_time >= ts.departure_time, TIMEDIFF(ts.arrival_time, ts.departure_time), TIMEDIFF(ADDTIME(ts.arrival_time, '24:00:00'), ts.departure_time)))";
        // time at the station, wrapped past midnight, as a TIME
        $atStation = "SEC_TO_TIME(MOD(TIME_TO_SEC(ts.departure_time) + ROUND(rn.distance_from_origin / NULLIF(r.distance, 0) * {$tripSeconds}), 86400))";

        return DB::table('trips as ts')
            ->leftJoin('buses as b', 'b.id', '=', 'ts.bus_id')
            ->leftJoin('depots as dep', 'dep.id', '=', 'ts.depot_id')
            ->leftJoin('operators as dop', 'dop.id', '=', 'dep.operator_id')
            ->join('routes as r', 'r.id', '=', 'ts.route_id')
            ->join('route_nodes as rn', 'rn.route_id', '=', 'ts.route_id')
            ->join('stations as o', 'o.id', '=', 'r.origin_id')
            ->join('stations as d', 'd.id', '=', 'r.destination_id')
            ->where(fn($q) => $q->where('rn.station_id', $stationId)
                ->orWhereIn('rn.station_id', fn($sub) => $sub->select('id')->from('stations')->where('parent_id', $stationId)))
            ->whereIn('ts.status', ['Active', 'Delayed']) // Cancelled = stopped
            ->where(fn ($q) => $this->visible($q, true))
            ->select([
                'ts.id as trip_id',
                'b.id as bus_id',
                'b.bus_name',
                'b.bus_number',
                'b.bus_color',
                'ts.days_of_week', // JSON array Sun..Sat
                'ts.starts_on',
                'ts.ends_on',
                'ts.season',
                'ts.service_type',
                'dop.name as depot_operator',
                DB::raw("JSON_EXTRACT(ts.days_of_week, '$[$dayIndex]') as is_running_today"),
                'o.name as origin_name',
                'd.name as destination_name',
                'r.distance as total_distance_km',
                DB::raw("DATE_FORMAT(ts.departure_time, '%h:%i %p') as origin_departure_time"),
                DB::raw("DATE_FORMAT(ts.arrival_time, '%h:%i %p') as destination_arrival_time"),
                DB::raw("(rn.station_id = r.origin_id) as starts_here"),
                DB::raw("(rn.station_id = r.destination_id) as ends_here"),
                DB::raw("{$atStation} as time_at_stop_raw"),
                DB::raw("DATE_FORMAT({$atStation}, '%h:%i %p') as time_at_stop"),
            ])
            ->orderBy('time_at_stop_raw')
            ->orderBy('ts.id') // same time: always the same order
            ->get();
    }
}
