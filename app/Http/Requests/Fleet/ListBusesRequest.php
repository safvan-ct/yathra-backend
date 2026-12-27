<?php
namespace App\Http\Requests\Fleet;

use Illuminate\Foundation\Http\FormRequest;

/** ?search=, and ?free_for_trip=ID&date=YYYY-MM-DD for the buses that could run that trip on that date. */
class ListBusesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        return [
            'search'        => 'nullable|string|max:100',
            'free_for_trip' => 'sometimes|required|integer',
            'date'          => 'required_with:free_for_trip|date_format:Y-m-d|after_or_equal:today|before_or_equal:+30 days',
        ];
    }
}
