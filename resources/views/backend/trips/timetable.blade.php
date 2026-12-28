@extends('layouts.backend')

@php
    use App\Support\TripTimetable;
    $canMove = $depots->isNotEmpty() && collect($trips)->contains(fn ($t) => ! $t['schedule']);
    $canChangeBus = $bus->operator?->type !== 'Government' && collect($trips)->contains(fn ($t) => ! $t['schedule']);
@endphp

@section('title', 'Trips · ' . $bus->bus_name)
@section('crumb_section', 'Transit data · Fleet')

@section('content')
    <x-admin.page-head icon="bus" :title="'Trips · ' . $bus->bus_name"
        :subtitle="$bus->bus_number . ($bus->operator ? ' · ' . $bus->operator->name : '') . ($bus->total_seats ? ' · ' . $bus->total_seats . ' seats' : '') . ($bus->is_active ? '' : ' · bus is inactive')">
        <a href="{{ route('backend.buses.index') }}" class="btn btn-light"><i class="ti ti-arrow-left me-1"></i>Buses</a>
        @if ($canMove)
            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#moveModal">
                <i class="ti ti-building-warehouse me-1"></i>Move to a depot
            </button>
        @endif
        @if ($canChangeBus)
            <button type="button" class="btn btn-outline-primary trip-change-bus">
                <i class="ti ti-switch-horizontal me-1"></i>Change bus…
            </button>
        @endif
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#repeatModal">
            <i class="ti ti-repeat me-1"></i>Repeat…
        </button>
        <button type="button" class="btn btn-primary trip-open"><i class="ti ti-plus me-1"></i>Add trip</button>
    </x-admin.page-head>

    {{-- Day filter --}}
    <div class="y-day-filter mb-3" role="group" aria-label="Show trips running on">
        <button type="button" class="btn btn-sm active" data-day="">All days</button>
        @foreach (TripTimetable::DAY_SHORT as $i => $day)
            <button type="button" class="btn btn-sm" data-day="{{ $i }}">{{ $day }}</button>
        @endforeach
    </div>

    <div id="tripList" data-url="{{ route('backend.trips.list', $bus->id) }}">
        @include('backend.trips.partials.list')
    </div>

    {{-- Side panel: add / edit / duplicate / return --}}
    <div class="offcanvas offcanvas-end y-trip-panel" tabindex="-1" id="tripPanel" aria-labelledby="tripPanelTitle">
        <div class="offcanvas-header border-bottom">
            <h5 class="offcanvas-title" id="tripPanelTitle">Trip</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body" id="tripPanelBody"></div>
    </div>

    @if ($canMove)
        @include('backend.trips.partials.move_modal')
    @endif

    @if ($bus->operator?->type !== 'Government')
        @include('backend.trips.partials.change_bus_modal')
    @endif

    {{-- Repeat: many trips at once --}}
    <div class="modal fade" id="repeatModal" tabindex="-1" aria-labelledby="repeatTitle" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="repeatForm" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="repeatTitle">Repeat a trip through the day</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="bus_id" value="{{ $bus->id }}">
                    <div class="mb-3">
                        <label for="repeat_route" class="form-label">Route</label>
                        <select class="form-select" name="route_id" id="repeat_route" required>
                            <option value="">Search by origin or destination…</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="repeat_first" class="form-label">First departure</label>
                            <input type="time" class="form-control repeat-input" name="first" id="repeat_first" value="06:00" required>
                        </div>
                        <div class="col-6">
                            <label for="repeat_until" class="form-label">Last departure by</label>
                            <input type="time" class="form-control repeat-input" name="until" id="repeat_until" value="20:00" required>
                        </div>
                        <div class="col-6">
                            <label for="repeat_every" class="form-label">Every</label>
                            <div class="input-group">
                                <input type="number" min="5" max="720" step="5" class="form-control repeat-input" name="every" id="repeat_every" value="60" required>
                                <span class="input-group-text">min</span>
                            </div>
                        </div>
                        <div class="col-6">
                            <label for="repeat_length" class="form-label">Each trip takes</label>
                            <div class="input-group">
                                <input type="number" min="1" max="1200" step="5" class="form-control repeat-input" name="length" id="repeat_length" value="45" required>
                                <span class="input-group-text">min</span>
                            </div>
                        </div>
                    </div>

                    <fieldset class="mb-3">
                        <legend class="form-label mb-1">Runs on</legend>
                        <div class="y-day-picker" role="group" aria-label="Days the trips run">
                            @foreach (TripTimetable::DAY_SHORT as $i => $day)
                                <input type="hidden" name="days_of_week[{{ $i }}]" value="0">
                                <input type="checkbox" class="btn-check" id="repeat_day_{{ $i }}" name="days_of_week[{{ $i }}]" value="1" autocomplete="off" checked>
                                <label class="btn btn-sm" for="repeat_day_{{ $i }}">{{ $day }}</label>
                            @endforeach
                        </div>
                    </fieldset>

                    <input type="hidden" name="status" value="Active">
                    <div class="y-repeat-preview" id="repeatPreview" aria-live="polite"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="repeatSave"><i class="ti ti-repeat me-1"></i><span>Create trips</span></button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const busId = {{ $bus->id }};
            const urls = {
                form: "{{ url('backend/trips/form') }}",
                toggle: "{{ url('backend/trips/toggle-status') }}",
                destroy: "{{ url('backend/trips') }}",
                repeat: "{{ route('backend.trips.repeat') }}",
                routeSearch: "{{ route('backend.transit-routes.search') }}",
            };
            const csrf = document.querySelector("meta[name='csrf-token']").content;
            const panel = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('tripPanel'));
            const $list = $('#tripList');
            let day = '';

            const toMin = (t) => { if (!t) return null; const [h, m] = t.split(':').map(Number); return h * 60 + m; };
            const hhmm = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
            const dur = (m) => { const h = Math.floor(m / 60), r = m % 60; return (h ? `${h} h ` : '') + (r || !h ? `${r} m` : ''); };
            const esc = (s) => $('<div>').text(s ?? '').html();

            // POST with Laravel's _method field for PUT / PATCH / DELETE.
            function ajax(url, method, data) {
                const isForm = data instanceof FormData;
                if (isForm) data.append('_method', method); else data = { ...data, _method: method };
                return $.ajax({
                    url, type: 'POST', data,
                    processData: !isForm,
                    contentType: isForm ? false : 'application/x-www-form-urlencoded; charset=UTF-8',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                });
            }
            const failMsg = (xhr) => {
                if (xhr.status === 422 && xhr.responseJSON?.errors) return Object.values(xhr.responseJSON.errors).map((m) => m[0]);
                return [xhr.responseJSON?.message || 'Something went wrong. Please try again.'];
            };

            // ---------- list: day filter, layovers, summary ----------
            function decorate() {
                const rows = $list.find('.y-trip');
                let prev = null, shown = 0, onRoad = 0, first = null, last = null;

                rows.each(function() {
                    const $r = $(this);
                    const runs = day === '' || String($r.data('days'))[day] === '1';
                    $r.toggleClass('d-none', !runs);
                    const $lay = $r.find('.y-layover').addClass('d-none').removeClass('is-warn').empty();
                    if (!runs) return;

                    shown++;
                    const dep = Number($r.data('dep')), arr = Number($r.data('arr'));
                    if ($r.data('status') !== 'Cancelled') onRoad += Math.max(0, arr - dep);
                    first = first ?? dep; last = dep;

                    if (prev) {
                        const gap = dep - prev.arr;
                        const elsewhere = prev.destination !== $r.data('origin');
                        let text = gap >= 0 ? `${dur(gap)} at ${esc(prev.destination)}` : `Overlaps the previous trip by ${dur(-gap)}`;
                        if (elsewhere) text += ` · <i class="ti ti-alert-triangle"></i> starts at ${esc($r.data('origin'))}, but the previous trip ended at ${esc(prev.destination)}`;
                        $lay.html(`<i class="ti ti-clock"></i> ${text}`).removeClass('d-none').toggleClass('is-warn', elsewhere || gap < 0);
                    }
                    prev = { arr, destination: $r.data('destination') };
                });

                $list.find('.y-daybar-block').each(function() {
                    $(this).toggleClass('is-off', day !== '' && String($(this).data('days'))[day] !== '1');
                });
                $('#noTripsForDay').toggleClass('d-none', shown > 0 || rows.length === 0);
                if (rows.length) {
                    $('#tripSummary').text(shown
                        ? `${shown} trip${shown > 1 ? 's' : ''} · ${dur(onRoad)} on the road · first ${hhmm(first)} · last ${hhmm(last)}`
                        : 'No trips on this day.');
                }
            }

            $('.y-day-filter').on('click', 'button', function() {
                day = String($(this).data('day'));
                $(this).addClass('active').siblings().removeClass('active');
                decorate();
            });

            function reloadList() {
                return $.get($list.data('url')).done((html) => { $list.html(html); decorate(); });
            }
            $(document).on('trips:changed', reloadList); // fired by the change-bus modal

            // ---------- side panel ----------
            function openPanel(params) {
                const qs = new URLSearchParams({ bus_id: busId, ...(params.copy ? { copy_of: params.copy, mode: params.mode } : {}) });
                $('#tripPanelTitle').text('Loading…');
                $('#tripPanelBody').html('<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>');
                panel.show();
                $('#tripPanelBody').load(`${urls.form}/${params.id || 0}?${qs}`, function(_, status) {
                    if (status === 'error') { $('#tripPanelBody').html('<p class="text-danger">Could not load the form.</p>'); return; }
                    const $f = $('#tripForm');
                    $('#tripPanelTitle').text($f.data('title'));
                    CRUD.initAjaxChoices(document.getElementById('trip_route'), urls.routeSearch, 'Search route…');
                    showDuration();
                });
            }

            $(document).on('click', '.trip-open', function() {
                openPanel({ id: $(this).data('id'), copy: $(this).data('copy'), mode: $(this).data('mode') });
            });

            function showDuration() {
                const d = toMin($('#trip_departure').val()), a = toMin($('#trip_arrival').val());
                $('#trip_duration').html(d !== null && a !== null
                    ? (a > d ? `<i class="ti ti-clock"></i> Takes ${dur(a - d)}` : '<span class="text-danger">Arrival must be after departure (same day).</span>')
                    : '&nbsp;');
            }

            // In duplicate / return mode keep the trip length when the departure moves.
            $(document).on('change input', '#trip_departure', function() {
                const $f = $('#tripForm'), keep = Number($f.data('duration'));
                const d = toMin(this.value);
                if (keep && d !== null && d + keep < 1440) $('#trip_arrival').val(hhmm(d + keep));
                showDuration();
            });
            $(document).on('change input', '#trip_arrival', showDuration);
            $(document).on('change input', '#trip_layover', function() {
                const $f = $('#tripForm'), src = toMin($f.data('source-arrival')), keep = Number($f.data('duration'));
                const d = src + Number(this.value || 0);
                if (src !== null && d + keep < 1440) {
                    $('#trip_departure').val(hhmm(d));
                    $('#trip_arrival').val(hhmm(d + keep));
                }
                showDuration();
            });
            $(document).on('click', '.trip-days-preset', function(e) {
                e.preventDefault();
                String($(this).data('days')).split('').forEach((v, i) => $(`#trip_day_${i}`).prop('checked', v === '1'));
            });

            $(document).on('submit', '#tripForm', function(e) {
                e.preventDefault();
                const $f = $(this);
                $f.find('[data-error]').text('');
                $('#tripSave').prop('disabled', true);

                ajax($f.data('url'), $f.data('method'), new FormData(this))
                    .done((res) => {
                        panel.hide();
                        toastr.success(res.message || 'Saved');
                        reloadList();
                    })
                    .fail((xhr) => {
                        if (xhr.status === 422 && xhr.responseJSON?.errors) {
                            $.each(xhr.responseJSON.errors, (key, msgs) => $f.find(`[data-error="${key.split('.')[0]}"]`).text(msgs[0]));
                        }
                        failMsg(xhr).forEach((m) => toastr.error(m));
                    })
                    .always(() => $('#tripSave').prop('disabled', false));
            });

            // ---------- toggle / delete ----------
            $list.on('click', '.trip-toggle', function() {
                ajax(`${urls.toggle}/${$(this).data('id')}`, 'PATCH', {})
                    .done((res) => { toastr.success(res.message); reloadList(); })
                    .fail((xhr) => failMsg(xhr).forEach((m) => toastr.error(m)));
            });

            $list.on('click', '.trip-delete', async function() {
                const id = $(this).data('id');
                const sure = await YDialog.confirm({
                    title: `Delete the ${$(this).data('label')} trip?`,
                    message: "It's removed from this bus's timetable. This can't be undone.",
                });
                if (!sure) return;
                ajax(`${urls.destroy}/${id}`, 'DELETE', {})
                    .done((res) => { toastr.success(res.message); reloadList(); })
                    .fail((xhr) => failMsg(xhr).forEach((m) => toastr.error(m)));
            });

            // ---------- repeat ----------
            CRUD.initAjaxChoices(document.getElementById('repeat_route'), urls.routeSearch, 'Search route…');

            function repeatTimes() {
                const first = toMin($('#repeat_first').val()), until = toMin($('#repeat_until').val());
                const every = Number($('#repeat_every').val()), len = Number($('#repeat_length').val());
                if (first === null || until === null || every < 5 || len < 1) return { times: [], error: 'Fill in the times.' };
                const times = [];
                for (let t = first; t <= until; t += every) {
                    if (t + len >= 1440) return { times, error: 'Trips must arrive before midnight.' };
                    times.push(t);
                }
                if (!times.length) return { times, error: 'The last departure must be after the first.' };
                if (times.length > 48) return { times, error: `That's ${times.length} trips; the limit is 48 at once.` };
                return { times, len };
            }

            function renderRepeat() {
                const { times, error, len } = repeatTimes();
                const $p = $('#repeatPreview');
                if (error) {
                    $p.html(`<span class="text-danger small">${error}</span>`);
                } else {
                    const shown = times.slice(0, 12).map((t) => `<span class="y-pill y-tone-brand">${hhmm(t)}–${hhmm(t + len)}</span>`).join(' ');
                    $p.html(`<div class="small mb-1">Creates <strong>${times.length}</strong> trip${times.length > 1 ? 's' : ''}:</div>${shown}${times.length > 12 ? ` <span class="y-muted small">+${times.length - 12} more</span>` : ''}`);
                }
                $('#repeatSave').prop('disabled', !!error).find('span').text(error ? 'Create trips' : `Create ${times.length} trips`);
            }
            $('#repeatForm').on('input change', '.repeat-input', renderRepeat);
            $('#repeatModal').on('show.bs.modal', renderRepeat);

            $('#repeatForm').on('submit', function(e) {
                e.preventDefault();
                if (!$('#repeat_route').val()) { toastr.error('Pick a route.'); return; }
                $('#repeatSave').prop('disabled', true);
                ajax(urls.repeat, 'POST', new FormData(this))
                    .done((res) => {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('repeatModal')).hide();
                        toastr.success(res.message);
                        reloadList();
                    })
                    .fail((xhr) => failMsg(xhr).forEach((m) => toastr.error(m)))
                    .always(() => renderRepeat());
            });

            decorate();
        });
    </script>
@endpush
