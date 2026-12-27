<?php
namespace App\Http\Resources;

use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperatorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // "Show contact details in the app" (is_public): when off, app users get null phone/email/address.
        // Staff still see them. Also applies where buses and trips nest their operator.
        $showContact = $this->is_public || $request->user() instanceof Staff;

        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'type'      => $this->type,
            'phone'     => $showContact ? $this->phone : null,
            'email'     => $showContact ? $this->email : null,
            'address'   => $showContact ? $this->address : null,
            'is_public' => $this->is_public,
            'is_active' => $this->is_active,
            'buses'     => BusResource::collection($this->whenLoaded('buses')),
        ];
    }
}
