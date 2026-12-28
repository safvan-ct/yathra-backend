<?php
namespace App\Http\Requests\Fleet\Depot;

use App\Services\BusService;
use Illuminate\Foundation\Http\FormRequest;

/** The bus of a schedule on one date: one from the list (bus_id) or a typed number. */
class SetBusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "depot" middleware and depot-scoped services decide access
    }

    public function rules(): array
    {
        return [
            'date'         => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+30 days',
            'from_trip_id' => 'nullable|integer', // only this trip and the later ones
            'bus_id'       => 'required_without:bus_number|nullable|integer',
            'bus_number'   => ['required_without:bus_id', 'nullable', 'string', 'max:20', 'regex:' . BusService::INDIAN_BUS_NUMBER_REGEX],
        ];
    }

    public function messages(): array
    {
        return ['bus_number.regex' => 'Enter the number like KL 15 A 1234.'];
    }
}
