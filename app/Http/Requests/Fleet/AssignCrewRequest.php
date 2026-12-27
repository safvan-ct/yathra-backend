<?php
namespace App\Http\Requests\Fleet;

use Illuminate\Foundation\Http\FormRequest;

class AssignCrewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        return [
            'driver_id' => 'present|nullable|integer',
            'staff_id'  => 'present|nullable|integer',
        ];
    }
}
