<?php
namespace App\Http\Requests\Fleet;

use Illuminate\Foundation\Http\FormRequest;

/** The bus is set once; an update sends the other fields again. */
class SaveServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        return ($this->isMethod('post') ? ['bus_id' => 'required|integer'] : []) + [
            'date'        => 'required|date_format:Y-m-d|after:2000-01-01|before_or_equal:today',
            'work'        => ['required', 'string', 'max:150', 'not_regex:/[<>]/'],
            'cost'        => 'nullable|numeric|decimal:0,2|min:0|max:9999999',
            'note'        => ['nullable', 'string', 'max:255', 'not_regex:/[<>]/'],
            'next_due_on' => 'nullable|date_format:Y-m-d|after:date|before:2100-01-01',
        ];
    }
}
