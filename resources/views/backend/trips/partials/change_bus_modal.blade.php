{{-- Change bus: hand picked weekly trips to another bus of the same operator (not for Government buses). --}}
<div class="modal fade" id="changeBusModal" tabindex="-1" aria-labelledby="changeBusTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" id="changeBusForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="changeBusTitle">Change bus</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="cb_to" class="form-label">Move to bus</label>
                    <select class="form-select" id="cb_to" name="to_bus_id" required></select>
                    <div class="form-text" id="cb_none" hidden>{{ $bus->operator?->name ?? 'This operator' }} has no other bus in use. Add one under Buses first.</div>
                </div>

                <fieldset>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <legend class="form-label mb-0 fs-6">Trips to move <span class="y-muted" id="cb_count"></span></legend>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="cb_all">
                            <label class="form-check-label" for="cb_all">Select all</label>
                        </div>
                    </div>
                    <div id="cb_trips" class="y-form-panel p-2"></div>
                </fieldset>

                <div class="y-form-panel-note y-tone-info mt-3"><i class="ti ti-info-circle" aria-hidden="true"></i>
                    <span>Each trip keeps its route, times, days and history. Trips that would clash with a trip of the new bus stay on {{ $bus->bus_name }}.</span></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="cb_submit">Move trips</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        $(function() {
            const FROM = {{ $bus->id }};
            const esc = (s) => $('<div>').text(s ?? '').html();
            const modal = () => bootstrap.Modal.getOrCreateInstance('#changeBusModal');
            let busesLoaded = false;

            function count() {
                const all = $('#cb_trips input').length, on = $('#cb_trips input:checked').length;
                $('#cb_count').text(`(${on} of ${all})`);
                $('#cb_all').prop('checked', all > 0 && on === all).prop('indeterminate', on > 0 && on < all);
                $('#cb_submit').prop('disabled', !on || !$('#cb_to').val());
            }

            function loadBuses() {
                if (busesLoaded) return $.Deferred().resolve().promise();
                return $.getJSON(@json(route('backend.trips.other-buses', $bus->id))).done((list) => {
                    busesLoaded = true;
                    $('#cb_to').html('<option value="">Pick a bus</option>' + list.map((b) => `<option value="${esc(b.value)}">${esc(b.label)}</option>`).join(''))
                        .prop('disabled', !list.length);
                    $('#cb_none').prop('hidden', list.length > 0);
                });
            }

            // From the header (nothing ticked) or a trip row (that trip ticked).
            $(document).on('click', '.trip-change-bus', function() {
                const only = $(this).data('id');
                const rows = $('#tripList [data-movable]').map(function() {
                    const id = $(this).data('trip');
                    return `<div class="form-check py-1"><input class="form-check-input" type="checkbox" name="trip_ids[]" value="${id}" id="cb_t${id}" ${only == id ? 'checked' : ''}>
                        <label class="form-check-label" for="cb_t${id}">${esc($(this).data('movable'))}</label></div>`;
                }).get();
                $('#cb_trips').html(rows.join('') || '<p class="y-muted mb-0">This bus has no trip that can move.</p>');
                $('#changeBusTitle').text(only ? 'Change bus of one trip' : 'Change bus');
                loadBuses().always(count);
                modal().show();
            });
            $('#cb_trips').on('change', 'input', count);
            $('#cb_to').on('change', count);
            $('#cb_all').on('change', function() { $('#cb_trips input').prop('checked', this.checked); count(); });

            $('#changeBusForm').on('submit', function(e) {
                e.preventDefault();
                const data = { bus_id: FROM, to_bus_id: $('#cb_to').val(), trip_ids: $('#cb_trips input:checked').map((_, el) => el.value).get() };
                $('#cb_submit').prop('disabled', true);
                $.ajax({ url: @json(route('backend.trips.change-bus')), method: 'POST', data: JSON.stringify(data), contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': document.querySelector("meta[name='csrf-token']").content, Accept: 'application/json' } })
                    .done((res) => {
                        modal().hide();
                        toastr.success(res.message);
                        if (res.skipped?.length) toastr.warning('Not moved: ' + res.skipped.join('; '));
                        busesLoaded = false; // trip counts changed
                        $(document).trigger('trips:changed');
                    })
                    .fail((xhr) => {
                        const res = xhr.responseJSON || {};
                        const errors = res.errors;
                        toastr.error(res.skipped?.length ? 'Not moved: ' + res.skipped.join('; ') : (errors ? Object.values(errors)[0][0] : (res.message || 'Could not move the trips.')));
                        count();
                    });
            });
        });
    </script>
@endpush
