@extends('layouts.backend')

@php
    use App\Models\Trip;
    use App\Support\TripTimetable;
    $back = route('backend.schedules.index', ['depot_id' => $depot->id]);
    $plan = $schedule['plan'] ?? 'week';
    $days = $schedule && array_filter($schedule['days_of_week']) ? $schedule['days_of_week'] : array_fill(0, 7, 1);
    // Anything but "every day, all year" is shown at once.
    $special = $schedule && ($plan !== 'week' || count(array_filter($days)) < 7 || $schedule['off_dates'] || $schedule['status'] === 'Cancelled');
@endphp

@section('title', $schedule ? 'Edit schedule' : 'Add schedule')
@section('crumb_section', 'Transit data · Depots')

@section('content')
    <x-admin.page-head icon="calendar-time" :title="$schedule ? 'Edit ' . $schedule['name'] : 'Add schedule'"
        :subtitle="$depot->name . ' depot · all trips one bus runs in a day'">
        <a href="{{ $back }}" class="btn btn-light"><i class="ti ti-arrow-left me-1"></i>Schedules</a>
    </x-admin.page-head>

    <form id="scheduleForm" novalidate>
        <div class="row g-3">
            <div class="col-lg-5 col-xl-4">
                <div class="card">
                    <div class="card-body">
                        <h2 class="y-section-title">Schedule</h2>
                        <p class="y-section-sub">These apply to all its trips.</p>

                        <div class="mb-3">
                            <label for="sc_service" class="form-label">Service type</label>
                            <select class="form-select" name="service_type" id="sc_service">
                                @foreach (Trip::SERVICE_TYPES as $type)
                                    <option @selected(($schedule['service_type'] ?? 'Ordinary') === $type)>{{ $type }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback d-block" data-error="service_type"></div>
                        </div>

                        <div class="mb-3">
                            <label for="sc_name" class="form-label">Name (optional)</label>
                            <input type="text" class="form-control" name="name" id="sc_name" maxlength="60" value="{{ $schedule['name'] ?? '' }}" placeholder="MKD–TVK 1">
                            <div class="form-text">Left empty, it is named after the route.</div>
                            <div class="invalid-feedback d-block" data-error="name"></div>
                        </div>

                        <div class="mb-3">
                            <label for="sc_bus" class="form-label">Usual bus (optional)</label>
                            <select class="form-select" name="bus_id" id="sc_bus">
                                <option value="">No usual bus</option>
                                @foreach ($buses as $bus)
                                    <option value="{{ $bus->id }}" @selected(($schedule['bus']['id'] ?? null) === $bus->id)>{{ $bus->bus_number }} · {{ $bus->bus_name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Only when the same bus runs it every day. Otherwise depot staff set it each day.</div>
                            <div class="invalid-feedback d-block" data-error="bus_id"></div>
                        </div>

                        <button type="button" class="btn btn-light w-100 {{ $special ? 'd-none' : '' }}" id="moreOptions">
                            Runs every day · Change
                        </button>

                        <div id="options" class="{{ $special ? '' : 'd-none' }}">
                            <div class="mb-3">
                                <label for="sc_plan" class="form-label">When does it run?</label>
                                <select class="form-select" name="plan" id="sc_plan">
                                    @foreach (['week' => 'Every week, all year', 'season' => 'In a season (from – to)', 'dates' => 'Only on picked dates'] as $value => $label)
                                        <option value="{{ $value }}" @selected($plan === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3" data-plan="season dates">
                                <label for="sc_season" class="form-label">Season name</label>
                                <input type="text" class="form-control" id="sc_season" maxlength="50" value="{{ $schedule['season'] ?? '' }}" placeholder="Sabarimala">
                                <div class="invalid-feedback d-block" data-error="season"></div>
                            </div>
                            <div class="row g-2 mb-3" data-plan="season">
                                <div class="col-6">
                                    <label for="sc_from" class="form-label">From</label>
                                    <input type="date" class="form-control" id="sc_from" value="{{ $schedule['starts_on'] ?? '' }}">
                                </div>
                                <div class="col-6">
                                    <label for="sc_to" class="form-label">To</label>
                                    <input type="date" class="form-control" id="sc_to" value="{{ $schedule['ends_on'] ?? '' }}">
                                </div>
                                <div class="invalid-feedback d-block" data-error="starts_on"></div>
                                <div class="invalid-feedback d-block" data-error="ends_on"></div>
                            </div>
                            <fieldset class="mb-3" data-plan="week season">
                                <legend class="form-label mb-1">Days</legend>
                                <div class="y-day-picker">
                                    @foreach (TripTimetable::DAY_SHORT as $i => $day)
                                        <input type="checkbox" class="btn-check sc-day" id="sc_day_{{ $i }}" autocomplete="off" @checked($days[$i])>
                                        <label class="btn btn-sm" for="sc_day_{{ $i }}">{{ $day }}</label>
                                    @endforeach
                                </div>
                                <div class="invalid-feedback d-block" data-error="days_of_week"></div>
                            </fieldset>
                            @foreach (['dates' => ['dates', 'Runs on these dates'], 'off_dates' => ['week season', 'Does not run on (optional)']] as $field => [$plans, $label])
                                <div class="mb-3" data-plan="{{ $plans }}">
                                    <label for="sc_add_{{ $field }}" class="form-label">{{ $label }}</label>
                                    <div class="input-group">
                                        <input type="date" class="form-control" id="sc_add_{{ $field }}">
                                        <button type="button" class="btn btn-outline-primary date-add" data-field="{{ $field }}">Add date</button>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2 mt-2" id="sc_list_{{ $field }}"></div>
                                    <div class="invalid-feedback d-block" data-error="{{ $field }}"></div>
                                </div>
                            @endforeach
                            @if ($schedule)
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="sc_stopped" @checked($schedule['status'] === 'Cancelled')>
                                    <label class="form-check-label" for="sc_stopped">Stopped: hide all its trips for now</label>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7 col-xl-8">
                <div class="card">
                    <div class="card-body">
                        <h2 class="y-section-title">Trips <span class="y-pill y-tone-brand ms-1" id="tripCount">0</span></h2>
                        <p class="y-section-sub">Enter the first trip and how many there are. The way back is filled in for you.</p>

                        <div class="y-form-panel mb-3">
                            <div class="mb-2">
                                <label for="add_route" class="form-label">Route of the first trip</label>
                                <select class="form-select" id="add_route"><option value="">Search by origin or destination…</option></select>
                                <div class="invalid-feedback d-block" data-error="route_id"></div>
                            </div>
                            <div class="row g-2 align-items-end">
                                <div class="col-6 col-md-3">
                                    <label for="add_first" class="form-label">First departure</label>
                                    <input type="time" class="form-control" id="add_first" value="06:00">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="add_length" class="form-label">Trip takes (min)</label>
                                    <input type="number" class="form-control" id="add_length" min="1" max="1200" inputmode="numeric">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="add_wait" class="form-label">Waits (min)</label>
                                    <input type="number" class="form-control" id="add_wait" min="0" max="600" value="10" inputmode="numeric">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="add_count" class="form-label">Number of trips</label>
                                    <input type="number" class="form-control" id="add_count" min="1" max="40" value="10" inputmode="numeric">
                                </div>
                            </div>
                            @foreach (['first', 'length', 'wait', 'count'] as $field)
                                <div class="invalid-feedback d-block" data-error="{{ $field }}"></div>
                            @endforeach
                            <button type="button" class="btn btn-outline-primary mt-3" id="addTrips"><i class="ti ti-plus me-1"></i>Add trips to the list</button>
                        </div>

                        <div class="invalid-feedback d-block mb-2" data-error="trips"></div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Starts</th><th>Arrives</th><th>Route</th><th></th></tr></thead>
                                <tbody id="tripRows"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="y-form-actions">
            <button type="submit" class="btn btn-primary" id="saveSchedule"><i class="ti ti-device-floppy me-1"></i>Save schedule</button>
            <a href="{{ $back }}" class="btn btn-light">Cancel</a>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        $(function() {
            const urls = {
                save: @json($schedule ? route('backend.schedules.update', $schedule['id']) : route('backend.schedules.store')),
                draft: @json(route('backend.schedules.draft')),
            };
            const method = @json($schedule ? 'PUT' : 'POST');
            const headers = { 'X-CSRF-TOKEN': document.querySelector("meta[name='csrf-token']").content, Accept: 'application/json' };
            const esc = (s) => $('<div>').text(s ?? '').html();
            let trips = @json($schedule['trips'] ?? []);
            const dates = { dates: @json($schedule['dates'] ?? []), off_dates: @json($schedule['off_dates'] ?? []) };

            CRUD.initAjaxChoices(document.getElementById('add_route'), @json(route('backend.transit-routes.search')), 'Search route…');
            CRUD.initAjaxChoices(document.getElementById('sc_bus'), @json(route('backend.buses.search', ['operator_id' => $depot->operator_id])), 'Search bus number…');

            function showErrors(xhr) {
                const errors = xhr.responseJSON?.errors || {};
                $('[data-error]').text('');
                let shown = 0;
                Object.entries(errors).forEach(([field, messages]) => {
                    const $box = $(`[data-error="${field.split('.')[0]}"]`);
                    if ($box.length) { $box.text(messages[0]); shown++; }
                    if (['plan', 'season', 'starts_on', 'ends_on', 'days_of_week', 'dates', 'off_dates'].includes(field.split('.')[0])) openOptions();
                });
                const $first = $('[data-error]').filter((_, e) => e.textContent).first();
                if (shown) $first[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
                else toastr.error(xhr.responseJSON?.message || 'Something went wrong. Please try again.');
            }

            // ---------- trips ----------
            const toMin = (t) => Number(t.slice(0, 2)) * 60 + Number(t.slice(3));
            const toTime = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;

            function renderTrips() {
                trips.sort((a, b) => a.departure_time.localeCompare(b.departure_time));
                $('#tripCount').text(trips.length);
                $('#tripRows').html(trips.map((t, i) => {
                    const early = i > 0 && t.departure_time < trips[i - 1].arrival_time;
                    return `<tr data-i="${i}">
                        <td><input type="time" class="form-control form-control-sm trip-time ${early ? 'is-invalid' : ''}" data-key="departure_time" value="${t.departure_time}" aria-label="Start time of trip ${i + 1}"></td>
                        <td><input type="time" class="form-control form-control-sm trip-time ${t.arrival_time <= t.departure_time ? 'is-invalid' : ''}" data-key="arrival_time" value="${t.arrival_time}" aria-label="Arrival time of trip ${i + 1}"></td>
                        <td>${esc(t.origin)} → ${esc(t.destination)}${early ? '<div class="text-danger small">The bus has not arrived yet</div>' : ''}</td>
                        <td class="text-end"><button type="button" class="btn btn-sm btn-light-danger trip-remove" aria-label="Remove trip ${i + 1}"><i class="ti ti-x"></i></button></td>
                    </tr>`;
                }).join('') || '<tr><td colspan="4" class="text-center y-muted py-4">No trips yet</td></tr>');
            }

            // Sorted again only when the field is left, so a row does not jump while typing.
            $('#tripRows').on('change', '.trip-time', function() {
                if (!this.value) { renderTrips(); return; }
                trips[$(this).closest('tr').data('i')][this.dataset.key] = this.value;
                renderTrips();
            }).on('click', '.trip-remove', function() {
                trips.splice($(this).closest('tr').data('i'), 1);
                renderTrips();
            });

            $('#addTrips').on('click', function() {
                const $btn = $(this).prop('disabled', true);
                const wait = $('#add_wait').val();
                $.ajax({ url: urls.draft, headers, data: { route_id: $('#add_route').val(), first: $('#add_first').val(), length: $('#add_length').val(), wait, count: $('#add_count').val() } })
                    .done((rows) => {
                        $('[data-error]').text('');
                        trips.push(...rows);
                        renderTrips();
                        // Ready for one more trip on another route
                        const last = toMin(trips[trips.length - 1].arrival_time) + Number(wait);
                        if (last < 24 * 60) $('#add_first').val(toTime(last));
                        $('#add_count').val(1);
                    })
                    .fail(showErrors)
                    .always(() => $btn.prop('disabled', false));
            });

            // ---------- when it runs ----------
            function openOptions() {
                $('#moreOptions').addClass('d-none');
                $('#options').removeClass('d-none');
            }
            const showPlan = () => $('#options [data-plan]').each(function() {
                $(this).toggleClass('d-none', !this.dataset.plan.split(' ').includes($('#sc_plan').val()));
            });
            const renderDates = (field) => $(`#sc_list_${field}`).html(dates[field].map((d) =>
                `<button type="button" class="y-pill y-tone-brand border-0 date-remove" data-field="${field}" data-date="${d}" title="Remove">${d.split('-').reverse().join('-')} <i class="ti ti-x"></i></button>`).join(''));

            $('#moreOptions').on('click', openOptions);
            $('#sc_plan').on('change', showPlan);
            $('.date-add').on('click', function() {
                const field = this.dataset.field, $input = $(`#sc_add_${field}`), date = $input.val();
                if (!date || dates[field].includes(date)) return;
                dates[field] = [...dates[field], date].sort();
                $input.val('');
                renderDates(field);
            });
            $(document).on('click', '.date-remove', function() {
                const { field, date } = this.dataset;
                dates[field] = dates[field].filter((d) => d !== date);
                renderDates(field);
            });

            // ---------- save ----------
            $('#scheduleForm').on('submit', function(e) {
                e.preventDefault();
                const plan = $('#sc_plan').val();
                const body = {
                    depot_id: {{ $depot->id }}, name: $('#sc_name').val(), service_type: $('#sc_service').val(), bus_id: $('#sc_bus').val() || null,
                    status: $('#sc_stopped').is(':checked') ? 'Cancelled' : 'Active', plan,
                    trips: trips.map(({ id, route_id, departure_time, arrival_time }) => ({ id: id ?? null, route_id, departure_time, arrival_time })),
                    ...(plan !== 'week' && { season: $('#sc_season').val() }),
                    ...(plan === 'season' && { starts_on: $('#sc_from').val(), ends_on: $('#sc_to').val() }),
                    ...(plan === 'dates' ? { dates: dates.dates } : { days_of_week: $('.sc-day').map((_, el) => Number(el.checked)).get(), off_dates: dates.off_dates }),
                };
                const $btn = $('#saveSchedule').prop('disabled', true);
                $.ajax({ url: urls.save, method, headers, contentType: 'application/json', data: JSON.stringify(body) })
                    .done((res) => { location.href = res.redirect; })
                    .fail((xhr) => { showErrors(xhr); $btn.prop('disabled', false); });
            });

            renderTrips();
            showPlan();
            Object.keys(dates).forEach(renderDates);
        });
    </script>
@endpush
