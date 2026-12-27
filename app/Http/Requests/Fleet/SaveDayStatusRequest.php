<?php
namespace App\Http\Requests\Fleet;

use App\Models\TripDayStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDayStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        return [
            'date'          => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+30 days',
            'status'        => ['required', Rule::in([TripDayStatus::CANCELLED, TripDayStatus::LATE])],
            'delay_minutes' => ['exclude_unless:status,Late', 'required', 'integer', 'min:1', 'max:300'],
            'reason'        => ['nullable', 'string', 'max:100', 'not_regex:/[<>]/'],
        ];
    }
}
