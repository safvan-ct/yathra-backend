<?php

namespace App\Http\Requests;

use App\Models\Bus;
use App\Models\Operator;
use App\Models\RouteNode;
use App\Models\Station;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Services\BusService;
use App\Services\TransitRouteService;
use App\Services\TripService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * A user's suggestion of a NEW bus, stop, route, trip or route stop.
 *
 * Only `suggestable_type` and `proposed_data` are accepted: the type is always
 * `new_entry` and no existing record can be targeted (set in SuggestionService).
 * Each type has strict rules for exactly the fields its app form sends; any other
 * key in proposed_data is dropped by SuggestionService::ALLOWED_KEYS.
 */
class StoreSuggestionRequest extends FormRequest
{
    public const TYPES = ['Trip', 'Route', 'Station', 'Bus', 'Stop'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge([
            'suggestable_type' => ['required', 'string', Rule::in(self::TYPES)],
            'proposed_data' => ['required', 'array', 'max:20'],
        ], $this->rulesFor((string) $this->input('suggestable_type')));
    }

    protected function rulesFor(string $type): array
    {
        $data = $this->input('proposed_data');
        $data = is_array($data) ? $data : [];
        $int = fn (string $key) => is_scalar($data[$key] ?? null) ? (int) $data[$key] : 0;

        $activeStation = Rule::exists('stations', 'id')->where('is_active', true)->withoutTrashed();
        $activeRoute = Rule::exists('routes', 'id')->where('is_active', true)->withoutTrashed();

        return match ($type) {
            'Bus' => [
                'proposed_data.bus_name' => ['required', 'string', 'min:2', 'max:100', 'not_regex:/[<>]/'],
                'proposed_data.bus_number' => ['required', 'string', 'max:20', 'regex:'.BusService::INDIAN_BUS_NUMBER_REGEX],
                'proposed_data.bus_color' => ['required', 'string', Rule::in(['White', 'Blue', 'Red', 'Green'])],
                'proposed_data.bus_category' => ['required', 'string', Rule::in(['Sleeper', 'Seater', 'AC', 'Ordinary'])],
                'proposed_data.operator_type' => ['required', 'string', Rule::in(['Private', 'Government'])],
            ],
            'Station' => [
                'proposed_data.state_id' => ['required', 'integer', Rule::exists('states', 'id')->withoutTrashed()],
                'proposed_data.district_id' => ['required', 'integer', Rule::exists('districts', 'id')->where('state_id', $int('state_id'))->withoutTrashed()],
                'proposed_data.city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('district_id', $int('district_id'))->withoutTrashed()],
                'proposed_data.name' => ['required', 'string', 'min:2', 'max:100', 'not_regex:/[<>]/'],
                'proposed_data.local_name' => ['nullable', 'string', 'max:100', 'not_regex:/[<>]/'],
                'proposed_data.type' => ['required', 'string', Rule::in(['Hub', 'Stop', 'Terminal'])],
            ],
            'Route' => [
                'proposed_data.origin_id' => ['required', 'integer', $activeStation],
                'proposed_data.destination_id' => ['required', 'integer', 'different:proposed_data.origin_id', $activeStation],
                'proposed_data.path_signature' => ['required', 'string', 'min:2', 'max:100'],
                'proposed_data.distance' => ['required', 'numeric', 'gt:0', 'max:2000'],
            ],
            'Trip' => [
                'proposed_data.bus_id' => ['required', 'integer', Rule::exists('buses', 'id')->where('is_active', true)->withoutTrashed()],
                'proposed_data.route_id' => ['required', 'integer', $activeRoute],
                'proposed_data.departure_time' => ['required', 'string', 'date_format:H:i'],
                'proposed_data.arrival_time' => ['required', 'string', 'date_format:H:i', 'after:proposed_data.departure_time'],
                'proposed_data.days_of_week' => ['required', 'array', 'size:7'],
                'proposed_data.days_of_week.*' => ['required', Rule::in([0, 1, '0', '1'])],
            ],
            'Stop' => [
                'proposed_data.route_id' => ['required', 'integer', $activeRoute],
                'proposed_data.before_node_id' => ['required', 'integer', Rule::exists('route_nodes', 'id')->where('route_id', $int('route_id'))],
                'proposed_data.station_id' => ['required', 'integer', $activeStation],
                'proposed_data.distance_from_origin' => ['required', 'numeric', 'gt:0', 'max:2000'],
            ],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'proposed_data.bus_number.regex' => 'Enter a valid bus number, like KL 10 AB 1234.',
            'proposed_data.bus_name.not_regex' => 'The bus name can not contain < or >.',
            'proposed_data.name.not_regex' => 'The stop name can not contain < or >.',
            'proposed_data.local_name.not_regex' => 'The local name can not contain < or >.',
            'proposed_data.destination_id.different' => 'The start and end of a route must be different stops.',
            'proposed_data.arrival_time.after' => 'Arrival time must be after departure time.',
            'proposed_data.before_node_id.exists' => 'Choose a stop that is on this route.',
            'proposed_data.district_id.exists' => 'Choose a district in the selected state.',
            'proposed_data.city_id.exists' => 'Choose a city in the selected district.',
        ];
    }

