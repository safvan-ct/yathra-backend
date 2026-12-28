<?php
namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A private trip has a bus. A depot trip belongs to a schedule, and has a bus only when one always runs it. */
class Trip extends Model
{
    use HasFactory, SoftDeletes;

    public const SERVICE_TYPES = ['Ordinary', 'Fast Passenger', 'Super Fast', 'Super Deluxe', 'Low Floor', 'Other'];

    public $dontLog = []; // is_active changes are logged (who switched it off)

    protected $fillable = [
        'bus_id',
        'depot_id',
        'schedule_id',
        'route_id',
        'service_type',
        'departure_time',
        'arrival_time',
        'days_of_week',
        'starts_on',
        'ends_on',
        'season',
        'status',
        'is_active',
    ];

    protected $casts = [
        'days_of_week' => 'json',
        'starts_on'    => 'date:Y-m-d',
        'ends_on'      => 'date:Y-m-d',
    ];

    public function bus()
    {
        return $this->belongsTo(Bus::class);
    }

    public function depot()
    {
        return $this->belongsTo(Depot::class);
    }

    /** Set for every depot trip: change it through ScheduleService. */
    public function schedule()
    {
        return $this->belongsTo(DepotSchedule::class, 'schedule_id');
    }

    public function route()
    {
        return $this->belongsTo(TransitRoute::class, 'route_id');
    }

    /** Dates that differ from the weekly plan. */
    public function specialDates()
    {
        return $this->hasMany(TripDate::class)->orderBy('date');
    }

    public function suggestions()
    {
        return $this->morphMany(Suggestion::class, 'suggestable');
    }

    /** The one rule for "does it run on this date": a special date decides, else the season and the weekday. */
    public function runsOn(CarbonInterface $date): bool
    {
        $day     = $date->toDateString();
        $special = $this->specialDates->first(fn (TripDate $d) => $d->date->toDateString() === $day);
        if ($special) {
            return $special->runs;
        }

        return ! empty(((array) $this->days_of_week)[$date->dayOfWeek])
            && (! $this->starts_on || $this->starts_on->toDateString() <= $day)
            && (! $this->ends_on || $this->ends_on->toDateString() >= $day);
    }

    /** week = all year, season = between two dates, dates = only on picked dates. */
    public function plan(): string
    {
        return match (true) {
            $this->specialDates->contains('runs', true) => 'dates',
            (bool) $this->starts_on                     => 'season',
            default                                     => 'week',
        };
    }

    /** Some date on which both trips run. */
    public function sharesDayWith(Trip $other): bool
    {
        $from = collect([$this->starts_on, $other->starts_on])->filter()->max();
        $to   = collect([$this->ends_on, $other->ends_on])->filter()->min();

        if (! $from || ! $to) { // both all year
            return (bool) array_filter(range(0, 6), fn ($i) => ! empty(((array) $this->days_of_week)[$i]) && ! empty(((array) $other->days_of_week)[$i]));
        }
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if ($this->runsOn($day) && $other->runsOn($day)) {
                return true;
            }
        }

        return false;
    }

    /** What passengers read when no bus is fixed: "KSRTC Fast Passenger". */
    public static function serviceName(?string $operator, ?string $type): string
    {
        return trim(($operator ?: 'Bus') . ' ' . ($type === 'Other' ? '' : $type));
    }
}
