<?php
namespace App\Models;

use App\Support\TripTimetable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A KSRTC schedule: the trips one bus runs in a day, their service type and when they run.
 * Its trips hold a copy of all this (the passenger searches read trips), written by ScheduleService only.
 */
class DepotSchedule extends Model
{
    use SoftDeletes;

    protected $fillable = ['depot_id', 'bus_id', 'name', 'service_type', 'status', 'days_of_week', 'starts_on', 'ends_on', 'season', 'dates', 'off_dates'];

    protected $attributes = ['status' => 'Active'];

    protected $casts = [
        'days_of_week' => 'array',
        'starts_on'    => 'date:Y-m-d',
        'ends_on'      => 'date:Y-m-d',
        'dates'        => 'array',
        'off_dates'    => 'array',
    ];

    public function depot()
    {
        return $this->belongsTo(Depot::class);
    }

    public function bus()
    {
        return $this->belongsTo(Bus::class);
    }

    public function trips()
    {
        return $this->hasMany(Trip::class, 'schedule_id')->orderBy('departure_time');
    }

    /** week = all year, season = between two dates, dates = only on picked dates. */
    public function plan(): string
    {
        return $this->dates ? 'dates' : ($this->starts_on ? 'season' : 'week');
    }

    /** "Every day", "Sabarimala, 15 Nov – 20 Jan", "Only on 14 Jan" (panel) */
    public function planLabel(): string
    {
        $short = fn ($date) => Carbon::parse($date)->format('j M');
        $list  = fn (?array $dates) => implode(', ', array_map($short, $dates ?? []));
        $days  = TripTimetable::daysLabel($this->days_of_week);
        $label = match ($this->plan()) {
            'dates'  => ($this->season ? "{$this->season}, only" : 'Only') . ' on ' . $list($this->dates),
            'season' => "{$this->season}, {$short($this->starts_on)} – {$short($this->ends_on)}" . ($days === 'Every day' ? '' : ", {$days}"),
            default  => $days,
        };

        return $label . ($this->off_dates ? ', not on ' . $list($this->off_dates) : '');
    }

    /** What every trip of this schedule has in common, as input for TripService. */
    public function tripData(): array
    {
        return [
            'schedule_id'  => $this->id,
            'depot_id'     => $this->depot_id,
            'bus_id'       => $this->bus_id,
            'service_type' => $this->service_type,
            'status'       => $this->status,
            'days_of_week' => $this->days_of_week,
            'starts_on'    => $this->starts_on?->toDateString(),
            'ends_on'      => $this->ends_on?->toDateString(),
            'season'       => $this->season,
            'dates'        => $this->dates ?? [],
            'off_dates'    => $this->off_dates ?? [],
        ];
    }
}