    /** "Already exists" checks: run only once every field passed its rules. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $type = $this->input('suggestable_type');
            $data = $this->input('proposed_data');

            match ($type) {
                'Bus' => $this->checkBus($validator, $data),
                'Station' => $this->checkStation($validator, $data),
                'Route' => $this->checkRoute($validator, $data),
                'Trip' => $this->checkTrip($validator, $data),
                'Stop' => $this->checkStop($validator, $data),
                default => null,
            };
        });
    }

    protected function checkBus(Validator $validator, array $data): void
    {
        try {
            $code = app(BusService::class)->normalizeBusNumber($data['bus_number']);
        } catch (ValidationException) {
            $validator->errors()->add('proposed_data.bus_number', 'Enter a valid bus number, like KL 10 AB 1234.');

            return;
        }

        if (Bus::withTrashed()->where('bus_number_code', $code)->exists()) {
            $validator->errors()->add('proposed_data.bus_number', 'This bus is already in Yathra.');
        }

        if (! Operator::where('type', $data['operator_type'])->where('is_active', true)->exists()) {
            $validator->errors()->add('proposed_data.operator_type', 'This bus type cannot be added right now.');
        }
    }

    protected function checkStation(Validator $validator, array $data): void
    {
        $exists = Station::where('city_id', (int) $data['city_id'])
            ->whereNull('parent_id')
            ->where('name', ucwords(strtolower(trim($data['name']))))
            ->exists();

        if ($exists) {
            $validator->errors()->add('proposed_data.name', 'A stop with this name is already in this city.');
        }
    }

    protected function checkRoute(Validator $validator, array $data): void
    {
        $exists = TransitRoute::where('origin_id', (int) $data['origin_id'])
            ->where('destination_id', (int) $data['destination_id'])
            ->where('path_signature', app(TransitRouteService::class)->normalizeSignature($data['path_signature']))
            ->exists();

        if ($exists) {
            $validator->errors()->add('proposed_data', 'This route is already in Yathra.');
        }
    }

    protected function checkTrip(Validator $validator, array $data): void
    {
        $exists = Trip::where('bus_id', (int) $data['bus_id'])
            ->where('route_id', (int) $data['route_id'])
            ->where('departure_time', TripService::normalizeTime($data['departure_time']))
            ->exists();

        if ($exists) {
            $validator->errors()->add('proposed_data', 'This trip is already in Yathra.');
        }
    }

    protected function checkStop(Validator $validator, array $data): void
    {
        $exists = RouteNode::where('route_id', (int) $data['route_id'])
            ->where('station_id', (int) $data['station_id'])
            ->exists();

        if ($exists) {
            $validator->errors()->add('proposed_data.station_id', 'This stop is already on the route.');
        }
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('suggestable_type'))) {
            $this->merge(['suggestable_type' => ucfirst(strtolower(trim($this->input('suggestable_type'))))]);
        }

        $data = $this->input('proposed_data');
        if (! is_array($data)) {
            return;
        }

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = trim($value);
            }
        }

        if (isset($data['bus_number']) && is_string($data['bus_number'])) {
            $data['bus_number'] = strtoupper($data['bus_number']);
        }

        $this->merge(['proposed_data' => $data]);
    }
}
