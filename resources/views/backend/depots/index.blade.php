@extends('layouts.backend')

@section('title', 'Depots')

@section('content')
    <x-admin.page-head icon="building-warehouse" title="Depots"
        subtitle="Depots of Government operators, their station, and who signs in to Yathra Fleet for them.">
        <a class="btn btn-primary shadow-sm rounded-pill px-4" href="{{ route('backend.depots.create') }}">
            <i class="ti ti-plus me-1"></i> Add Depot
        </a>
    </x-admin.page-head>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="dataTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Depot</th>
                            <th>Code</th>
                            <th>Operator</th>
                            <th>Station</th>
                            <th>Staff</th>
                            <th>Buses</th>
                            <th>Schedules</th>
                            <th>In use</th>
                            <th>Actions</th>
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
            CRUD.setResource('depots', 'lg');
            const plain = { orderable: false, searchable: false };
            $('#dataTable').DataTable({
                processing: true,
                serverSide: true,
                ajax: { url: "{{ route('backend.depots.datatable') }}" },
                order: [[1, 'asc']],
                columns: [
                    { data: 'DT_RowIndex', ...plain },
                    { data: 'name' },
                    { data: 'code', defaultContent: '' },
                    { data: 'operator_name', name: 'operator.name', orderable: false },
                    { data: 'station_name', name: 'station.name', orderable: false },
                    { data: 'staff_count', searchable: false },
                    { data: 'buses_count', searchable: false },
                    { data: 'schedules_count', searchable: false },
                    { data: 'status', ...plain },
                    { data: 'action', ...plain },
                ],
            });
        });
    </script>
@endpush
