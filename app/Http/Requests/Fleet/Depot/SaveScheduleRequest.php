<?php
namespace App\Http\Requests\Fleet\Depot;

use App\Models\Trip;
use App\Services\Fleet\ScheduleService;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The whole schedule form, for adding and editing. plan: week (all year), season (between two dates), dates (only then). */
class SaveScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "depot" middleware or the panel's roles decide access
    }

    public function rules(): array
    {
        return [
            'name'                   => ['nullable', 'string', 'max:60', 'not_regex:/[<>]/'],
            'service_type'           => ['required', Rule::in(Trip::SERVICE_TYPES)],
            'status'                 => ['sometimes', 'in:Active,Cancelled'],
            'bus_id'                 => ['sometimes', 'nullable', 'integer'],
            'trips'                  => ['required', 'array', 'min:1', 'max:' . ScheduleService::MAX_TRIPS],
            'trips.*.id'             => ['nullable', 'integer', 'distinct'],
            'trips.*.route_id'       => ['required', 'integer', Rule::exists('routes', 'id')->where('is_active', true)],
            'trips.*.departure_time' => ['required', 'date_format:H:i'],
            'trips.*.arrival_time'   => ['required', 'date_format:H:i', 'after:trips.*.departure_time'],
            'plan'                   => ['required', 'in:week,season,dates'],
            'days_of_week'           => ['exclude_if:plan,dates', 'required', 'array', 'size:7'],
            'days_of_week.*'         => ['exclude_if:plan,dates', 'required', 'boolean'],
            'season'                 => ['exclude_if:plan,week', 'required_if:plan,season', 'nullable', 'string', 'max:50', 'not_regex:/[<>]/'],
            'starts_on'              => ['exclude_unless:plan,season', 'required', 'date_format:Y-m-d'],
            'ends_on'                => ['exclude_unless:plan,season', 'required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'after_or_equal:today', 'before_or_equal:+2 years'],
            'dates'                  => ['exclude_unless:plan,dates', 'required', 'array', 'min:1', 'max:60'],
            'dates.*'                => ['date_format:Y-m-d', 'distinct', 'before_or_equal:+2 years'],
            'off_dates'              => ['exclude_if:plan,dates', 'nullable', 'array', 'max:60'],
            'off_dates.*'            => ['date_format:Y-m-d', 'distinct', 'before_or_equal:+2 years'],
        ];
    }

    public function messages(): array
    {
        return [
            'trips.required'               => 'Add at least one trip.',
            'trips.max'                    => 'One schedule can have at most ' . ScheduleService::MAX_TRIPS . ' trips.',
            'trips.*.departure_time.*'     => 'Check the start time of each trip.',
            'trips.*.arrival_time.*'       => 'Each trip must arrive later than it starts, before midnight.',
            'trips.*.route_id.*'           => 'Pick a route in use for each trip.',
            'season.required_if'           => 'Name the season, like Sabarimala.',
            'ends_on.after_or_equal'       => 'The last date must not be before the first date or today.',
            'dates.required'               => 'Pick at least one date.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            if ($this->input('plan') === 'dates') {
                if (max($this->input('dates')) < today()->toDateString()) {
                    $v->errors()->add('dates', 'Pick at least one date from today on.');
                }

                return;
            }
            $days = array_map('boolval', array_values($this->input('days_of_week')));
            if (! in_array(true, $days, true)) {
                $v->errors()->add('days_of_week', 'Pick at least one day it runs.');
            } elseif ($this->input('plan') === 'season') {
                $off = (array) $this->input('off_dates');
                foreach (CarbonPeriod::create($this->input('starts_on'), $this->input('ends_on')) as $date) {
                    if ($days[$date->dayOfWeek] && ! in_array($date->toDateString(), $off, true)) {
                        return;
                    }
                }
                $v->errors()->add('days_of_week', 'None of these days falls between the two dates.');
            }
        }];
    }
}
