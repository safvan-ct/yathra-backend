<?php
namespace App\Http\Resources\Fleet;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'bus'         => $this->bus?->only(['id', 'bus_name', 'bus_number']),
            'date'        => $this->date->format('Y-m-d'),
            'work'        => $this->work,
            'cost'        => $this->cost,
            'note'        => $this->note,
            'next_due_on' => $this->next_due_on?->format('Y-m-d'),
        ];
    }
}
