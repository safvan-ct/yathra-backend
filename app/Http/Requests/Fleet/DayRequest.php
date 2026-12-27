<?php
namespace App\Http\Requests\Fleet;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

/** ?date=YYYY-MM-DD, today up to 30 days ahead. No date means today. */
class DayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        return ['date' => 'sometimes|required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+30 days'];
    }

    public function day(): Carbon
    {
        return $this->filled('date') ? Carbon::createFromFormat('Y-m-d', $this->input('date'))->startOfDay() : today();
    }
}
