@extends('layouts.backend')

@section('content')
    <x-admin.page-head icon="map-pin" title="Stations"
        subtitle="Bus stands and stops that routes pass through. Filter by city on the right.">
        <div class="selectFilter">
            <select class="form-control" id="getFilter">
                <option value="">All Cities</option>
            </select>
        </div>
            <button class="btn btn-outline-primary shadow-sm rounded-pill px-4" data-bs-toggle="modal"
                data-bs-target="#importModal">
                <i class="ti ti-file-import me-1"></i>Bulk Import
            </button>
            <button class="btn btn-primary btn-action-add shadow-sm rounded-pill px-4" onclick="CRUD.open()">
                <i class="ti ti-plus me-1"></i>Add Station
            </button>
    </x-admin.page-head>

    <div class="row">
        <div class="col-sm-12">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover table-custom" id="dataTable">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Station</th>
                                    <th>Local Name</th>
                                    <th>City</th>
                                    <th>Coordinates</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Import Modal --}}
    <div class="modal fade" id="importModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Bulk Import Stations</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="{{ route('backend.stations.import') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body">
                        <div class="alert alert-warning small border-0 shadow-none">
                            <i class="ti ti-alert-circle me-1"></i>Upload a CSV file with headers: <strong>name, local_name,
                                city_id, latitude, longitude</strong>.
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Select CSV File</label>
                            <input type="file" name="file" class="form-control" accept=".csv" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary px-4">Upload & Preview</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            CRUD.setResource('stations');
            const table = CRUD.loadDataTable([{
                    data: 'DT_RowIndex',
                    name: 'DT_RowIndex',
                    orderable: false,
                    searchable: false
                },
                {
                    data: 'name',
                    name: 'name',
                    className: 'fw-bold text-dark'
                },
                {
                    data: 'local_name',
                    name: 'local_name'
                },
                {
                    data: 'city_name',
                    name: 'city_name',
                    render: (data) =>
                        `<span class="badge bg-light-info text-info rounded-pill px-3">${data}</span>`
                },
                {
                    data: 'id',
                    render: (data, type, row) => {
                        if (row.latitude && row.longitude) {
                            return `<small class="text-muted">${row.latitude}, ${row.longitude}</small>`;
                        }
                        return '<small class="text-muted">No coords</small>';
                    }
                },
                CRUD.columnToggleStatus('is_active'),
                CRUD.columnActions()
            ]);

            if (typeof Choices !== 'undefined') {
                const el = document.getElementById('getFilter');
                if (el) {
                    CRUD.initAjaxChoices(el, "{{ route('backend.cities.search') }}", "Search city...");
                    el.addEventListener('change', function() {
                        table.ajax.reload();
                    });
                }
            }
        });
    </script>
@endpush
