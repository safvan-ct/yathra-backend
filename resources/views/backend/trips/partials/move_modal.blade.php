{{-- A Government bus: its trips become one schedule of a depot. Passengers notice nothing. --}}
<div class="modal fade" id="moveModal" tabindex="-1" aria-labelledby="moveTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="moveForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="moveTitle">Move these trips to a depot</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="y-muted">They become one schedule with {{ $bus->bus_number }} as the usual bus. The depot's staff can then change them. Passengers see the same trips.</p>
                <input type="hidden" name="bus_id" value="{{ $bus->id }}">
                <div class="mb-3">
                    <label for="move_depot" class="form-label">Depot</label>
                    <select class="form-select" name="depot_id" id="move_depot">
                        @foreach ($depots as $depot)
                            <option value="{{ $depot->id }}">{{ $depot->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="move_name" class="form-label">Schedule name</label>
                    <input type="text" class="form-control" name="name" id="move_name" maxlength="55" value="Schedule {{ $bus->bus_number }}">
                </div>
                <div>
                    <label for="move_service" class="form-label">Service type</label>
                    <select class="form-select" name="service_type" id="move_service">
                        @foreach (App\Models\Trip::SERVICE_TYPES as $type)
                            <option>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Move trips</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script>
        $('#moveForm').on('submit', function(e) {
            e.preventDefault();
            const $btn = $(this).find('[type=submit]').prop('disabled', true);
            $.ajax({ url: @json(route('backend.schedules.from-bus')), method: 'POST', data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': document.querySelector("meta[name='csrf-token']").content, Accept: 'application/json' } })
                .done((res) => { location.href = res.redirect; })
                .fail((xhr) => { toastr.error(xhr.responseJSON?.message || 'Could not move the trips.'); $btn.prop('disabled', false); });
        });
    </script>
@endpush
