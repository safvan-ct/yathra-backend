<?php
namespace App\Http\Requests\Fleet;

use App\Models\FleetDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Whose paper it is and its type are set once; an update changes the number and the date. */
class SaveDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        $details = [
            'number'     => ['nullable', 'string', 'max:60', 'not_regex:/[<>]/'],
            'expires_on' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
        ];
        if (! $this->isMethod('post')) {
            return $details;
        }

        return $details + [
            'bus_id'         => 'nullable|required_without:crew_member_id|prohibits:crew_member_id|integer',
            'crew_member_id' => 'nullable|integer',
            'type'           => ['required', Rule::in($this->filled('bus_id') ? FleetDocument::BUS_TYPES : FleetDocument::CREW_TYPES)],
        ];
    }
}
