@extends('layouts.backend')

@php
    $isEdit = (bool) $route;
    $pageTitle = $isEdit ? 'Edit route' : 'Add route';
    $stationLabel = fn ($s) => $s->name . ($s->city?->name ? ' (' . $s->city->name . ')' : '');
@endphp

@section('title', $pageTitle)
@section('crumb_section', 'Transit data · Transit routes')

@section('content')
    <x-admin.page-head icon="route" :title="$isEdit ? 'Edit route: ' . ($route->origin->name ?? '?') . ' → ' . ($route->destination->name ?? '?') : 'Add route'"
        subtitle="Pick where the route starts and ends, then list every stop in order with its distance from the start.">
        <a href="{{ route('backend.transit-routes.index') }}" class="btn btn-light">
            <i class="ti ti-arrow-left me-1"></i>All routes
        </a>
    </x-admin.page-head>

    <form id="routeForm" novalidate
        data-url="{{ $isEdit ? route('backend.transit-routes.update', $route->id) : route('backend.transit-routes.store') }}"
        data-method="{{ $isEdit ? 'PUT' : 'POST' }}">

        <div class="row g-3">
            {{-- Route details --}}
            <div class="col-xl-4 col-lg-5">
                <div class="card h-100">
                    <div class="card-body">
                        <h2 class="y-section-title">Route details</h2>
                        <p class="y-section-sub">Start, end and how this route differs from others between the same places.</p>

                        <div class="mb-3">
                            <label for="origin_id" class="form-label">Origin station</label>
                            <select class="form-select route-station" name="origin_id" id="origin_id" required>
                                <option value="">Search station…</option>
                                @if ($isEdit && $route->origin)
                                    <option value="{{ $route->origin->id }}" selected>{{ $stationLabel($route->origin) }}</option>
                                @endif
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="destination_id" class="form-label">Destination station</label>
                            <select class="form-select route-station" name="destination_id" id="destination_id" required>
                                <option value="">Search station…</option>
                                @if ($isEdit && $route->destination)
                                    <option value="{{ $route->destination->id }}" selected>{{ $stationLabel($route->destination) }}</option>
                                @endif
                            </select>
                        </div>

                        <div class="row g-3">
                            <div class="col-sm-7">
                                <label for="variant" class="form-label">Variant</label>
                                <input type="text" class="form-control" name="variant" id="variant" maxlength="50"
                                    value="{{ $isEdit ? $route->path_signature : 'DIRECT' }}" placeholder="e.g. VIA ALUVA" required>
                                <div class="form-text">Via town or code. Use DIRECT if there's only one way.</div>
                            </div>
                            <div class="col-sm-5">
                                <label for="distance" class="form-label">Total distance</label>
                                <div class="input-group">
                                    <input type="number" step="0.01" min="0" class="form-control" name="distance" id="distance"
                                        value="{{ $isEdit ? $route->distance : '0' }}" required>
                                    <span class="input-group-text">km</span>
                                </div>
                                <div class="form-text"><a href="#" id="useLastStopDistance">Use last stop's distance</a></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Stops --}}
            <div class="col-xl-8 col-lg-7">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <h2 class="y-section-title mb-0 text-nowrap">Stops <span class="y-pill y-tone-brand ms-1" id="stopCount">0</span></h2>
                            <div class="d-flex flex-nowrap gap-2">
                                <button type="button" class="btn btn-light btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#importStopsModal">
                                    <i class="ti ti-file-import me-1"></i>Import stops
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm text-nowrap" id="addStopBtn">
                                    <i class="ti ti-plus me-1"></i>Add stop
                                </button>
                            </div>
                        </div>
                        <p class="y-section-sub mb-2">
                            In travel order. The first stop must be the origin and the last the destination.
                            Drag <i class="ti ti-grip-vertical" aria-hidden="true"></i> to reorder.
                        </p>

                        <div class="table-responsive y-stops">
                            <table class="table align-middle mb-0" id="stopsTable">
                                <thead>
                                    <tr>
                                        <th style="width: 72px;">#</th>
                                        <th>Station</th>
                                        <th style="width: 170px;">From start</th>
                                        <th style="width: 90px;" class="text-center">Active</th>
                                        <th style="width: 56px;"><span class="visually-hidden">Remove</span></th>
                                    </tr>
                                </thead>
                                <tbody id="stopsBody">
                                    @if ($isEdit)
                                        @foreach ($route->nodes->sortBy('stop_sequence')->values() as $index => $node)
                                            <tr class="stop-row">
                                                <td>
                                                    <span class="y-drag" title="Drag to reorder"><i class="ti ti-grip-vertical"></i></span>
                                                    <span class="seq-text">{{ $node->stop_sequence }}</span>
                                                    <input type="hidden" name="nodes[{{ $index }}][stop_sequence]" class="seq-input" value="{{ $node->stop_sequence }}">
                                                    <input type="hidden" name="nodes[{{ $index }}][id]" value="{{ $node->id }}">
                                                </td>
                                                <td>
                                                    <select class="form-select station-select" name="nodes[{{ $index }}][station_id]" required>
                                                        <option value="">Search station…</option>
                                                        @if ($node->station)
                                                            <option value="{{ $node->station->id }}" selected>{{ $stationLabel($node->station) }}</option>
                                                        @endif
                                                    </select>
                                                </td>
                                                <td>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" step="0.01" min="0" class="form-control stop-distance"
                                                            name="nodes[{{ $index }}][distance_from_origin]" value="{{ $node->distance_from_origin }}" required>
                                                        <span class="input-group-text">km</span>
                                                    </div>
                                                </td>
                                                <td class="text-center">
                                                    <input type="hidden" name="nodes[{{ $index }}][is_active]" value="0">
                                                    <div class="form-check form-switch d-inline-block m-0">
                                                        <input class="form-check-input" type="checkbox" name="nodes[{{ $index }}][is_active]" value="1"
                                                            aria-label="Stop active" @checked($node->is_active)>
                                                    </div>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-light-danger remove-stop-btn" title="Remove stop" aria-label="Remove stop">
                                                        <i class="ti ti-trash"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        @endforeach
                                    @endif
                                </tbody>
                            </table>
                        </div>

                        <div class="text-center y-muted py-4 {{ $isEdit && $route->nodes->count() ? 'd-none' : '' }}" id="noStops">
                            <i class="ti ti-map-pin-off fs-3 d-block mb-1" aria-hidden="true"></i>
                            No stops yet. Add at least two: the origin and the destination.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Sticky save bar --}}
        <div class="y-form-actions">
            <span class="y-muted small d-none d-sm-inline"><i class="ti ti-info-circle me-1"></i>Changes are saved only when you press Save.</span>
            <div class="ms-auto d-flex gap-2">
                <a href="{{ route('backend.transit-routes.index') }}" class="btn btn-light">Cancel</a>
                <button type="submit" class="btn btn-primary" id="saveRouteBtn">
                    <i class="ti ti-device-floppy me-1"></i>{{ $isEdit ? 'Save changes' : 'Create route' }}
                </button>
            </div>
        </div>
    </form>

    {{-- New stop row template --}}
    <template id="stopRowTemplate">
        <tr class="stop-row">
            <td>
                <span class="y-drag" title="Drag to reorder"><i class="ti ti-grip-vertical"></i></span>
                <span class="seq-text"></span>
                <input type="hidden" name="nodes[__i__][stop_sequence]" class="seq-input">
            </td>
            <td>
                <select class="form-select station-select" name="nodes[__i__][station_id]" required>
                    <option value="">Search station…</option>
                </select>
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <input type="number" step="0.01" min="0" class="form-control stop-distance" name="nodes[__i__][distance_from_origin]" value="0" required>
                    <span class="input-group-text">km</span>
                </div>
            </td>
            <td class="text-center">
                <input type="hidden" name="nodes[__i__][is_active]" value="0">
                <div class="form-check form-switch d-inline-block m-0">
                    <input class="form-check-input" type="checkbox" name="nodes[__i__][is_active]" value="1" aria-label="Stop active" checked>
                </div>
            </td>
            <td>
                <button type="button" class="btn btn-sm btn-light-danger remove-stop-btn" title="Remove stop" aria-label="Remove stop">
                    <i class="ti ti-trash"></i>
                </button>
            </td>
        </tr>
    </template>

    {{-- Import stops from another route --}}
    <div class="modal fade" id="importStopsModal" tabindex="-1" aria-labelledby="importStopsTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="importStopsTitle">Import stops from another route</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label for="importRoute" class="form-label">Route to copy from</label>
                    <select id="importRoute" class="form-select">
                        <option value="">Type 2+ letters of the origin or destination…</option>
                    </select>

                    <div id="importOptions" class="d-none mt-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="importReverse">
                                <label class="form-check-label" for="importReverse">Reverse order (return direction)</label>
                            </div>
                            <div class="small">
                                <a href="#" id="importAll">Select all</a> · <a href="#" id="importNone">None</a>
                            </div>
                        </div>

                        <div class="y-import-list border rounded-3" id="importList" role="group" aria-label="Stops to import"></div>
                        <div class="form-text">Untick stops you don't need. Distances are recalculated so the first imported stop starts at 0 km.</div>

                        <fieldset class="mt-3">
                            <legend class="form-label mb-1">How to add them</legend>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="importMode" id="importReplace" value="replace" checked>
                                <label class="form-check-label" for="importReplace">Replace the current stops</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="importMode" id="importAppend" value="append">
                                <label class="form-check-label" for="importAppend">Add after the current stops <span class="y-muted">(distances continue from the last stop)</span></label>
                            </div>
                        </fieldset>
                    </div>
                    <div id="importEmpty" class="y-muted small mt-3 d-none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="importConfirm" disabled>
                        <i class="ti ti-file-import me-1"></i><span>Import</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const searchUrl = "{{ route('backend.stations.search') }}";
            const $body = $('#stopsBody');
            let stopIndex = $body.find('.stop-row').length;

            const initStation = (el) => CRUD.initAjaxChoices(el, searchUrl, 'Search station…');
            const originChoice = initStation(document.getElementById('origin_id'));
            const destinationChoice = initStation(document.getElementById('destination_id'));
            document.querySelectorAll('#stopsBody .station-select').forEach(initStation);

            const esc = (s) => $('<div>').text(s).html();

            // Append one stop row; station may be preselected ({id, label}).
            function addStopRow(stop = {}) {
                const html = document.getElementById('stopRowTemplate').innerHTML.replaceAll('__i__', stopIndex++);
                const $row = $(html).appendTo($body);
                const select = $row.find('.station-select')[0];
                if (stop.station_id) {
                    $(select).append(`<option value="${Number(stop.station_id)}" selected>${esc(stop.label)}</option>`);
                }
                if (stop.distance !== undefined) $row.find('.stop-distance').val(stop.distance);
                if (stop.is_active === false) $row.find('.form-check-input').prop('checked', false);
                initStation(select);
                return $row;
            }

            const setStation = (choice, stop) => {
                if (!choice || !stop) return;
                choice.setChoices([{ value: String(stop.station_id), label: stop.label, selected: true }], 'value', 'label', true);
            };

            // ---------- Import stops from another route ----------
            const $modal = $('#importStopsModal');
            let importStops = [];

            const routeChoice = CRUD.initAjaxChoices(
                document.getElementById('importRoute'),
                "{{ $isEdit ? route('backend.transit-routes.search', ['exclude' => $route->id]) : route('backend.transit-routes.search') }}",
                'Search route…'
            );

            const round2 = (n) => Math.round(n * 100) / 100;
            const currentRows = () => $body.find('.stop-row').filter((_, r) => $(r).find('.station-select').val());

            // Stops in the chosen order with distances measured from the first selected stop.
            function plannedStops() {
                let list = importStops.map((s, i) => ({ ...s, i }));
                if ($('#importReverse').is(':checked')) {
                    const max = Math.max(...list.map((s) => s.distance));
                    list = list.reverse().map((s) => ({ ...s, distance: round2(max - s.distance) }));
                }
                const picked = list.filter((s) => $(`#imp_${s.i}`).is(':checked'));
                if (!picked.length) return [];
                const base = picked[0].distance;
                let offset = 0;
                let out = picked.map((s) => ({ ...s, distance: round2(s.distance - base) }));

                if ($('input[name=importMode]:checked').val() === 'append') {
                    const rows = currentRows();
                    if (rows.length) {
                        offset = parseFloat(rows.last().find('.stop-distance').val()) || 0;
                        // Don't repeat the joining station (current last stop = first imported stop).
                        if (String(rows.last().find('.station-select').val()) === String(out[0].station_id)) out.shift();
                    }
                }
                return out.map((s) => ({ ...s, distance: round2(s.distance + offset) }));
            }

            function renderImportList() {
                const reversed = $('#importReverse').is(':checked');
                const checked = {};
                $('#importList input').each(function() { checked[this.id] = this.checked; });
                const order = reversed ? [...importStops.keys()].reverse() : [...importStops.keys()];
                const max = Math.max(...importStops.map((s) => s.distance));

                $('#importList').html(order.map((i) => {
                    const s = importStops[i];
                    const d = reversed ? round2(max - s.distance) : s.distance;
                    const id = `imp_${i}`;
                    const on = checked[id] === undefined ? true : checked[id];
                    return `<label class="y-import-item" for="${id}">
                        <input class="form-check-input mt-0" type="checkbox" id="${id}" ${on ? 'checked' : ''}>
                        <span class="flex-grow-1">${esc(s.label)}${s.is_active ? '' : ' <span class="y-pill y-tone-bad ms-1"><i class="ti ti-circle-x"></i>Inactive</span>'}</span>
                        <span class="y-muted small text-nowrap">${d} km</span>
                    </label>`;
                }).join(''));
                updateImportButton();
            }

            function updateImportButton() {
                const n = plannedStops().length;
                $('#importConfirm').prop('disabled', n === 0).find('span').text(n ? `Import ${n} stop${n > 1 ? 's' : ''}` : 'Import');
            }

            $('#importRoute').on('change', function() {
                const id = this.value;
                importStops = [];
                $('#importOptions').addClass('d-none');
                $('#importEmpty').addClass('d-none');
                $('#importConfirm').prop('disabled', true);
                if (!id) return;

                $.getJSON("{{ url('backend/transit-routes') }}/" + encodeURIComponent(id) + '/stops')
                    .done((res) => {
                        importStops = res.stops || [];
                        if (!importStops.length) {
                            $('#importEmpty').text('That route has no stops to copy.').removeClass('d-none');
                            return;
                        }
                        $('#importList').empty();
                        $('#importOptions').removeClass('d-none');
                        renderImportList();
                    })
                    .fail(() => toastr.error('Could not load the stops of that route.'));
            });

            $('#importReverse').on('change', renderImportList);
            $('#importList').on('change', 'input', updateImportButton);
            $('input[name=importMode]').on('change', updateImportButton);
            $('#importAll, #importNone').on('click', function(e) {
                e.preventDefault();
                $('#importList input').prop('checked', this.id === 'importAll');
                updateImportButton();
            });

            // Default to "append" when the route already has stops.
            $modal.on('show.bs.modal', function() {
                $(currentRows().length ? '#importAppend' : '#importReplace').prop('checked', true);
                updateImportButton();
            });

            $('#importConfirm').on('click', function() {
                const stops = plannedStops();
                if (!stops.length) return;
                const replace = $('input[name=importMode]:checked').val() === 'replace';

                // Blank rows (no station picked) are always dropped; "replace" drops everything.
                $body.find('.stop-row').each(function() {
                    if (replace || !$(this).find('.station-select').val()) $(this).remove();
                });
                stops.forEach(addStopRow);

                // Fill empty route details from the imported stops.
                const all = currentRows();
                if (!$('#origin_id').val() || replace) setStation(originChoice, stops[0]);
                if (!$('#destination_id').val() || replace) setStation(destinationChoice, stops[stops.length - 1]);
                $('#distance').val(all.last().find('.stop-distance').val());

                refresh();
                bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
                toastr.success(`${stops.length} stop${stops.length > 1 ? 's' : ''} imported. Check them, then save.`);
            });

            function refresh() {
                const rows = $body.find('.stop-row');
                rows.each(function(i) {
                    $(this).find('.seq-text').text(i + 1);
                    $(this).find('.seq-input').val(i + 1);
                });
                $('#stopCount').text(rows.length);
                $('#noStops').toggleClass('d-none', rows.length > 0);
            }

            $('#addStopBtn').on('click', function() {
                addStopRow();
                refresh();
            });

            $body.on('click', '.remove-stop-btn', function() {
                $(this).closest('tr').remove();
                refresh();
            });

            $body.sortable({ handle: '.y-drag', axis: 'y', update: refresh });

            $('#useLastStopDistance').on('click', function(e) {
                e.preventDefault();
                const last = $body.find('.stop-distance').last().val();
                if (last !== undefined) $('#distance').val(last);
            });

            $('#routeForm').on('submit', function(e) {
                e.preventDefault();
                toastr.clear();

                if ($body.find('.stop-row').length < 2) {
                    toastr.error('Add at least two stops: the origin and the destination.');
                    return;
                }

                const form = this;
                const data = new FormData(form);
                data.append('_method', form.dataset.method);
                $('#saveRouteBtn').prop('disabled', true);
                if (typeof showLoader === 'function') showLoader();

                $.ajax({
                    url: form.dataset.url,
                    type: 'POST',
                    data: data,
                    processData: false,
                    contentType: false,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector("meta[name='csrf-token']").content,
                    },
                    success: (res) => { window.location.href = res.redirect; },
                    error: (xhr) => {
                        if (xhr.status === 422) {
                            $.each(xhr.responseJSON.errors, (key, messages) => toastr.error(messages[0]));
                        } else {
                            toastr.error(xhr.responseJSON?.message || 'Server error. Please try again.');
                        }
                        $('#saveRouteBtn').prop('disabled', false);
                    },
                    complete: () => { if (typeof hideLoader === 'function') hideLoader(); },
                });
            });

            refresh();
        });
    </script>
@endpush
