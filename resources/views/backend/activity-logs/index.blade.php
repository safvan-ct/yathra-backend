@extends('layouts.backend')

@section('title', 'Activity logs')

@section('content')
    <x-admin.page-head icon="history" title="Activity logs"
        subtitle="Who changed what, when, and from where. Open an entry to see every field before and after.">
    </x-admin.page-head>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <form id="logFilters" class="y-log-filters" onsubmit="return false" aria-label="Filter the activity log">
                <div>
                    <label class="form-label" for="f_range">When</label>
                    <select id="f_range" class="form-select form-select-sm">
                        <option value="today">Today</option>
                        <option value="7d">Last 7 days</option>
                        <option value="30d" selected>Last 30 days</option>
                        <option value="90d">Last 90 days</option>
                        <option value="all">All time</option>
                        <option value="custom">Pick dates…</option>
                    </select>
                </div>
                <div class="y-log-dates d-none">
                    <label class="form-label" for="f_from">From</label>
                    <input type="date" id="f_from" class="form-control form-control-sm">
                </div>
                <div class="y-log-dates d-none">
                    <label class="form-label" for="f_to">To</label>
                    <input type="date" id="f_to" class="form-control form-control-sm">
                </div>
                <div>
                    <label class="form-label" for="f_actor">Who</label>
                    <select id="f_actor" class="form-select form-select-sm">
                        <option value="">Anyone</option>
                        <option value="none">System / not recorded</option>
                        <optgroup label="Staff">
                            @foreach ($staff as $member)
                                <option value="staff:{{ $member->id }}">{{ $member->name }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="f_source">From where</label>
                    <select id="f_source" class="form-select form-select-sm">
                        <option value="">Anywhere</option>
                        @foreach ($sources as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                        <option value="none">Not recorded (older entries)</option>
                    </select>
                </div>
                <div>
                    <label class="form-label" for="f_action">Action</label>
                    <select id="f_action" class="form-select form-select-sm">
                        <option value="">Any action</option>
                        @foreach ($actions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="f_type">Record type</label>
                    <select id="f_type" class="form-select form-select-sm">
                        <option value="">Any record</option>
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="y-log-reset">
                    <button type="button" id="f_reset" class="btn btn-sm btn-light"><i class="ti ti-x me-1"></i>Clear</button>
                </div>
            </form>

            {{-- Filters that come from links (a record's history, one person, one IP, one request) --}}
            <div id="logChips" class="y-log-chips" aria-live="polite"></div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100" id="activityTable">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Who</th>
                            <th>Action</th>
                            <th>Record</th>
                            <th>Change</th>
                            <th>IP</th>
                            <th class="text-end"><span class="visually-hidden">Details</span></th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const URL_KEYS = ['range', 'from', 'to', 'actor', 'source', 'action', 'type', 'record', 'ip', 'request'];
            const CHIP_LABELS = { record: 'Record #', ip: 'IP ', request: 'One action ', actor: 'Person ' };
            const params = new URLSearchParams(location.search);
            const state = {};
            URL_KEYS.forEach((k) => { if (params.get(k)) state[k] = params.get(k); });
            if (!state.range) state.range = (state.record || state.request || state.ip || state.actor) ? 'all' : '30d';

            const ymd = (d) => d.toISOString().slice(0, 10);
            function dates() {
                const today = new Date();
                const back = (n) => { const d = new Date(); d.setDate(d.getDate() - n); return ymd(d); };
                switch (state.range) {
                    case 'today': return { from: ymd(today), to: '' };
                    case '7d': return { from: back(6), to: '' };
                    case '30d': return { from: back(29), to: '' };
                    case '90d': return { from: back(89), to: '' };
                    case 'custom': return { from: state.from || '', to: state.to || '' };
                    default: return { from: '', to: '' };
                }
            }

            // Selects show the state; a person picked by link who is not in the staff list stays a chip.
            function paint() {
                $('#f_range').val(state.range);
                $('.y-log-dates').toggleClass('d-none', state.range !== 'custom');
                $('#f_from').val(state.from || '');
                $('#f_to').val(state.to || '');
                ['source', 'action', 'type'].forEach((k) => $('#f_' + k).val(state[k] || ''));
                const actorInList = !state.actor || $('#f_actor option[value="' + state.actor + '"]').length;
                $('#f_actor').val(actorInList ? (state.actor || '') : '');

                const chips = [];
                ['record', 'ip', 'request'].concat(actorInList ? [] : ['actor']).forEach((k) => {
                    if (!state[k]) return;
                    let text = CHIP_LABELS[k] + state[k];
                    if (k === 'record') text = (state.type ? $('#f_type option[value="' + state.type + '"]').text() || state.type : 'Record') + ' #' + state.record + ' history';
                    if (k === 'request') text = 'Everything done in one action';
                    if (k === 'actor') text = (state.actor.startsWith('user:') ? 'App user #' : 'Staff #') + state.actor.split(':')[1];
                    chips.push(`<span class="y-pill y-tone-brand"><i class="ti ti-filter" aria-hidden="true"></i>${$('<span>').text(text).html()}
                        <button type="button" class="y-chip-x" data-chip="${k}" aria-label="Remove filter: ${$('<span>').text(text).html()}"><i class="ti ti-x"></i></button></span>`);
                });
                $('#logChips').html(chips.join('')).toggleClass('d-none', !chips.length);
            }

            function sync() {
                const q = new URLSearchParams();
                URL_KEYS.forEach((k) => { if (state[k] && !(k === 'range' && state[k] === '30d')) q.set(k, state[k]); });
                if (state.range !== 'custom') { q.delete('from'); q.delete('to'); }
                history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
            }

            const table = $('#activityTable').DataTable({
                processing: true,
                serverSide: true,
                order: [[0, 'desc']],
                pageLength: 25,
                language: { searchPlaceholder: 'Name, IP or #id', emptyTable: 'Nothing was logged for these filters.' },
                ajax: {
                    url: "{{ route('backend.activity-logs.datatable') }}",
                    data: (d) => {
                        const range = dates();
                        Object.assign(d, { from: range.from, to: range.to });
                        ['actor', 'source', 'action', 'type', 'record', 'ip', 'request'].forEach((k) => { d[k] = state[k] || ''; });
                    },
                    error: (xhr) => toastr.error(xhr.responseJSON?.message || 'Could not load the log.'),
                },
                columns: [
                    { data: 'when', name: 'id', searchable: false },
                    { data: 'who', orderable: false, searchable: false },
                    { data: 'what', orderable: false, searchable: false },
                    { data: 'record', orderable: false, searchable: false },
                    { data: 'summary', orderable: false, searchable: false, className: 'y-log-summary' },
                    { data: 'ip', orderable: false, searchable: false, className: 'text-nowrap' },
                    { data: 'view', orderable: false, searchable: false, className: 'text-end' },
                ],
            });

            function reload() { paint(); sync(); table.ajax.reload(); }

            $('#f_range').on('change', function() {
                state.range = this.value;
                if (state.range === 'custom' && !state.from) state.from = ymd(new Date(Date.now() - 6 * 864e5));
                reload();
            });
            $('#f_from, #f_to').on('change', function() { state[this.id.slice(2)] = this.value; reload(); });
            $('#f_actor, #f_source, #f_action, #f_type').on('change', function() {
                const key = this.id.slice(2);
                state[key] = this.value;
                if (key === 'type') delete state.record; // a record id only means something with its type
                reload();
            });
            $('#logChips').on('click', '.y-chip-x', function() {
                const key = $(this).data('chip');
                delete state[key];
                if (key === 'record') delete state.type;
                reload();
            });
            $('#f_reset').on('click', function() {
                URL_KEYS.forEach((k) => delete state[k]);
                state.range = '30d';
                table.search('');
                reload();
            });

            // Details open in the shared modal; links inside it can re-filter this page.
            $(document).on('click', '.y-log-view', function() {
                const url = "{{ route('backend.activity-logs.show', ':id') }}".replace(':id', $(this).data('id'));
                $('#crudTitle').text('Activity log entry');
                $('#crudBody').html('<div class="text-center p-5"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading</span></div></div>');
                $('#crudModal .modal-dialog').removeClass('modal-sm modal-lg modal-xl').addClass('modal-xl');
                $('#crudForm button[type="submit"]').hide();
                $('#crudModal').modal('show');
                $.get(url).done((html) => $('#crudBody').html(html))
                    .fail(() => $('#crudBody').html('<p class="y-muted p-4 mb-0">Could not load this entry.</p>'));
            });
            $('#crudModal').on('hidden.bs.modal', () => $('#crudForm button[type="submit"]').show());

            paint();
        });
    </script>
@endpush
