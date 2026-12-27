<?php
namespace App\Http\Resources\Fleet;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A bus as its owner sees it, with its crew. */
class FleetBusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $crew = $this->relationLoaded('crew') ? $this->crew : collect();
        $person = fn ($c) => $c ? $c->only(['id', 'name', 'phone', 'role']) : null;

        return [
            'id'          => $this->id,
            'bus_name'    => $this->bus_name,
            'bus_number'  => $this->bus_number,
            'category'    => $this->category,
            'bus_color'   => $this->bus_color,
            'total_seats' => $this->total_seats,
            'is_active'   => $this->is_active,
            'driver'      => $person($crew->first(fn ($c) => $c->isDriver())),
            'staff'       => $person($crew->first(fn ($c) => ! $c->isDriver())),
            'trips_count' => $this->whenCounted('trips'),
        ];
    }
}
