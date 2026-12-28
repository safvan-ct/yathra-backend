@extends('layouts.backend')

@section('title', 'New operator')
@section('crumb_section', 'Operators')

@php
    $staff    = auth('staff')->user();
    $canLogin = $staff && ($staff->hasRole('admin') || $staff->hasRole('developer'));
@endphp

@section('content')
    <a href="{{ route('backend.operators.index') }}" class="y-back-link"><i class="ti ti-arrow-left" aria-hidden="true"></i> All operators</a>

    <x-admin.page-head icon="building-community" title="New operator"
        subtitle="Add the company, give its owner a Yathra Fleet login, and move its buses in. Only the details are required.">
    </x-admin.page-head>

    <form id="newOperator" novalidate>
        {{-- 1. Details --}}
        <section class="card border-0 shadow-sm mb-3" aria-labelledby="step1">
            <div class="card-body">
                <h2 class="y-step" id="step1"><span>1</span>Details</h2>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">Operator name</label>
                        <input type="text" class="form-control" id="name" name="name" required maxlength="255">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="type">Type</label>
                        <select class="form-select" id="type" name="type">
                            <option value="Private">Private</option>
                            <option value="Government">Government</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="phone">Office phone</label>
                        <input type="tel" class="form-control" id="phone" name="phone" required maxlength="20">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email (optional)</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="255">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="address">Address (optional)</label>
                        <input type="text" class="form-control" id="address" name="address" maxlength="1000">
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="is_public" name="is_public" aria-describedby="is_public_help">
                            <label class="form-check-label" for="is_public">Show contact details in the app</label>
                        </div>
                        <div class="form-text" id="is_public_help">When off, passengers see only the name and type. Its buses still show in search.</div>
                    </div>
                </div>
            </div>
        </section>

        {{-- 2. Owner login --}}
        <section class="card border-0 shadow-sm mb-3" aria-labelledby="step2">
            <div class="card-body">
                <h2 class="y-step" id="step2"><span>2</span>Owner login <span class="y-muted fw-normal">(optional)</span></h2>
                <div id="ownerGov" class="y-form-panel-note y-tone-info d-none"><i class="ti ti-info-circle" aria-hidden="true"></i>
                    <span>Government operators have no single owner. Depot staff get their logins on the Depots page.</span></div>
                @if ($canLogin)
                    <div id="ownerBox">
                        <div class="y-choice-row" role="radiogroup" aria-label="Owner login">
                            <label class="y-choice"><input type="radio" name="owner_mode" value="none" checked><span><strong>Later</strong><small>Set it up from the operator page.</small></span></label>
                            <label class="y-choice"><input type="radio" name="owner_mode" value="new"><span><strong>Create a new login</strong><small>A 6-digit PIN is made and shown once.</small></span></label>
                            <label class="y-choice"><input type="radio" name="owner_mode" value="link"><span><strong>Link an existing account</strong><small>The owner already signed up in Yathra.</small></span></label>
                        </div>
                        <div class="row g-3 mt-1 d-none" id="ownerFields">
                            <div class="col-md-6" id="ownerNameWrap">
                                <label class="form-label" for="owner_name">Owner name</label>
                                <input type="text" class="form-control" id="owner_name" name="owner_name" maxlength="100">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="owner_phone">Owner's mobile number (their login)</label>
                                <input type="tel" class="form-control" id="owner_phone" name="owner_phone" maxlength="14" inputmode="numeric" placeholder="10 digits">
                            </div>
                            <div class="col-12">
                                <div class="y-form-panel-note y-tone-warn"><i class="ti ti-alert-triangle" aria-hidden="true"></i>
                                    <span>Call the owner on this number first. This login can change every bus, trip, crew member and paper of the operator.</span></div>
                            </div>
                        </div>
                    </div>
                @else
                    <p class="y-muted small mb-0">Only admins and developers can set up owner logins. Save the operator, then ask one of them.</p>
                    <input type="hidden" name="owner_mode" value="none">
                @endif
            </div>
        </section>

        {{-- 3. Buses --}}
        <section class="card border-0 shadow-sm mb-3" aria-labelledby="step3">
            <div class="card-body">
                <h2 class="y-step" id="step3"><span>3</span>Buses <span class="y-muted fw-normal">(optional)</span></h2>
                <label class="form-label" for="bus_ids">Move these buses to the new operator</label>
                <select multiple id="bus_ids"></select>
                <div class="form-text">Type a name or number. Each bus shows the operator it is in now. Its trips move with it.</div>
                <div id="busWarn" class="mt-3"></div>
            </div>
        </section>

        <div class="y-form-actions">
            <a href="{{ route('backend.operators.index') }}" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-primary" id="saveOperator"><i class="ti ti-check me-1"></i>Create operator</button>
        </div>
    </form>

    {{-- One-time PIN, then on to the operator page --}}
    <div class="modal fade" id="pinModal" tabindex="-1" aria-labelledby="pinModalTitle" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center p-4">
                    <span class="y-stat-icon y-tone-warn mb-3" aria-hidden="true"><i class="ti ti-key"></i></span>
                    <h5 id="pinModalTitle" class="mb-1">Yathra Fleet login</h5>
                    <p class="y-muted small mb-3" id="pinFor"></p>
                    <div class="y-pin" id="pinValue" aria-live="polite"></div>
                    <button type="button" class="btn btn-light btn-sm mt-2" id="pinCopy"><i class="ti ti-copy me-1"></i>Copy</button>
                    <p class="small mt-3 mb-0">Give this PIN to the owner now. <strong>It is not shown again</strong>; use Reset PIN on the operator page if it is lost.</p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Open the operator</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const csrf = document.querySelector("meta[name='csrf-token']").content;
            let redirect = null;

            // Owner section: hidden for Government; fields follow the chosen mode.
            function paintOwner() {
                const gov = $('#type').val() === 'Government';
                $('#ownerGov').toggleClass('d-none', !gov);
                $('#ownerBox').toggleClass('d-none', gov);
                if (gov) $('input[name="owner_mode"][value="none"]').prop('checked', true);
                const mode = $('input[name="owner_mode"]:checked').val() || 'none';
                $('#ownerFields').toggleClass('d-none', mode === 'none');
                $('#ownerNameWrap').toggleClass('d-none', mode !== 'new');
            }
            $('#type, input[name="owner_mode"]').on('change', paintOwner);
            paintOwner();

            // Buses from any operator (remote search).
            const el = document.getElementById('bus_ids');
            const busChoice = new Choices(el, { removeItemButton: true, searchResultLimit: 30, placeholderValue: 'Search buses…', itemSelectText: '', shouldSort: false });
            const owned = {};
            const load = (q = '') => $.getJSON("{{ route('backend.operators.bus-candidates') }}", { q }).done((list) => {
                list.forEach((b) => { owned[b.value] = b.customProperties?.owned; });
                busChoice.setChoices(list, 'value', 'label', true);
            });
            let timer;
            el.addEventListener('search', (ev) => { clearTimeout(timer); timer = setTimeout(() => load(ev.detail.value), 300); });
            el.addEventListener('change', () => {
                const n = busChoice.getValue(true).filter((v) => owned[v]).length;
                $('#busWarn').html(n ? `<div class="y-form-panel-note y-tone-warn"><i class="ti ti-alert-triangle" aria-hidden="true"></i><span>${n} of the picked buses belong to an operator with its own owner. That owner loses them in Yathra Fleet.</span></div>` : '');
            });
            load();

            $('#newOperator').on('submit', function(e) {
                e.preventDefault();
                const mode = $('input[name="owner_mode"]:checked').val() || $('input[name="owner_mode"]').val() || 'none';
                const data = {
                    name: $('#name').val(), type: $('#type').val(), phone: $('#phone').val(),
                    email: $('#email').val() || null, address: $('#address').val() || null,
                    is_public: $('#is_public').is(':checked'), owner_mode: mode,
                    owner_name: $('#owner_name').val(), owner_phone: $('#owner_phone').val(),
                    bus_ids: busChoice.getValue(true),
                };
                $('#saveOperator').prop('disabled', true);
                $.ajax({ url: "{{ route('backend.operators.store-full') }}", method: 'POST', data: JSON.stringify(data), contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } })
                    .done((res) => {
                        toastr.success(res.message);
                        if (res.skipped?.length) toastr.warning('Not moved: ' + res.skipped.join('; '));
                        redirect = res.redirect;
                        if (!res.pin) return (location.href = redirect);
                        $('#pinFor').text(data.owner_name + ' · ' + res.phone);
                        $('#pinValue').text(res.pin);
                        bootstrap.Modal.getOrCreateInstance('#pinModal').show();
                    })
                    .fail((xhr) => {
                        const errors = xhr.responseJSON?.errors;
                        toastr.error(errors ? Object.values(errors)[0][0] : (xhr.responseJSON?.message || 'Could not save.'));
                        $('#saveOperator').prop('disabled', false);
                    });
            });

            $('#pinCopy').on('click', () => navigator.clipboard?.writeText($('#pinValue').text()).then(() => toastr.success('PIN copied.')));
            $('#pinModal').on('hidden.bs.modal', () => { $('#pinValue').text(''); if (redirect) location.href = redirect; });
        });
    </script>
@endpush
