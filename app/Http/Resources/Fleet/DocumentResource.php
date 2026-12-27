<?php
namespace App\Http\Resources\Fleet;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'type'           => $this->type,
            'number'         => $this->number,
            'expires_on'     => $this->expires_on->format('Y-m-d'),
            'days_left'      => $this->daysLeft(),
            'state'          => $this->state(),
            'bus_id'         => $this->bus_id,
            'crew_member_id' => $this->crew_member_id,
            'owner'          => $this->bus?->bus_number ?? $this->crewMember?->name,
        ];
    }
}
