@extends('layouts.backend')

@section('title', $depot->name)
@section('crumb_section', 'Depots')

@php
    $activeSchedules = $schedules->where('status', 'Active')->count();
    $tiles = [
        ['Staff logins', number_format($staff->count()), 'device-mobile', 'y-tone-brand', $staff->where('active', true)->count() . ' active', '#staff'],
        ['Home buses', number_format($busCount), 'bus', 'y-tone-brand', 'buses of this depot', '#buses'],
        ['Schedules', number_format($schedules->count()), 'calendar-time', 'y-tone-info', $activeSchedules . ' active', '#schedules'],
        ['Without usual bus', number_format($noBus), 'alert-triangle', $noBus ? 'y-tone-warn' : 'y-tone-good', 'schedules with no usual bus', '#schedules'],
    ];
    $tabs = [
        'overview'  => ['Overview', 'layout-grid'],
        'staff'     => ['Staff logins', 'key'],
        'buses'     => ['Buses', 'bus'],
        'schedules' => ['Schedules', 'calendar-time'],
    ];
    $seen = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->diffForHumans() : 'never';
@endphp

@section('content')
    <a href="{{ route('backend.depots.index') }}" class="y-back-link"><i class="ti ti-arrow-left" aria-hidden="true"></i> All depots</a>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body y-cust-head">
            <span class="y-stat-icon y-tone-brand y-op-avatar" aria-hidden="true"><i class="ti ti-building-warehouse"></i></span>
            <div class="flex-grow-1 min-w-0">
                <h1 class="y-cust-name">{{ $depot->name }} @if ($depot->code)<span class="y-muted fs-6">{{ $depot->code }}</span>@endif</h1>
                <div class="y-cust-meta">
                    @if ($depot->operator)
                        <a class="y-pill y-tone-info" href="{{ route('backend.operators.show', $depot->operator_id) }}"><i class="ti ti-building"></i>{{ $depot->operator->name }}</a>
                    @endif
                    @if ($depot->is_active)
                        <span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>In use</span>
                    @else
                        <span class="y-pill y-tone-bad"><i class="ti ti-circle-x"></i>Switched off</span>
                    @endif
                    @if ($depot->station)<span><i class="ti ti-map-pin" aria-hidden="true"></i> {{ $depot->station->name }}</span>@endif
                    @if ($depot->phone)<span><i class="ti ti-phone" aria-hidden="true"></i> {{ $depot->phone }}</span>@endif
                </div>
            </div>
            <div class="y-cust-actions">
                <button type="button" class="btn btn-light btn-sm" onclick="CRUD.open({{ $depot->id }})"><i class="ti ti-edit me-1"></i>Edit details</button>
                <button type="button" class="btn btn-sm {{ $depot->is_active ? 'btn-light-danger' : 'btn-light-success' }}" id="dpToggle"
                    data-url="{{ route('backend.depots.toggle-status', $depot->id) }}" data-active="{{ $depot->is_active ? 1 : 0 }}">
                    <i class="ti ti-{{ $depot->is_active ? 'player-pause' : 'player-play' }} me-1"></i>{{ $depot->is_active ? 'Switch off' : 'Switch on' }}
                </button>
                <a class="btn btn-light btn-sm" href="{{ route('backend.activity-logs.index', ['type' => 'Depot', 'record' => $depot->id, 'range' => 'all']) }}">
                    <i class="ti ti-history me-1"></i>Activity</a>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs y-op-tabs mb-3" role="tablist">
        @foreach ($tabs as $key => [$label, $icon])
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $loop->first ? 'active' : '' }}" id="tab-{{ $key }}" data-bs-toggle="tab" data-bs-target="#pane-{{ $key }}"
                    data-tab="{{ $key }}" type="button" role="tab" aria-controls="pane-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                    <i class="ti ti-{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}
                    @if ($key === 'staff' && $staff->isEmpty())<span class="y-op-dot" title="No staff login"></span>@endif
                </button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        {{-- Overview --}}
        <div class="tab-pane fade show active" id="pane-overview" role="tabpanel" aria-labelledby="tab-overview">
            <div class="row g-3 mb-3">
                @foreach ($tiles as [$label, $value, $icon, $tone, $meta, $link])
                    <div class="col-xl-3 col-6">
                        <a href="{{ $link }}" data-go-tab class="card y-stat">
                            <span class="y-stat-top"><span class="y-stat-label">{{ $label }}</span>
                                <span class="y-stat-icon {{ $tone }}" aria-hidden="true"><i class="ti ti-{{ $icon }}"></i></span></span>
                            <span class="y-stat-value">{{ $value }}</span>
                            <span class="y-stat-meta">{{ $meta }}</span>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h2 class="y-section-title">How this depot works</h2>
                    <ul class="y-muted small mb-0 ps-3">
                        <li>Staff sign in to Yathra Fleet with their phone and PIN. They see every Government trip passing {{ $depot->station?->name ?? 'the depot station' }} and change only this depot's trips.</li>
                        <li>Home buses are listed first when staff pick a bus for the day. They can still use any bus of {{ $depot->operator?->name ?? 'the operator' }}.</li>
                        <li>Trips come from schedules; change them on the <a href="{{ route('backend.schedules.index', ['depot_id' => $depot->id]) }}">Schedules page</a>.</li>
                    </ul>
                </div>
            </div>
        </div>

        {{-- Staff logins --}}
        <div class="tab-pane fade" id="pane-staff" role="tabpanel" aria-labelledby="tab-staff">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="y-op-tab-head">
                        <p class="y-section-sub mb-0">These people sign in to Yathra Fleet for this depot and can change what passengers see for its trips.</p>
                        @if ($canLogin)
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-primary btn-sm" data-dp-form="staff_new"><i class="ti ti-user-plus me-1"></i>Create a login</button>
                                <button type="button" class="btn btn-light btn-sm" data-dp-form="staff_link"><i class="ti ti-link me-1"></i>Link an existing account</button>
                            </div>
                        @endif
                    </div>
                    @if ($staff->isEmpty())
                        <p class="mb-0"><span class="y-pill y-tone-warn"><i class="ti ti-alert-triangle"></i>No staff login yet</span>
                            @unless ($canLogin)<span class="y-muted small ms-2">Ask an admin or developer to set one up.</span>@endunless</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead><tr><th>Person</th><th>Status</th><th>Last seen</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr></thead>
                                <tbody>
                                    @foreach ($staff as $person)
                                        <tr>
                                            <td><div class="y-cell"><span>{{ $person['name'] }}</span><span class="y-muted">{{ $person['phone'] }}</span></div></td>
                                            <td>
                                                @if ($person['active'])
                                                    <span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>
                                                @else
                                                    <span class="y-pill y-tone-bad"><i class="ti ti-ban"></i>Blocked</span>
                                                @endif
                                            </td>
                                            <td class="y-muted">{{ $seen($person['seen']) }}</td>
                                            <td class="text-end">
                                                @if ($canLogin)
                                                    <div class="btn-group">
                                                        <a class="btn btn-sm btn-light-primary" href="{{ route('backend.customers.show', $person['id']) }}" title="Account" aria-label="Account of {{ $person['name'] }}"><i class="ti ti-user"></i></a>
                                                        <button type="button" class="btn btn-sm btn-light-warning" data-dp-reset="{{ $person['id'] }}" data-label="{{ $person['name'] }}" title="Reset PIN" aria-label="Reset PIN of {{ $person['name'] }}"><i class="ti ti-key"></i></button>
                                                        <button type="button" class="btn btn-sm btn-light-danger" data-dp-remove-staff="{{ $person['id'] }}" data-label="{{ $person['name'] }}" title="Remove from depot" aria-label="Remove {{ $person['name'] }} from this depot"><i class="ti ti-unlink"></i></button>
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Buses --}}
        <div class="tab-pane fade" id="pane-buses" role="tabpanel" aria-labelledby="tab-buses">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="y-op-tab-head">
                        <p class="y-section-sub mb-0">Home buses of this depot. Only buses of {{ $depot->operator?->name ?? 'its operator' }} can be added; trips and schedules do not change.</p>
                        <button type="button" class="btn btn-sm btn-primary" data-dp-form="add_buses"><i class="ti ti-plus me-1"></i>Add buses</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="dpBuses">
                            <thead>
                                <tr><th>Bus</th><th>Usual bus of</th><th>Status</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Schedules --}}
        <div class="tab-pane fade" id="pane-schedules" role="tabpanel" aria-labelledby="tab-schedules">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="y-op-tab-head">
                        <p class="y-section-sub mb-0">Each schedule is the trips one bus runs in a day. Add and change them on the Schedules page.</p>
                        <a class="btn btn-sm btn-primary" href="{{ route('backend.schedules.index', ['depot_id' => $depot->id]) }}"><i class="ti ti-calendar-time me-1"></i>Open schedules</a>
                    </div>
                    @if ($schedules->isEmpty())
                        <p class="y-muted mb-0">No schedules yet.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead><tr><th>Schedule</th><th>Usual bus</th><th class="text-center">Trips</th><th>Status</th></tr></thead>
                                <tbody>
                                    @foreach ($schedules as $schedule)
                                        <tr>
                                            <td><div class="y-cell"><span>{{ $schedule->name }}</span><span class="y-muted">{{ $schedule->service_type }} · {{ $schedule->planLabel() }}</span></div></td>
                                            <td>
                                                @if ($schedule->bus)
                                                    <div class="y-cell"><span>{{ $schedule->bus->bus_name }}</span><span class="y-muted">{{ $schedule->bus->bus_number }}</span></div>
                                                @else
                                                    <span class="y-pill y-tone-warn"><i class="ti ti-alert-triangle"></i>None</span>
                                                @endif
                                            </td>
                                            <td class="text-center">{{ $schedule->trips_count }}</td>
                                            <td>
                                                @if ($schedule->status === 'Active')
                                                    <span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>
                                                @else
                                                    <span class="y-pill y-tone-warn"><i class="ti ti-player-pause"></i>{{ $schedule->status }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Forms of this page --}}
    <div class="modal fade" id="dpModal" tabindex="-1" aria-labelledby="dpModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="dpForm" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="dpModalTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="dpFormBody"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="dpFormSubmit">Save</button>
                </div>
            </form>
        </div>
    </div>

    {{-- One-time PIN --}}
    <div class="modal fade" id="pinModal" tabindex="-1" aria-labelledby="pinModalTitle" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center p-4">
                    <span class="y-stat-icon y-tone-warn mb-3" aria-hidden="true"><i class="ti ti-key"></i></span>
                    <h5 id="pinModalTitle" class="mb-1">Yathra Fleet login</h5>
                    <p class="y-muted small mb-3" id="pinFor"></p>
                    <div class="y-pin" id="pinValue" aria-live="polite"></div>
                    <button type="button" class="btn btn-light btn-sm mt-2" id="pinCopy"><i class="ti ti-copy me-1"></i>Copy</button>
                    <p class="small mt-3 mb-0">Give this PIN to them now. <strong>It is not shown again</strong>; use Reset PIN if it is lost.</p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">I've given it to them</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            CRUD.setResource('depots', 'lg');
            const DP = {{ $depot->id }};
            const DP_NAME = @json($depot->name);
            const OPERATOR = {{ (int) $depot->operator_id }};
            const csrf = document.querySelector("meta[name='csrf-token']").content;
            const esc = (s) => $('<div>').text(s ?? '').html();
            const url = (path) => "{{ url('backend/depots') }}/" + DP + path;

            const send = (method, target, data) => $.ajax({
                url: target, method, data: data ? JSON.stringify(data) : undefined, contentType: 'application/json',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
            });
            const failed = (xhr) => {
                const errors = xhr.responseJSON?.errors;
                toastr.error(errors ? Object.values(errors)[0][0] : (xhr.responseJSON?.message || 'Something went wrong.'));
            };

            // ---------- tabs (hash in the URL) ----------
            let busTable = null;
            function loadBuses() {
                if (busTable) return busTable.ajax.reload(null, false);
                busTable = $('#dpBuses').DataTable({
                    processing: true, serverSide: true, order: [[0, 'asc']],
                    language: { searchPlaceholder: 'Bus name or number', emptyTable: 'No home buses yet. Use "Add buses".' },
                    ajax: url('/buses'),
                    columns: [
                        { data: 'bus', name: 'bus' },
                        { data: 'usual_for', orderable: false, searchable: false },
                        { data: 'status', orderable: false, searchable: false },
                        { data: 'action', orderable: false, searchable: false, className: 'text-end' },
                    ],
                });
            }
            function showTab(key) {
                const btn = document.getElementById('tab-' + key);
                if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
            }
            $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function() {
                const key = $(this).data('tab');
                history.replaceState(null, '', '#' + key);
                if (key === 'buses') { loadBuses(); busTable.columns.adjust(); }
            });
            $(document).on('click', '[data-go-tab]', function(e) { e.preventDefault(); showTab(this.getAttribute('href').slice(1)); });
            if (location.hash && document.getElementById('tab-' + location.hash.slice(1))) showTab(location.hash.slice(1));

            // ---------- forms ----------
            const input = (name, label, type, extra = '') =>
                `<div class="mb-3"><label class="form-label" for="f_${name}">${esc(label)}</label><input class="form-control" type="${type}" name="${name}" id="f_${name}" ${extra}></div>`;
            const warn = (text) => `<div class="y-form-panel-note y-tone-warn"><i class="ti ti-alert-triangle" aria-hidden="true"></i><span>${esc(text)}</span></div>`;

            const FORMS = {
                staff_new: { title: 'Create a staff login', submit: 'Create login', method: 'POST', path: '/staff',
                    body: () => input('staff_name', 'Name', 'text', 'required maxlength="100"')
                        + input('staff_phone', 'Mobile number (their login)', 'tel', 'required inputmode="numeric" maxlength="14" placeholder="10 digits"')
                        + warn('A 6-digit PIN is made for them and shown once. Call them on this number through the depot office first.') },
                staff_link: { title: 'Link an existing account', submit: 'Link', method: 'POST', path: '/staff/link',
                    body: () => input('staff_phone', 'Phone number of their Yathra account', 'tel', 'required inputmode="numeric" maxlength="14"')
                        + warn('Sign-up does not verify numbers. Call them and confirm they created this account. A bus owner or staff of another depot cannot be linked.') },
                add_buses: { title: 'Add buses to ' + DP_NAME, submit: 'Add buses', method: 'POST', path: '/buses', size: 'lg',
                    body: () => '<label class="form-label" for="f_bus_ids">Buses</label><select multiple name="bus_ids" id="f_bus_ids"></select>'
                        + '<div class="form-text">Type a name or number. Each bus shows the depot it is in now; adding it here moves it.</div><div id="busWarn" class="mt-3"></div>',
                    after: initBusPicker },
                movebus: { title: (b) => 'Move ' + b.label, submit: 'Move bus', method: 'PATCH', path: (b) => `/buses/${b.id}/move`,
                    body: (b, o) => o.depots.length
                        ? `<div class="mb-3"><label class="form-label" for="f_depot_id">Move to depot</label><select class="form-select" name="depot_id" id="f_depot_id" required>`
                            + '<option value="">Pick a depot</option>' + o.depots.map((d) => `<option value="${esc(d.value)}">${esc(d.label)}</option>`).join('') + '</select></div>'
                            + '<p class="small y-muted mb-0">Only its home depot changes. Its schedules and trips stay as they are.</p>'
                        : '<p class="mb-0">This operator has no other depot.</p>',
                    needsOptions: true },
            };

            let current = null;
            let busChoice = null;
            async function openForm(kind, btn) {
                const def = FORMS[kind];
                const ctx = { id: $(btn).data('id'), label: $(btn).data('label') || '' };
                const opts = def.needsOptions ? await $.getJSON(url('/options')).catch(() => null) : {};
                if (def.needsOptions && !opts) return toastr.error('Could not load the choices.');
                current = { kind, def, ctx };
                $('#dpModalTitle').text(typeof def.title === 'function' ? def.title(ctx) : def.title);
                $('#dpFormBody').html(def.body(ctx, opts));
                $('#dpFormSubmit').text(def.submit).prop('disabled', kind === 'movebus' && !opts.depots.length);
                $('#dpModal .modal-dialog').toggleClass('modal-lg', def.size === 'lg');
                bootstrap.Modal.getOrCreateInstance('#dpModal').show();
                if (def.after) def.after(ctx, opts);
            }
            $(document).on('click', '[data-dp-form]', function() { openForm($(this).data('dp-form'), this); });
            $('#dpModal').on('shown.bs.modal', () => $('#dpFormBody').find('input,select').first().trigger('focus'));
            $('#dpModal').on('hidden.bs.modal', () => { if (busChoice) { busChoice.destroy(); busChoice = null; } });

            $('#dpForm').on('submit', function(e) {
                e.preventDefault();
                if (!current) return;
                const { kind, def, ctx } = current;
                let data = {};
                $(this).serializeArray().forEach(({ name, value }) => { data[name] = value; });
                if (kind === 'add_buses') data = { bus_ids: busChoice ? busChoice.getValue(true) : [] };

                $('#dpFormSubmit').prop('disabled', true);
                send(def.method, url(typeof def.path === 'function' ? def.path(ctx) : def.path), data)
                    .done((res) => {
                        bootstrap.Modal.getOrCreateInstance('#dpModal').hide();
                        if (res.pin) return showPin(res);
                        toastr.success(res.message);
                        if (kind.startsWith('staff_')) { location.hash = 'staff'; return location.reload(); }
                        loadBuses();
                    })
                    .fail((xhr) => { failed(xhr); $('#dpFormSubmit').prop('disabled', false); });
            });

            // Multi-select of this operator's buses that are not in this depot (remote search).
            function initBusPicker() {
                const el = document.getElementById('f_bus_ids');
                busChoice = new Choices(el, { removeItemButton: true, searchResultLimit: 30, placeholderValue: 'Search buses…', itemSelectText: '', shouldSort: false });
                const elsewhere = {};
                const load = (q = '') => $.getJSON("{{ route('backend.depots.bus-candidates') }}", { q, operator_id: OPERATOR, depot_id: DP }).done((list) => {
                    list.forEach((b) => { elsewhere[b.value] = b.customProperties?.elsewhere; });
                    busChoice.setChoices(list, 'value', 'label', true);
                });
                let timer;
                el.addEventListener('search', (ev) => { clearTimeout(timer); timer = setTimeout(() => load(ev.detail.value), 300); });
                el.addEventListener('change', () => {
                    const n = busChoice.getValue(true).filter((v) => elsewhere[v]).length;
                    $('#busWarn').html(n ? warn(n + ' of the picked buses are now at another depot. They move to ' + DP_NAME + '.') : '');
                });
                load();
            }

            // ---------- row actions ----------
            $(document).on('click', '[data-dp-remove-bus]', async function() {
                const $b = $(this);
                if (!await YDialog.confirm({ title: 'Take ' + $b.data('label') + ' out of this depot?', message: 'It stays with the operator, without a home depot. Its schedules and trips do not change.', confirmText: 'Take out', tone: 'warn', icon: 'bus' })) return;
                send('DELETE', url('/buses/' + $b.data('dp-remove-bus'))).done((res) => { toastr.success(res.message); loadBuses(); }).fail(failed);
            });
            $(document).on('click', '[data-dp-remove-staff]', async function() {
                const $b = $(this);
                if (!await YDialog.confirm({ title: 'Remove ' + $b.data('label') + '?', message: 'They are signed out of Yathra Fleet and can no longer work for this depot. Their account stays.', confirmText: 'Remove', icon: 'unlink' })) return;
                send('DELETE', url('/staff/' + $b.data('dp-remove-staff'))).done((res) => { toastr.success(res.message); location.hash = 'staff'; location.reload(); }).fail(failed);
            });
            $(document).on('click', '[data-dp-reset]', async function() {
                const $b = $(this);
                if (!await YDialog.confirm({ title: 'Make a new PIN for ' + $b.data('label') + '?', message: 'The old PIN stops working and they are signed out everywhere until they use the new one.', confirmText: 'Reset PIN', tone: 'warn', icon: 'key' })) return;
                send('POST', url('/staff/' + $b.data('dp-reset') + '/reset-pin')).done(showPin).fail(failed);
            });

            function showPin(res) {
                $('#pinFor').text((res.name || 'Staff') + ' · ' + (res.phone || ''));
                $('#pinValue').text(res.pin);
                bootstrap.Modal.getOrCreateInstance('#pinModal').show();
            }
            $('#pinCopy').on('click', () => navigator.clipboard?.writeText($('#pinValue').text()).then(() => toastr.success('PIN copied.')));
            $('#pinModal').on('hidden.bs.modal', () => { $('#pinValue').text(''); location.hash = 'staff'; location.reload(); });

            $('#dpToggle').on('click', async function() {
                const on = $(this).data('active') == 1;
                if (on && !await YDialog.confirm({ title: 'Switch off ' + DP_NAME + '?', message: 'Its trips are hidden from passengers and its staff cannot work until it is switched on.', confirmText: 'Switch off', tone: 'warn', icon: 'player-pause' })) return;
                send('PATCH', $(this).data('url')).done(() => location.reload()).fail(failed);
            });

            // "Edit details" uses the shared depot modal; show the saved details.
            $(document).on('ajaxSuccess', (e, xhr, settings) => {
                if (/\/backend\/depots\/\d+$/.test(settings.url || '') && ['POST', 'PUT'].includes(settings.type)) setTimeout(() => location.reload(), 400);
            });
        });
    </script>
@endpush
