{{-- Side-panel trip form (loaded into #tripPanel). Behaviour lives in trips/timetable.blade.php. --}}
@php
    use App\Support\TripTimetable;
    $titles = ['create' => 'Add trip', 'edit' => 'Edit trip', 'duplicate' => 'Duplicate trip', 'return' => 'Add return trip'];
    $routeLabel = $prefill['route']
        ? ($prefill['route']->origin->name ?? '?') . ' → ' . ($prefill['route']->destination->name ?? '?') . ' · ' . $prefill['route']->path_signature
        : null;
@endphp

<form id="tripForm" novalidate
    data-title="{{ $titles[$mode] }}"
    data-url="{{ $trip ? route('backend.trips.update', $trip->id) : route('backend.trips.store') }}"
    data-method="{{ $trip ? 'PUT' : 'POST' }}"
    data-mode="{{ $mode }}"
    data-duration="{{ $prefill['duration'] ?? '' }}"
    data-source-arrival="{{ $source ? substr($source->arrival_time, 0, 5) : '' }}">
    <input type="hidden" name="bus_id" value="{{ $busId }}">

    @if ($source)
        <div class="alert {{ $noReverse ? 'alert-warning' : 'alert-info' }} small py-2">
            <i class="ti {{ $mode === 'return' ? 'ti-arrow-back-up' : 'ti-copy' }} me-1"></i>
            {{ $mode === 'return' ? 'Return of' : 'Copy of' }}
            <strong>{{ substr($source->departure_time, 0, 5) }} {{ $source->route->origin->name ?? '?' }} → {{ $source->route->destination->name ?? '?' }}</strong>.
            @if ($noReverse)
                <div class="mt-1">There's no route from {{ $source->route->destination->name ?? '?' }} back to {{ $source->route->origin->name ?? '?' }} yet.
                    <a href="{{ route('backend.transit-routes.create') }}" target="_blank" rel="noopener">Create it</a> (tip: use
                    <em>Import stops</em> with <em>Reverse order</em>), or pick another route below.</div>
            @endif
        </div>
    @endif

    <div class="mb-3">
        <label for="trip_route" class="form-label">Route</label>
        <select class="form-select" name="route_id" id="trip_route" required>
            <option value="">Search by origin or destination…</option>
            @if ($prefill['route'])
                <option value="{{ $prefill['route']->id }}" selected>{{ $routeLabel }}</option>
            @endif
        </select>
        <div class="invalid-feedback d-block" data-error="route_id"></div>
    </div>

    @if ($mode === 'return')
        <div class="mb-3">
            <label for="trip_layover" class="form-label">Layover before leaving</label>
            <div class="input-group">
                <input type="number" min="0" max="600" step="5" class="form-control" id="trip_layover" value="{{ $prefill['layover'] }}">
                <span class="input-group-text">min after {{ $source ? substr($source->arrival_time, 0, 5) : '' }}</span>
            </div>
        </div>
    @endif

    <div class="row g-2 mb-1">
        <div class="col-6">
            <label for="trip_departure" class="form-label">Departure</label>
            <input type="time" class="form-control" name="departure_time" id="trip_departure" value="{{ $prefill['departure'] }}" required>
        </div>
        <div class="col-6">
            <label for="trip_arrival" class="form-label">Arrival</label>
            <input type="time" class="form-control" name="arrival_time" id="trip_arrival" value="{{ $prefill['arrival'] }}" required>
        </div>
    </div>
    <div class="form-text mb-3" id="trip_duration">&nbsp;</div>
    <div class="invalid-feedback d-block" data-error="departure_time"></div>
    <div class="invalid-feedback d-block" data-error="arrival_time"></div>

    <fieldset class="mb-3">
        <legend class="form-label mb-1">Runs on</legend>
        <div class="y-day-picker" role="group" aria-label="Days the trip runs">
            @foreach (TripTimetable::DAY_SHORT as $i => $day)
                <input type="hidden" name="days_of_week[{{ $i }}]" value="0">
                <input type="checkbox" class="btn-check trip-day" id="trip_day_{{ $i }}" name="days_of_week[{{ $i }}]" value="1"
                    autocomplete="off" @checked($prefill['days'][$i] ?? 1)>
                <label class="btn btn-sm" for="trip_day_{{ $i }}">{{ $day }}</label>
            @endforeach
        </div>
        <div class="small mt-2">
            <a href="#" class="trip-days-preset" data-days="1111111">Every day</a> ·
            <a href="#" class="trip-days-preset" data-days="0111111">Mon–Sat</a> ·
            <a href="#" class="trip-days-preset" data-days="0111110">Mon–Fri</a> ·
            <a href="#" class="trip-days-preset" data-days="1000001">Weekends</a>
        </div>
        <div class="invalid-feedback d-block" data-error="days_of_week"></div>
    </fieldset>

    <fieldset class="mb-3">
        <legend class="form-label mb-1">Status</legend>
        <div class="btn-group w-100" role="group" aria-label="Trip status">
            @foreach (['Active' => 'ti-circle-check', 'Delayed' => 'ti-alert-triangle', 'Cancelled' => 'ti-ban'] as $status => $icon)
                <input type="radio" class="btn-check" name="status" id="trip_status_{{ $status }}" value="{{ $status }}"
                    autocomplete="off" @checked($prefill['status'] === $status)>
                <label class="btn btn-outline-secondary btn-sm" for="trip_status_{{ $status }}"><i class="ti {{ $icon }} me-1"></i>{{ $status }}</label>
            @endforeach
        </div>
        <div class="form-text">Cancelled trips don't block the bus's time.</div>
    </fieldset>

    <div class="form-check form-switch mb-4">
        <input type="hidden" name="is_active" value="0">
        <input class="form-check-input" type="checkbox" role="switch" id="trip_active" name="is_active" value="1" @checked($prefill['is_active'])>
        <label class="form-check-label" for="trip_active">Show this trip in the app</label>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-grow-1" id="tripSave">
            <i class="ti ti-device-floppy me-1"></i>{{ $trip ? 'Save changes' : 'Add trip' }}
        </button>
        <button type="button" class="btn btn-light" data-bs-dismiss="offcanvas">Cancel</button>
    </div>
</form>
