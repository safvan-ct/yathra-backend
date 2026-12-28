<?php
namespace App\Http\Requests\Fleet\Depot;

use App\Services\Fleet\ScheduleService;
use Illuminate\Foundation\Http\FormRequest;

/** "First departure, takes, waits, how many trips": answered with a list of trips to check. */
class DraftTripsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'route_id' => 'required|integer',
            'first'    => 'required|date_format:H:i',
            'length'   => 'required|integer|min:1|max:1200',
            'wait'     => 'required|integer|min:0|max:600',
            'count'    => 'required|integer|min:1|max:' . ScheduleService::MAX_TRIPS,
        ];
    }

    public function messages(): array
    {
        return [
            'route_id.required' => 'Pick a route.',
            'first.required'    => 'Enter the first departure.',
            'length.required'   => 'Enter how many minutes one trip takes.',
        ];
    }
}
