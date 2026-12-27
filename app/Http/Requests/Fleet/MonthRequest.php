<?php
namespace App\Http\Requests\Fleet;

use Illuminate\Foundation\Http\FormRequest;

/** ?month=YYYY-MM. No month means this month. */
class MonthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        return ['month' => 'sometimes|required|date_format:Y-m|after:2000-01'];
    }

    public function month(): string
    {
        return $this->input('month') ?? now()->format('Y-m');
    }
}
