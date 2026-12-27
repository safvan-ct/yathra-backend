<?php
namespace App\Http\Requests\Fleet;

use App\Models\TripSubstitution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSubstitutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        return [
            'trip_id'           => 'required|integer',
            'substitute_bus_id' => 'required|integer',
            'date'              => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+30 days',
            'reason'            => ['required', Rule::in(TripSubstitution::REASONS)],
        ];
    }
}
