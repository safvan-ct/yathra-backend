@extends('layouts.backend')

@section('title', $operator->name)
@section('crumb_section', 'Operators')

@php
    use App\Http\Controllers\Backend\OperatorPageController;
    $rupees = fn ($v) => '₹' . number_format((float) $v, 0);
    $month  = $stats['month'];
    $tiles  = [
        ['Buses', number_format($stats['buses']), 'bus', 'y-tone-brand', 'in this operator', '#buses'],
        ['Trips today', number_format($stats['trips_today']), 'clock', 'y-tone-info', $stats['running'] . ' running now · ' . $stats['trips_left'] . ' still to go', null],
        ['Crew on duty', number_format($crewCount), 'users', 'y-tone-brand', 'drivers and staff', '#crew'],
        ['Papers', number_format(($paperCounts['expired'] ?? 0) + ($paperCounts['ending'] ?? 0)), 'file-text', ($paperCounts['expired'] ?? 0) ? 'y-tone-bad' : 'y-tone-warn',
            ($paperCounts['expired'] ?? 0) . ' expired · ' . ($paperCounts['ending'] ?? 0) . ' ending soon', '#documents'],
        ['Profit this month', $rupees($month['profit']), 'coin', 'y-tone-good', $rupees($month['income']) . ' in · ' . $rupees($month['expense']) . ' out', '#money'],
    ];
    $tabs = [
        'overview'  => ['Overview', 'layout-grid'],
        'login'     => ['Owner login', 'key'],
        'buses'     => ['Buses', 'bus'],
        'crew'      => ['Crew', 'users'],
        'documents' => ['Papers', 'file-text'],
        'services'  => ['Service log', 'tool'],
        'money'     => ['Money', 'cash'],
    ];
@endphp

