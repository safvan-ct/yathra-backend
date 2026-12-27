<?php
namespace App\Http\Requests\Fleet;

use Illuminate\Foundation\Http\FormRequest;

class SaveTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'bus_id'         => [$required, 'integer'],
            'route_id'       => [$required, 'integer', 'exists:routes,id'],
            'departure_time' => [$required, 'date_format:H:i'],
            'arrival_time'   => [$required, 'date_format:H:i'],
            'days_of_week'   => [$required, 'array', 'size:7'],
            'days_of_week.*' => ['required', 'boolean'],
            'status'         => ['sometimes', 'in:Active,Cancelled,Delayed'],
        ];
    }
}
