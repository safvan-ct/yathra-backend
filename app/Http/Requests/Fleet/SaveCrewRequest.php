<?php
namespace App\Http\Requests\Fleet;

use App\Models\CrewMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCrewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name'      => [$required, 'string', 'max:100', 'not_regex:/[<>]/'],
            'phone'     => ['nullable', 'string', 'regex:/^[0-9]{10}$/'],
            'role'      => [$required, Rule::in(CrewMember::ROLES)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