@section('content')
    <a href="{{ route('backend.operators.index') }}" class="y-back-link"><i class="ti ti-arrow-left" aria-hidden="true"></i> All operators</a>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body y-cust-head">
            <span class="y-stat-icon y-tone-brand y-op-avatar" aria-hidden="true"><i class="ti ti-building-community"></i></span>
            <div class="flex-grow-1 min-w-0">
                <h1 class="y-cust-name">{{ $operator->name }}</h1>
                <div class="y-cust-meta">
                    <span class="y-pill y-tone-info"><i class="ti ti-{{ $operator->type === 'Government' ? 'building' : 'briefcase' }}"></i>{{ $operator->type }}</span>
                    @if ($operator->is_active)
                        <span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>
                    @else
                        <span class="y-pill y-tone-bad"><i class="ti ti-circle-x"></i>Switched off</span>
                    @endif
                    <span class="y-pill {{ $operator->is_public ? 'y-tone-good' : 'y-tone-warn' }}"><i class="ti ti-{{ $operator->is_public ? 'eye' : 'eye-off' }}"></i>{{ $operator->is_public ? 'Contact shown in app' : 'Contact hidden in app' }}</span>
                    @if ($operator->phone)<span><i class="ti ti-phone" aria-hidden="true"></i> {{ $operator->phone }}</span>@endif
                    @if ($operator->email)<span><i class="ti ti-mail" aria-hidden="true"></i> {{ $operator->email }}</span>@endif
                </div>
            </div>
            <div class="y-cust-actions">
                <button type="button" class="btn btn-light btn-sm" onclick="CRUD.open({{ $operator->id }})"><i class="ti ti-edit me-1"></i>Edit details</button>
                <button type="button" class="btn btn-sm {{ $operator->is_active ? 'btn-light-danger' : 'btn-light-success' }}" id="opToggle"
                    data-url="{{ route('backend.operators.toggle-status', $operator->id) }}" data-active="{{ $operator->is_active ? 1 : 0 }}">
                    <i class="ti ti-{{ $operator->is_active ? 'player-pause' : 'player-play' }} me-1"></i>{{ $operator->is_active ? 'Switch off' : 'Switch on' }}
                </button>
                <a class="btn btn-light btn-sm" href="{{ route('backend.activity-logs.index', ['type' => 'Operator', 'record' => $operator->id, 'range' => 'all']) }}">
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
                    @if ($key === 'login' && ! $owner && ! $blocked)<span class="y-op-dot" title="No owner login"></span>@endif
                </button>
            </li>
        @endforeach
    </ul>

    <div class="tab-content">
        {{-- Overview --}}
        <div class="tab-pane fade show active" id="pane-overview" role="tabpanel" aria-labelledby="tab-overview">
            <div class="row g-3 mb-3">
                @foreach ($tiles as [$label, $value, $icon, $tone, $meta, $link])
                    <div class="col-xl col-md-4 col-6">
                        <{{ $link ? 'a href=' . $link . ' data-go-tab' : 'div' }} class="card y-stat">
                            <span class="y-stat-top"><span class="y-stat-label">{{ $label }}</span>
                                <span class="y-stat-icon {{ $tone }}" aria-hidden="true"><i class="ti ti-{{ $icon }}"></i></span></span>
                            <span class="y-stat-value">{{ $value }}</span>
                            <span class="y-stat-meta">{{ $meta }}</span>
                        </{{ $link ? 'a' : 'div' }}>
                    </div>
                @endforeach
            </div>

            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <h2 class="y-section-title">Needs attention</h2>
                            <p class="y-section-sub">The same list the owner sees on the Yathra Fleet home screen.</p>
                            @forelse ($stats['attention'] as $item)
                                @php [$words, $icon, $tone] = OperatorPageController::ATTENTION[$item['type']] ?? [\Illuminate\Support\Str::headline($item['type']), 'alert-triangle', 'warn']; @endphp
                                <div class="y-op-attention">
                                    <span class="y-stat-icon y-tone-{{ $tone }}" aria-hidden="true"><i class="ti ti-{{ $icon }}"></i></span>
                                    <div class="y-cell"><span>{{ $words }}</span>
                                        <span class="y-muted">{{ $item['name'] }}{{ $item['count'] > 1 ? ' and ' . ($item['count'] - 1) . ' more' : '' }}</span></div>
                                </div>
                            @empty
                                <p class="mb-0"><span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Nothing needs attention</span></p>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <h2 class="y-section-title">Owner login</h2>
                            @if ($owner)
                                <p class="mb-1"><strong>{{ $owner->name ?: 'No name' }}</strong> <span class="y-muted">· {{ $ownerPhone }}</span></p>
                                <p class="y-muted small mb-0">Last seen {{ $ownerSeen ? \Illuminate\Support\Carbon::parse($ownerSeen)->diffForHumans() : 'never' }}</p>
                            @elseif ($blocked)
                                <p class="y-muted small mb-0">{{ $blocked }}</p>
                            @else
                                <p class="mb-2"><span class="y-pill y-tone-warn"><i class="ti ti-alert-triangle"></i>No owner login</span></p>
                                <a href="#login" data-go-tab class="small">Set one up</a>
                            @endif

                            @if ($depots->isNotEmpty())
                                <h2 class="y-section-title mt-4">Depots</h2>
                                <ul class="y-op-list">
                                    @foreach ($depots as $depot)
                                        <li><span>{{ $depot->name }} <span class="y-muted">{{ $depot->code }}</span></span>
                                            @unless ($depot->is_active)<span class="y-pill y-tone-bad"><i class="ti ti-circle-x"></i>Off</span>@endunless</li>
                                    @endforeach
                                </ul>
                                <a class="small" href="{{ route('backend.depots.index') }}">Manage depots</a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Owner login --}}
        <div class="tab-pane fade" id="pane-login" role="tabpanel" aria-labelledby="tab-login">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    @if ($blocked)
                        <div class="y-form-panel-note y-tone-info"><i class="ti ti-info-circle" aria-hidden="true"></i><span>{{ $blocked }}
                            @if ($operator->type === 'Government') Depot staff sign in through their depot (Depots page).@endif</span></div>
                    @elseif ($owner)
                        <div class="y-op-owner">
                            <span class="y-avatar y-cust-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($owner->name ?: '?', 0, 1)) }}</span>
                            <div class="flex-grow-1">
                                <h2 class="y-section-title mb-1">{{ $owner->name ?: 'No name' }}</h2>
                                <div class="y-cust-meta">
                                    <span><i class="ti ti-phone" aria-hidden="true"></i> {{ $ownerPhone }}</span>
                                    @if ($owner->is_active)
                                        <span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>
                                    @else
                                        <span class="y-pill y-tone-bad"><i class="ti ti-ban"></i>Blocked</span>
                                    @endif
                                    <span>Last seen {{ $ownerSeen ? \Illuminate\Support\Carbon::parse($ownerSeen)->diffForHumans() : 'never' }}</span>
                                </div>
                                <p class="y-muted small mt-2 mb-0">Signs in to Yathra Fleet with this phone number and a PIN, and can change every bus, trip, crew member and paper of this operator.</p>
                            </div>
                            <div class="y-cust-actions">
                                @if ($canLogin)
                                    <a class="btn btn-light btn-sm" href="{{ route('backend.customers.show', $owner->id) }}"><i class="ti ti-user me-1"></i>Account</a>
                                @endif
                                @if ($canLogin)
                                    <button type="button" class="btn btn-light-warning btn-sm" id="opResetPin"><i class="ti ti-key me-1"></i>Reset PIN</button>
                                    <button type="button" class="btn btn-light-danger btn-sm" id="opUnlink"><i class="ti ti-unlink me-1"></i>Unlink</button>
                                @endif
                            </div>
                        </div>
                    @else
                        <h2 class="y-section-title">No owner login yet</h2>
                        <p class="y-section-sub">The owner signs in to Yathra Fleet to manage this operator's buses, trips, crew and papers.</p>
                        @if ($canLogin)
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-primary btn-sm" data-op-form="owner_new"><i class="ti ti-user-plus me-1"></i>Create a login</button>
                                <button type="button" class="btn btn-light btn-sm" data-op-form="owner_link"><i class="ti ti-link me-1"></i>Link an existing account</button>
                            </div>
                        @else
                            <p class="y-muted small mb-0">Ask an admin or developer to set up the owner login.</p>
                        @endif
                    @endif
                </div>
            </div>
        </div>

        {{-- Buses --}}
        <div class="tab-pane fade" id="pane-buses" role="tabpanel" aria-labelledby="tab-buses">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="y-op-tab-head">
                        <p class="y-section-sub mb-0">Moving a bus keeps its trips. The old operator's crew is taken off it; its papers and money stay with the old operator.</p>
                        <button type="button" class="btn btn-sm btn-primary" data-op-form="add_buses"><i class="ti ti-plus me-1"></i>Add buses</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="opBuses">
                            <thead>
                                <tr><th>Bus</th><th class="text-center">Trips</th><th>Crew</th><th>Status</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        @foreach (['crew', 'documents', 'services', 'money'] as $key)
            <div class="tab-pane fade" id="pane-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}">
                <div class="card border-0 shadow-sm"><div class="card-body" data-pane-body="{{ $key }}">
                    <div class="text-center p-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading</span></div></div>
                </div></div>
            </div>
        @endforeach
    </div>

    {{-- Forms of this page --}}
    <div class="modal fade" id="opModal" tabindex="-1" aria-labelledby="opModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="opForm" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="opModalTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="opFormBody"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="opFormSubmit">Save</button>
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
                    <p class="small mt-3 mb-0">Give this PIN to the owner now. <strong>It is not shown again</strong>; use Reset PIN if it is lost.</p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">I've given it to the owner</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            CRUD.setResource('operators', 'lg');
            const OP = {{ $operator->id }};
            const OP_NAME = @json($operator->name);
            const csrf = document.querySelector("meta[name='csrf-token']").content;
            const esc = (s) => $('<div>').text(s ?? '').html();
            const url = (path) => "{{ url('backend/operators') }}/" + OP + path;
            const ROLES = @json(\App\Models\CrewMember::ROLES);
            const BUS_PAPERS = @json(\App\Models\FleetDocument::BUS_TYPES);
            const CREW_PAPERS = @json(\App\Models\FleetDocument::CREW_TYPES);

            const send = (method, target, data) => $.ajax({
                url: target, method, data: data ? JSON.stringify(data) : undefined, contentType: 'application/json',
                headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
            });
            const failed = (xhr) => {
                const errors = xhr.responseJSON?.errors;
                toastr.error(errors ? Object.values(errors)[0][0] : (xhr.responseJSON?.message || 'Something went wrong.'));
            };

            // ---------- tabs (hash in the URL, panes load on first open) ----------
            const loaded = {};
            let busTable = null;
            function loadPane(key, query = '') {
                if (key === 'buses') {
                    if (busTable) return busTable.ajax.reload(null, false);
                    busTable = $('#opBuses').DataTable({
                        processing: true, serverSide: true, order: [[0, 'asc']],
                        language: { searchPlaceholder: 'Bus name or number', emptyTable: 'No buses yet. Use "Add buses".' },
                        ajax: url('/buses'),
                        columns: [
                            { data: 'bus', name: 'bus' },
                            { data: 'trips', orderable: false, searchable: false, className: 'text-center' },
                            { data: 'crew_names', orderable: false, searchable: false },
                            { data: 'status', orderable: false, searchable: false },
                            { data: 'action', orderable: false, searchable: false, className: 'text-end' },
                        ],
                    });
                    return;
                }
                const $body = $(`[data-pane-body="${key}"]`);
                if (!$body.length) return;
                $.get(url('/' + key) + query).done((html) => { $body.html(html); loaded[key] = true; })
                    .fail(() => $body.html('<p class="y-muted p-3 mb-0">Could not load this tab.</p>'));
            }
            function showTab(key) {
                const btn = document.getElementById('tab-' + key);
                if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
            }
            $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function() {
                const key = $(this).data('tab');
                history.replaceState(null, '', '#' + key);
                if (key === 'buses' || !loaded[key]) loadPane(key);
                if (busTable && key === 'buses') busTable.columns.adjust();
            });
            $(document).on('click', '[data-go-tab]', function(e) { e.preventDefault(); showTab(this.getAttribute('href').slice(1)); });
            $(document).on('change', '#opMoneyMonth', function() { loadPane('money', '?month=' + this.value); });
            if (location.hash && document.getElementById('tab-' + location.hash.slice(1))) showTab(location.hash.slice(1));

            // ---------- forms ----------
            let options = null;
            const getOptions = () => options ? $.Deferred().resolve(options).promise() : $.getJSON(url('/options')).then((o) => (options = o));
            const select = (name, label, list, value, blank) =>
                `<div class="mb-3"><label class="form-label" for="f_${name}">${esc(label)}</label><select class="form-select" name="${name}" id="f_${name}">`
                + (blank !== undefined ? `<option value="">${esc(blank)}</option>` : '')
                + list.map((o) => `<option value="${esc(o.value)}" ${String(o.value) === String(value ?? '') ? 'selected' : ''}>${esc(o.label)}</option>`).join('')
                + '</select></div>';
            const input = (name, label, type, value, extra = '') =>
                `<div class="mb-3"><label class="form-label" for="f_${name}">${esc(label)}</label><input class="form-control" type="${type}" name="${name}" id="f_${name}" value="${esc(value ?? '')}" ${extra}></div>`;

            const FORMS = {
                owner_new: { title: 'Create owner login', submit: 'Create login', method: 'POST', path: '/owner',
                    body: () => input('owner_name', 'Owner name', 'text', '', 'required maxlength="100"')
                        + input('owner_phone', 'Mobile number (their login)', 'tel', '', 'required inputmode="numeric" maxlength="14" placeholder="10 digits"')
                        + '<div class="y-form-panel-note y-tone-warn"><i class="ti ti-alert-triangle" aria-hidden="true"></i><span>A 6-digit PIN is made for them and shown once. Call the owner on this number before giving it.</span></div>' },
                owner_link: { title: 'Link an existing account', submit: 'Link', method: 'POST', path: '/owner/link',
                    body: () => input('owner_phone', 'Phone number of their Yathra account', 'tel', '', 'required inputmode="numeric" maxlength="14"')
                        + '<div class="y-form-panel-note y-tone-warn"><i class="ti ti-alert-triangle" aria-hidden="true"></i><span>Sign-up does not verify numbers. Call the owner and confirm they created this account.</span></div>' },
                add_buses: { title: 'Add buses to ' + OP_NAME, submit: 'Move buses', method: 'POST', path: '/buses', size: 'lg',
                    body: () => '<label class="form-label" for="f_bus_ids">Buses</label><select multiple name="bus_ids" id="f_bus_ids"></select>'
                        + '<div class="form-text">Type a name or number. Each bus shows the operator it is in now.</div><div id="busWarn" class="mt-3"></div>',
                    after: initBusPicker },
                moveout: { title: (b) => 'Move ' + b.label, submit: 'Move bus', method: 'PATCH', path: (b) => `/buses/${b.id}/move`,
                    body: (b, o) => select('operator_id', 'Move to operator', o.operators, '', 'Pick an operator')
                        + '<p class="small y-muted mb-0">Its trips go with it. Crew of this operator is taken off the bus.</p>' },
                assign: { title: (b) => 'Crew of ' + b.label, submit: 'Save crew', method: 'PUT', path: (b) => `/buses/${b.id}/crew`,
                    body: (b, o) => select('driver_id', 'Driver', o.drivers, b.values.driver_id, 'No driver') + select('staff_id', 'Conductor / cleaner', o.staff, b.values.staff_id, 'Nobody')
                        + '<p class="small y-muted mb-0">Someone already on another bus is moved to this one.</p>' },
                crew_add: { title: 'Add crew', submit: 'Add', method: 'POST', path: '/crew',
                    body: () => input('name', 'Name', 'text', '', 'required maxlength="100"') + input('phone', 'Phone (optional)', 'tel', '', 'inputmode="numeric" maxlength="10"')
                        + select('role', 'Role', ROLES.map((r) => ({ value: r, label: r })), 'Driver') },
                crew_edit: { title: (b) => 'Edit ' + b.label, submit: 'Save', method: 'PUT', path: (b) => `/crew/${b.id}`,
                    body: (b) => input('name', 'Name', 'text', b.values.name, 'required maxlength="100"')
                        + input('phone', 'New phone (leave empty to keep)', 'tel', '', 'inputmode="numeric" maxlength="10"')
                        + select('role', 'Role', ROLES.map((r) => ({ value: r, label: r })), b.values.role)
                        + `<div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" id="f_is_active" ${b.values.is_active ? 'checked' : ''}>
                           <label class="form-check-label" for="f_is_active">On duty</label></div>` },
                doc_add: { title: 'Add paper', submit: 'Add', method: 'POST', path: '/documents',
                    body: (b, o) => {
                        const forList = o.buses.map((x) => ({ value: 'bus:' + x.value, label: 'Bus · ' + x.label }))
                            .concat(o.drivers.map((x) => ({ value: 'crew:' + x.value, label: 'Driver · ' + x.label })));
                        return select('for', 'For', forList, '', 'Pick a bus or driver') + select('type', 'Paper', [], '')
                            + input('number', 'Number (optional)', 'text', '', 'maxlength="60"') + input('expires_on', 'Expires on', 'date', '', 'required');
                    },
                    after: () => {
                        const fill = () => {
                            const list = ($('#f_for').val() || '').startsWith('crew:') ? CREW_PAPERS : BUS_PAPERS;
                            $('#f_type').html(list.map((t) => `<option value="${esc(t)}">${esc(t)}</option>`).join(''));
                        };
                        $('#f_for').on('change', fill); fill();
                    },
                    data: (d) => {
                        const [kind, id] = (d.for || ':').split(':');
                        delete d.for;
                        return Object.assign(d, kind === 'crew' ? { crew_member_id: id } : { bus_id: id });
                    } },
                doc_edit: { title: (b) => 'Edit ' + b.label, submit: 'Save', method: 'PUT', path: (b) => `/documents/${b.id}`,
                    body: (b) => input('number', 'Number', 'text', b.values.number, 'maxlength="60"') + input('expires_on', 'Expires on', 'date', b.values.expires_on, 'required') },
            };

            let current = null;
            let busChoice = null;
            async function openForm(kind, btn) {
                const def = FORMS[kind];
                const ctx = { id: $(btn).data('id'), label: $(btn).data('label') || '', values: $(btn).data('values') || {} };
                const needsOptions = ['moveout', 'assign', 'doc_add'].includes(kind);
                const opts = needsOptions ? await getOptions().catch(() => null) : {};
                if (needsOptions && !opts) return toastr.error('Could not load the choices.');
                current = { kind, def, ctx };
                $('#opModalTitle').text(typeof def.title === 'function' ? def.title(ctx) : def.title);
                $('#opFormBody').html(def.body(ctx, opts));
                $('#opFormSubmit').text(def.submit).prop('disabled', false);
                $('#opModal .modal-dialog').toggleClass('modal-lg', def.size === 'lg');
                bootstrap.Modal.getOrCreateInstance('#opModal').show();
                if (def.after) def.after(ctx, opts);
            }
            $(document).on('click', '[data-op-form]', function() { openForm($(this).data('op-form'), this); });
            $('#opModal').on('shown.bs.modal', () => $('#opFormBody').find('input,select').first().trigger('focus'));
            $('#opModal').on('hidden.bs.modal', () => { if (busChoice) { busChoice.destroy(); busChoice = null; } });

            $('#opForm').on('submit', function(e) {
                e.preventDefault();
                if (!current) return;
                const { kind, def, ctx } = current;
                let data = {};
                $(this).serializeArray().forEach(({ name, value }) => { data[name] = value; });
                if (kind === 'crew_edit') { data.is_active = $('#f_is_active').is(':checked'); if (!data.phone) delete data.phone; }
                if (kind === 'assign') { data.driver_id = data.driver_id || null; data.staff_id = data.staff_id || null; }
                if (kind === 'add_buses') data = { bus_ids: busChoice ? busChoice.getValue(true) : [] };
                if (def.data) data = def.data(data);

                $('#opFormSubmit').prop('disabled', true);
                send(def.method, url(typeof def.path === 'function' ? def.path(ctx) : def.path), data)
                    .done((res) => {
                        bootstrap.Modal.getOrCreateInstance('#opModal').hide();
                        if (res.pin) return showPin(res);
                        toastr.success(res.message);
                        options = null; // crew or buses changed
                        if (kind.startsWith('owner_')) return location.reload();
                        if (['add_buses', 'moveout', 'assign'].includes(kind)) loadPane('buses');
                        if (kind.startsWith('crew_')) { loadPane('crew'); loaded.documents = false; }
                        if (kind.startsWith('doc_')) loadPane('documents');
                    })
                    .fail((xhr) => { failed(xhr); $('#opFormSubmit').prop('disabled', false); });
            });

            // Multi-select of buses from other operators (remote search).
            function initBusPicker() {
                const el = document.getElementById('f_bus_ids');
                busChoice = new Choices(el, { removeItemButton: true, searchResultLimit: 30, placeholderValue: 'Search buses…', itemSelectText: '', shouldSort: false });
                const owned = {};
                const load = (q = '') => $.getJSON("{{ route('backend.operators.bus-candidates') }}", { q, operator_id: OP }).done((list) => {
                    list.forEach((b) => { owned[b.value] = b.customProperties?.owned; });
                    busChoice.setChoices(list, 'value', 'label', true);
                });
                let timer;
                el.addEventListener('search', (ev) => { clearTimeout(timer); timer = setTimeout(() => load(ev.detail.value), 300); });
                el.addEventListener('change', () => {
                    const n = busChoice.getValue(true).filter((v) => owned[v]).length;
                    $('#busWarn').html(n ? `<div class="y-form-panel-note y-tone-warn"><i class="ti ti-alert-triangle" aria-hidden="true"></i><span>${n} of the picked buses belong to an operator with its own owner. They lose those buses in Yathra Fleet.</span></div>` : '');
                });
                load();
            }

            // ---------- deletes, owner actions, status ----------
            $(document).on('click', '[data-op-delete]', async function() {
                const $b = $(this);
                if (!await YDialog.confirm({ title: $b.data('title'), message: 'This cannot be undone from here.', confirmText: 'Remove' })) return;
                send('DELETE', $b.data('op-delete')).done((res) => { toastr.success(res.message); options = null; loadPane($b.data('tab')); }).fail(failed);
            });

            function showPin(res) {
                $('#pinFor').text((res.name || 'Owner') + ' · ' + (res.phone || ''));
                $('#pinValue').text(res.pin);
                bootstrap.Modal.getOrCreateInstance('#pinModal').show();
            }
            $('#pinCopy').on('click', () => navigator.clipboard?.writeText($('#pinValue').text()).then(() => toastr.success('PIN copied.')));
            $('#pinModal').on('hidden.bs.modal', () => { $('#pinValue').text(''); location.hash = 'login'; location.reload(); });

            $('#opResetPin').on('click', async () => {
                if (!await YDialog.confirm({ title: 'Make a new PIN?', message: 'The old PIN stops working and the owner is signed out of Yathra Fleet until they use the new one.', confirmText: 'Reset PIN', tone: 'warn', icon: 'key' })) return;
                send('POST', url('/owner/reset-pin')).done(showPin).fail(failed);
            });
            $('#opUnlink').on('click', async () => {
                if (!await YDialog.confirm({ title: 'Unlink the owner login?', message: 'They are signed out of Yathra Fleet and can no longer manage this operator. Their account stays.', confirmText: 'Unlink', icon: 'unlink' })) return;
                send('DELETE', url('/owner')).done((res) => { toastr.success(res.message); location.reload(); }).fail(failed);
            });
            $('#opToggle').on('click', async function() {
                const on = $(this).data('active') == 1;
                if (on && !await YDialog.confirm({ title: 'Switch off ' + OP_NAME + '?', message: 'Its trips are hidden from passengers, and its buses cannot be changed or added until it is switched on.', confirmText: 'Switch off', tone: 'warn', icon: 'player-pause' })) return;
                send('PATCH', $(this).data('url')).done(() => location.reload()).fail(failed);
            });

            // "Edit details" uses the shared operator modal; show the saved details.
            $(document).on('ajaxSuccess', (e, xhr, settings) => {
                if (settings.type === 'POST' && /\/backend\/operators\/\d+$/.test(settings.url || '')) setTimeout(() => location.reload(), 400);
            });
        });
    </script>
@endpush
