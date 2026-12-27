@extends('layouts.backend')

@section('title', 'Removed buses & trips')

@section('content')
    <x-admin.page-head icon="trash" title="Removed buses & trips"
        subtitle="Buses and trips removed by fleet owners or staff. Restore brings them back to search and timetables.">
        <select id="operatorFilter" class="form-select form-select-sm y-head-filter" aria-label="Filter by operator">
            <option value="">All operators</option>
            @foreach ($operators as $operator)
                <option value="{{ $operator->id }}">{{ $operator->name }}</option>
            @endforeach
        </select>
    </x-admin.page-head>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <ul class="nav nav-tabs mb-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-buses" data-bs-toggle="tab" data-bs-target="#pane-buses" type="button" role="tab"
                        aria-controls="pane-buses" aria-selected="true"><i class="ti ti-bus me-1" aria-hidden="true"></i>Buses</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-trips" data-bs-toggle="tab" data-bs-target="#pane-trips" type="button" role="tab"
                        aria-controls="pane-trips" aria-selected="false"><i class="ti ti-clock me-1" aria-hidden="true"></i>Trips</button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="pane-buses" role="tabpanel" aria-labelledby="tab-buses">
                    <p class="y-section-sub">Restoring a bus also brings back the trips that were removed with it. Crew and replacement-bus entries are not brought back.</p>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="removedBuses">
                            <thead>
                                <tr>
                                    <th>Bus</th>
                                    <th>Operator</th>
                                    <th>Removed</th>
                                    <th class="text-center" title="Trips removed together with the bus">Trips</th>
                                    <th class="text-end"><span class="visually-hidden">Action</span></th>
                                    <th>Number</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="pane-trips" role="tabpanel" aria-labelledby="tab-trips">
                    <p class="y-section-sub">Trips removed on their own, or with their bus. A trip whose bus is removed comes back when you restore the bus.</p>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="removedTrips">
                            <thead>
                                <tr>
                                    <th>Bus</th>
                                    <th>Trip</th>
                                    <th>Removed</th>
                                    <th class="text-end"><span class="visually-hidden">Action</span></th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const csrf = document.querySelector("meta[name='csrf-token']").content;
            const operator = () => $('#operatorFilter').val();
            const plain = { orderable: false, searchable: false };

            const buses = $('#removedBuses').DataTable({
                processing: true,
                serverSide: true,
                order: [[2, "desc"]],
                language: { searchPlaceholder: "Bus name or number" },
                ajax: { url: "{{ route('backend.removed.buses') }}", data: (d) => { d.operator_id = operator(); } },
                columns: [
                    { data: "bus", name: "bus_name" },
                    { data: "operator_name", ...plain },
                    { data: "removed", name: "deleted_at", searchable: false },
                    { data: "trips_with_it", ...plain, className: "text-center" },
                    { data: "action", ...plain, className: "text-end" },
                    { data: "bus_number", name: "bus_number", visible: false, orderable: false },
                ],
            });

            const trips = $('#removedTrips').DataTable({
                processing: true,
                serverSide: true,
                searching: false,
                order: [[2, "desc"]],
                ajax: { url: "{{ route('backend.removed.trips') }}", data: (d) => { d.operator_id = operator(); } },
                columns: [
                    { data: "bus_label", ...plain },
                    { data: "trip", name: "departure_time", searchable: false },
                    { data: "removed", name: "deleted_at", searchable: false },
                    { data: "action", ...plain, className: "text-end" },
                ],
            });

            $('#operatorFilter').on('change', () => { buses.ajax.reload(); trips.ajax.reload(); });
            // A table drawn in a hidden tab needs its column widths fixed when shown.
            $('button[data-bs-toggle="tab"]').on('shown.bs.tab', () => { buses.columns.adjust(); trips.columns.adjust(); });

            $(document).on('click', '[data-restore]', async function() {
                const $btn = $(this);
                let message = 'It shows in search and the timetable again.';
                if ($btn.data('kind') === 'bus') {
                    const count = buses.row($btn.closest('tr')).data()?.trips_with_it ?? 0;
                    message = count
                        ? `${count} ${count === 1 ? 'trip' : 'trips'} removed with it come back too. Crew is not reassigned.`
                        : 'No trips were removed with it. Crew is not reassigned.';
                }

                const sure = await YDialog.confirm({
                    title: $btn.data('title'), message, confirmText: 'Restore', tone: 'brand', icon: 'arrow-back-up',
                });
                if (!sure) return;

                $btn.prop('disabled', true);
                $.ajax({ url: $btn.data('restore'), method: 'PATCH', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } })
                    .done((res) => { toastr.success(res.message); buses.ajax.reload(null, false); trips.ajax.reload(null, false); })
                    .fail((xhr) => { toastr.error(xhr.responseJSON?.message || 'Could not restore.'); $btn.prop('disabled', false); });
            });
        });
    </script>
@endpush
