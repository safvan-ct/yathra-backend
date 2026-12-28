<?php
namespace App\Http\Resources\Fleet;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A schedule in a depot's timetable, with its trips. */
class ScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'service_type' => $this->service_type,
            'status'       => $this->status,
            'plan'         => $this->plan(),
            'days_of_week' => $this->days_of_week,
            'season'       => $this->season,
            'starts_on'    => $this->starts_on?->toDateString(),
            'ends_on'      => $this->ends_on?->toDateString(),
            'dates'        => $this->dates ?? [],
            'off_dates'    => $this->off_dates ?? [],
            'bus'          => $this->bus?->only(['id', 'bus_name', 'bus_number']),
            'trips'        => $this->trips->map(fn ($t) => [
                'id'             => $t->id,
                'route_id'       => $t->route_id,
                'origin'         => $t->route?->origin?->name,
                'destination'    => $t->route?->destination?->name,
                'departure_time' => substr($t->departure_time, 0, 5),
                'arrival_time'   => substr($t->arrival_time, 0, 5),
            ])->values(),
        ];
    }
}
