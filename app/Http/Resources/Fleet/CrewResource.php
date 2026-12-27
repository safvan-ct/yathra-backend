<?php
namespace App\Http\Resources\Fleet;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CrewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'phone'     => $this->phone,
            'role'      => $this->role,
            'is_active' => $this->is_active,
            'bus_id'    => $this->bus_id,
            'bus'       => $this->whenLoaded('bus', fn () => $this->bus?->only(['id', 'bus_name', 'bus_number'])),
        ];
    }
}
