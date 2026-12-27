<?php
namespace App\Http\Resources\Fleet;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'bus'          => $this->bus?->only(['id', 'bus_name', 'bus_number']), // null = whole business
            'date'         => $this->date->format('Y-m-d'),
            'type'         => $this->type,
            'category'     => $this->category,
            'amount'       => $this->amount,
            'note'         => $this->note,
            'from_service' => $this->bus_service_id !== null, // changed in the service log only
        ];
    }
}
