<?php
namespace App\Http\Requests\Fleet;

use App\Models\FleetEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST adds several amounts at once: { bus_id, date, note, items: [{ category, amount }] }. PUT changes one entry. */
class SaveEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        $category = ['required', Rule::in(array_keys(FleetEntry::CATEGORIES))];
        $amount   = 'required|numeric|decimal:0,2|gt:0|max:9999999';

        return [
            'bus_id' => 'present|nullable|integer',
            'date'   => 'required|date_format:Y-m-d|after:2000-01-01|before_or_equal:today',
            'note'   => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'],
        ] + ($this->isMethod('post')
            ? ['items' => 'required|array|min:1|max:10', 'items.*.category' => $category, 'items.*.amount' => $amount]
            : ['category' => $category, 'amount' => $amount]);
    }
}
