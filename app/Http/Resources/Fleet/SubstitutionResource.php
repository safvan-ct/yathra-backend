<?php
namespace App\Http\Resources\Fleet;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubstitutionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $bus = fn ($b) => $b?->only(['id', 'bus_name', 'bus_number']);

        return [
            'id'             => $this->id,
            'trip_id'        => $this->trip_id,
            'date'           => $this->date->format('Y-m-d'),
            'reason'         => $this->reason,
            'departure_time' => $this->trip->departure_time,
            'arrival_time'   => $this->trip->arrival_time,
            'route_id'       => $this->trip->route_id,
            'origin'         => $this->trip->route?->origin?->name,
            'destination'    => $this->trip->route?->destination?->name,
            'bus'            => $bus($this->trip->bus),
            'substitute_bus' => $bus($this->substituteBus),
        ];
    }
}
