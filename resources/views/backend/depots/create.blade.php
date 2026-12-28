@extends('layouts.backend')

@section('title', 'New depot')
@section('crumb_section', 'Depots')

@php
    $staff    = auth('staff')->user();
    $canLogin = $staff && ($staff->hasRole('admin') || $staff->hasRole('developer'));
@endphp

@section('content')
    <a href="{{ route('backend.depots.index') }}" class="y-back-link"><i class="ti ti-arrow-left" aria-hidden="true"></i> All depots</a>

    <x-admin.page-head icon="building-warehouse" title="New depot"
        subtitle="Add the depot, give its staff Yathra Fleet logins, and pick its home buses. Only the details are required.">
    </x-admin.page-head>

    <form id="newDepot" novalidate>
        {{-- 1. Details --}}
        <section class="card border-0 shadow-sm mb-3" aria-labelledby="step1">
            <div class="card-body">
                <h2 class="y-step" id="step1"><span>1</span>Details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">Depot name</label>
                        <input type="text" class="form-control" id="name" name="name" required maxlength="100" placeholder="Mannarkkad">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="code">Code <span class="y-muted">(optional)</span></label>
                        <input type="text" class="form-control" id="code" name="code" maxlength="10">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="phone">Office phone <span class="y-muted">(optional)</span></label>
                        <input type="tel" class="form-control" id="phone" name="phone" maxlength="20">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="operator_id">Operator</label>
                        <select class="form-select" id="operator_id" name="operator_id" required>
                            @foreach ($operators as $operator)
                                <option value="{{ $operator->id }}">{{ $operator->name }}</option>
                            @endforeach
                        </select>
                        @if ($operators->isEmpty())
                            <div class="form-text">There is no active Government operator yet. Add one under Operators first.</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="station_id">Station</label>
                        <select id="station_id" name="station_id" required></select>
                        <div class="form-text">Staff see every Government bus trip that passes this station or a stop inside it.</div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. Staff logins --}}
        <section class="card border-0 shadow-sm mb-3" aria-labelledby="step2">
            <div class="card-body">
                <h2 class="y-step" id="step2"><span>2</span>Staff logins <span class="y-muted fw-normal">(optional)</span></h2>
                @if ($canLogin)
                    <p class="y-section-sub">Each person signs in to Yathra Fleet with their phone and a PIN. New logins get a 6-digit PIN, shown once after saving.</p>
                    <div id="staffRows"></div>
                    <button type="button" class="btn btn-light btn-sm" id="addStaff"><i class="ti ti-plus me-1"></i>Add a person</button>
                    <div class="y-form-panel-note y-tone-warn mt-3"><i class="ti ti-alert-triangle" aria-hidden="true"></i>
                        <span>Call each person through the depot office first: they can change what passengers see for this depot's trips. A bus owner or staff of another depot cannot be added.</span></div>
                @else
                    <p class="y-muted small mb-0">Only admins and developers can set up staff logins. Save the depot, then ask one of them.</p>
                @endif
            </div>
        </section>

        {{-- 3. Buses --}}
        <section class="card border-0 shadow-sm mb-3" aria-labelledby="step3">
            <div class="card-body">
                <h2 class="y-step" id="step3"><span>3</span>Home buses <span class="y-muted fw-normal">(optional)</span></h2>
                <label class="form-label" for="bus_ids">Buses of the chosen operator</label>
                <select multiple id="bus_ids"></select>
                <div class="form-text">Type a name or number. A bus already at another depot moves here. Its schedules and trips do not change.</div>
                <div id="busWarn" class="mt-3"></div>
            </div>
        </section>

        <div class="y-form-actions">
            <a href="{{ route('backend.depots.index') }}" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-primary" id="saveDepot"><i class="ti ti-check me-1"></i>Create depot</button>
        </div>
    </form>

    {{-- One-time PINs, then on to the depot page --}}
    <div class="modal fade" id="pinModal" tabindex="-1" aria-labelledby="pinModalTitle" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body p-4">
                    <div class="text-center">
                        <span class="y-stat-icon y-tone-warn mb-3" aria-hidden="true"><i class="ti ti-key"></i></span>
                        <h5 id="pinModalTitle" class="mb-3">Yathra Fleet logins</h5>
                    </div>
                    <table class="table align-middle mb-2">
                        <thead><tr><th>Person</th><th>PIN</th><th><span class="visually-hidden">Copy</span></th></tr></thead>
                        <tbody id="pinRows"></tbody>
                    </table>
                    <p class="small mb-0">Give each PIN to that person now. <strong>They are not shown again</strong>; use Reset PIN on the depot page if one is lost.</p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Open the depot</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const csrf = document.querySelector("meta[name='csrf-token']").content;
            const esc = (s) => $('<div>').text(s ?? '').html();
            let redirect = null;

            // Station (remote search, same as the depot form).
            CRUD.initAjaxChoices(document.getElementById('station_id'), "{{ route('backend.stations.search') }}", 'Search station...');

            // ---------- staff rows ----------
            let rowNo = 0;
            function addStaffRow() {
                const n = ++rowNo;
                const $row = $(`<fieldset class="y-form-panel mb-3" data-staff-row>
                    <legend class="visually-hidden">Person ${n}</legend>
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label" for="s_mode_${n}">Login</label>
                            <select class="form-select" id="s_mode_${n}" data-f="mode">
                                <option value="new">Create a new login</option>
                                <option value="link">Link an existing account</option>
                            </select>
                        </div>
                        <div class="col-md-4" data-name-wrap>
                            <label class="form-label" for="s_name_${n}">Name</label>
                            <input type="text" class="form-control" id="s_name_${n}" data-f="name" maxlength="100">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="s_phone_${n}">Mobile number</label>
                            <input type="tel" class="form-control" id="s_phone_${n}" data-f="phone" maxlength="14" inputmode="numeric" placeholder="10 digits">
                        </div>
                        <div class="col-md-1 text-end">
                            <button type="button" class="btn btn-light-danger btn-sm" data-remove-row title="Remove this person" aria-label="Remove person ${n}"><i class="ti ti-x"></i></button>
                        </div>
                    </div>
                </fieldset>`);
                $row.find('[data-f="mode"]').on('change', function() { $row.find('[data-name-wrap]').toggleClass('d-none', this.value !== 'new'); });
                $('#staffRows').append($row);
                $row.find('[data-f="name"]').trigger('focus');
            }
            $('#addStaff').on('click', addStaffRow);
            $(document).on('click', '[data-remove-row]', function() { $(this).closest('[data-staff-row]').remove(); });

            // ---------- buses of the chosen operator ----------
            const el = document.getElementById('bus_ids');
            const busChoice = new Choices(el, { removeItemButton: true, searchResultLimit: 30, placeholderValue: 'Search buses…', itemSelectText: '', shouldSort: false });
            const elsewhere = {};
            const load = (q = '') => {
                const operator = $('#operator_id').val();
                if (!operator) return;
                $.getJSON("{{ route('backend.depots.bus-candidates') }}", { q, operator_id: operator }).done((list) => {
                    list.forEach((b) => { elsewhere[b.value] = b.customProperties?.elsewhere; });
                    busChoice.setChoices(list, 'value', 'label', true);
                });
            };
            let timer;
            el.addEventListener('search', (ev) => { clearTimeout(timer); timer = setTimeout(() => load(ev.detail.value), 300); });
            el.addEventListener('change', () => {
                const n = busChoice.getValue(true).filter((v) => elsewhere[v]).length;
                $('#busWarn').html(n ? `<div class="y-form-panel-note y-tone-warn"><i class="ti ti-alert-triangle" aria-hidden="true"></i><span>${n} of the picked buses are now at another depot. They move to this one.</span></div>` : '');
            });
            $('#operator_id').on('change', () => { busChoice.removeActiveItems(); $('#busWarn').empty(); load(); });
            load();

            // ---------- save ----------
            $('#newDepot').on('submit', function(e) {
                e.preventDefault();
                const staff = $('[data-staff-row]').map(function() {
                    const $r = $(this);
                    const mode = $r.find('[data-f="mode"]').val();
                    return { mode, name: mode === 'new' ? $r.find('[data-f="name"]').val() : undefined, phone: $r.find('[data-f="phone"]').val() };
                }).get().filter((s) => s.phone || s.name);
                const data = {
                    name: $('#name').val(), code: $('#code').val() || null, phone: $('#phone').val() || null,
                    operator_id: $('#operator_id').val(), station_id: $('#station_id').val(),
                    staff, bus_ids: busChoice.getValue(true),
                };
                $('#saveDepot').prop('disabled', true);
                $.ajax({ url: "{{ route('backend.depots.store-full') }}", method: 'POST', data: JSON.stringify(data), contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } })
                    .done((res) => {
                        toastr.success(res.message);
                        if (res.skipped?.length) toastr.warning('Not added: ' + res.skipped.join('; '));
                        redirect = res.redirect;
                        if (!res.pins?.length) return (location.href = redirect);
                        $('#pinRows').html(res.pins.map((p, i) => `<tr><td><div class="y-cell"><span>${esc(p.name)}</span><span class="y-muted">${esc(p.phone)}</span></div></td>
                            <td><span class="y-pin d-inline-block fs-5" data-pin>${esc(p.pin)}</span></td>
                            <td class="text-end"><button type="button" class="btn btn-light btn-sm" data-copy="${i}" aria-label="Copy PIN of ${esc(p.name)}"><i class="ti ti-copy"></i></button></td></tr>`).join(''));
                        bootstrap.Modal.getOrCreateInstance('#pinModal').show();
                    })
                    .fail((xhr) => {
                        const errors = xhr.responseJSON?.errors;
                        toastr.error(errors ? Object.values(errors)[0][0] : (xhr.responseJSON?.message || 'Could not save.'));
                        $('#saveDepot').prop('disabled', false);
                    });
            });

            $(document).on('click', '[data-copy]', function() {
                const pin = $(this).closest('tr').find('[data-pin]').text();
                navigator.clipboard?.writeText(pin).then(() => toastr.success('PIN copied.'));
            });
            $('#pinModal').on('hidden.bs.modal', () => { $('#pinRows').empty(); if (redirect) location.href = redirect; });
        });
    </script>
@endpush
