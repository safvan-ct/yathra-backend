<?php
namespace App\Http\Resources;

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
            'status'         => $this->status,
            // Today's change by the owner (TripDayService::apply); only where the controller asked for it.
            'today'          => $this->when(array_key_exists('today', $this->resource->getAttributes()), fn () => $this->today),
            'bus'            => new BusResource($this->whenLoaded('bus')),
            'route'          => new TransitRouteResource($this->whenLoaded('route')),
        ];
    }
}
