<?php
namespace App\Http\Requests\Fleet;

use App\Services\BusService;
use Illuminate\Foundation\Http\FormRequest;

class SaveBusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "fleet" middleware and operator-scoped services decide access
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'bus_name'    => [$required, 'string', 'max:100', 'not_regex:/[<>]/'],
            'bus_number'  => [$required, 'string', 'max:20', 'regex:' . BusService::INDIAN_BUS_NUMBER_REGEX],
            'category'    => [$required, 'in:Sleeper,Seater,AC,Ordinary'],
            'bus_color'   => ['sometimes', 'string', 'max:50', 'not_regex:/[<>]/'],
            'total_seats' => [$required, 'integer', 'min:1', 'max:100'],
        ];
    }
}
