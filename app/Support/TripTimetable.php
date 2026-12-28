<?php
namespace App\Support;

use App\Models\Trip;

/** View data for the trip timetable of a bus (admin "Manage trips" page). Days are stored Sun..Sat. */
class TripTimetable
{
    public const DAY_SHORT = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    public const DAY_LETTER = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];

    public static function minutes(?string $time): int
    {
        if (! $time) {
            return 0;
        }
        [$h, $m] = array_map('intval', explode(':', $time) + [0, 0]);

        return $h * 60 + $m;
    }

    public static function hhmm(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? "{$h} h " : '') . ($m || ! $h ? "{$m} m" : ''));
    }

    public static function daysLabel(array $days): string
    {
        $d = array_map(fn ($v) => (int) (bool) $v, array_values($days + array_fill(0, 7, 0)));
        $key = implode('', array_slice($d, 0, 7));

        return match ($key) {
            '1111111' => 'Every day',
            '0111111' => 'Mon–Sat',
            '0111110' => 'Mon–Fri',
            '1000001' => 'Weekends',
            '0000000' => 'No days',
            default   => implode(', ', array_values(array_filter(self::DAY_SHORT, fn ($_, $i) => $d[$i], ARRAY_FILTER_USE_BOTH))),
        };
    }

    /** @return array{trips: array<int, array>, summary: array} */
    public static function forBus(int $busId): array
    {
        return self::build($busId);
    }

    /** "Every day", "Sabarimala, 15 Nov – 20 Jan", "Only on 14 Jan" */
    public static function planLabel(Trip $trip): string
    {
        $short = fn ($date) => $date->format('j M');
        $days  = self::daysLabel((array) $trip->days_of_week);
        $off   = $trip->specialDates->where('runs', false)->map(fn ($d) => $short($d->date));

        $label = match ($trip->plan()) {
            'dates'  => implode(', ', array_filter([$trip->season, 'only on ' . $trip->specialDates->where('runs', true)->map(fn ($d) => $short($d->date))->implode(', ')])),
            'season' => "{$trip->season}, {$short($trip->starts_on)} – {$short($trip->ends_on)}, {$days}",
            default  => $days,
        };

        return ucfirst($label) . ($off->isEmpty() ? '' : ', not on ' . $off->implode(', '));
    }

    protected static function build(int $busId): array
    {
        $trips = Trip::with(['route.origin', 'route.destination', 'specialDates', 'schedule'])
            ->where('bus_id', $busId)
            ->orderBy('departure_time')
            ->get()
            ->map(function (Trip $t) {
                $dep  = self::minutes($t->departure_time);
                $arr  = self::minutes($t->arrival_time);
                $days = array_map(fn ($v) => (int) (bool) $v, array_values(((array) $t->days_of_week) + array_fill(0, 7, 0)));

                return [
                    'id'          => $t->id,
                    'dep'         => self::hhmm($dep),
                    'arr'         => self::hhmm($arr),
                    'dep_min'     => $dep,
                    'arr_min'     => $arr,
                    'duration'    => self::duration(max(0, $arr - $dep)),
                    'origin'      => $t->route->origin->name ?? '?',
                    'destination' => $t->route->destination->name ?? '?',
                    'variant'     => $t->route->path_signature ?? '',
                    'days'        => array_slice($days, 0, 7),
                    'days_label'  => self::planLabel($t),
                    'schedule'    => $t->schedule?->only(['id', 'name']),
                    'status'      => $t->status ?: 'Active',
                    'is_active'   => (bool) $t->is_active,
                ];
            })
            ->values()
            ->all();

        $running = array_filter($trips, fn ($t) => $t['status'] !== 'Cancelled');
        $minutes = array_sum(array_map(fn ($t) => max(0, $t['arr_min'] - $t['dep_min']), $running));

        return [
            'trips'   => $trips,
            'summary' => [
                'count'   => count($trips),
                'onRoad'  => self::duration($minutes),
                'first'   => $trips[0]['dep'] ?? null,
                'last'    => $trips ? end($trips)['dep'] : null,
            ],
        ];
    }
}
