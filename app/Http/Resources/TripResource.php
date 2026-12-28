<?php
namespace App\Http\Resources;

use App\Models\Trip;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TripResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'bus_id'         => $this->bus_id,
            'route_id'       => $this->route_id,
            'departure_time' => $this->departure_time,
            'arrival_time'   => $this->arrival_time,
            'days_of_week'   => $this->days_of_week,
            'service_type'   => $this->service_type,
            'season'         => $this->season,
            'starts_on'      => $this->starts_on?->toDateString(),
            'ends_on'        => $this->ends_on?->toDateString(),
            'status'         => $this->status,
            // Today's plan and changes (TripDayService::apply); only where the controller asked for it.
            $this->mergeWhen(array_key_exists('today', $this->resource->getAttributes()), fn () => [
                'is_running_today' => $this->is_running_today,
                'only_on'          => $this->only_on,
                'today'            => $this->today,
            ]),
            'bus'            => $this->bus_id || ! $this->relationLoaded('depot') ? new BusResource($this->whenLoaded('bus')) : $this->serviceAsBus(),
            'route'          => new TransitRouteResource($this->whenLoaded('route')),
        ];
    }

    /** A depot trip has no fixed bus: the apps get the service in the same fields. */
    protected function serviceAsBus(): array
    {
        $operator = $this->depot?->operator;

        return [
            'id'         => null,
            'bus_name'   => Trip::serviceName($operator?->name, $this->service_type),
            'bus_number' => $this->day_bus ?? '',
            'bus_color'  => null,
            'operator'   => $operator ? new OperatorResource($operator) : null,
        ];
    }
}
