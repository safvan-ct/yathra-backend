<?php
namespace App\Http\Requests\Fleet;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Yathra Fleet "Change PIN": the current PIN, a new 4–8 digit PIN typed twice, not an easy one. */
class ChangePinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum + the fleet ability decide access
    }

    public function rules(): array
    {
        return [
            'current_pin' => 'required|string|min:4|max:8|regex:/^\d+$/',
            'pin'         => ['required', 'string', 'min:4', 'max:8', 'regex:/^\d+$/', 'different:current_pin', $this->notEasy(...)],
            'confirm_pin' => 'required|string|same:pin',
        ];
    }

    public function messages(): array
    {
        return [
            'current_pin.required' => 'Enter your current PIN.',
            'pin.required'         => 'Enter a new PIN.',
            'pin.min'              => 'The new PIN must be at least 4 digits.',
            'pin.max'              => 'The new PIN must not be more than 8 digits.',
            'pin.regex'            => 'The new PIN can only have digits.',
            'pin.different'        => 'The new PIN must be different from the current one.',
            'confirm_pin.same'     => 'The two new PINs do not match.',
        ];
    }

    /** One digit repeated (1111) or a straight run (1234, 9876) is the first thing anyone tries. */
    protected function notEasy(string $attribute, mixed $value, Closure $fail): void
    {
        $pin = (string) $value;
        if ($pin === '' || ! ctype_digit($pin)) {
            return;
        }
        $up   = substr('01234567890123456789', 0, 20);
        $down = strrev($up);
        if (count(array_unique(str_split($pin))) === 1 || str_contains($up, $pin) || str_contains($down, $pin)) {
            $fail('Pick a PIN that is harder to guess (not 1111 or 1234).');
        }
    }
}
