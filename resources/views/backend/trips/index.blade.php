@extends('layouts.backend')

@section('title', 'All trips')

@section('content')
    <x-admin.page-head icon="calendar-time" title="All trips"
        subtitle="Every trip of every bus. Open a bus's timetable to add, copy or change its trips.">
        <a href="{{ route('backend.buses.index') }}" class="btn btn-light"><i class="ti ti-arrow-left me-1"></i>Buses</a>
    </x-admin.page-head>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="dataTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Bus</th>
                            <th>Time</th>
                            <th>Route</th>
                            <th>Runs</th>
                            <th>Status</th>
                            <th><span class="visually-hidden">Open</span></th>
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
            $('#dataTable').DataTable({
                processing: true,
                serverSide: true,
                ajax: { url: "{{ route('backend.trips.datatable') }}" },
                columns: [
                    { data: 'DT_RowIndex', orderable: false, searchable: false },
                    { data: 'bus_label', className: 'fw-semibold' },
                    { data: 'time', className: 'text-nowrap' },
                    { data: 'route_label' },
                    { data: 'days_label', className: 'text-nowrap' },
                    { data: 'status_pill', orderable: false, searchable: false },
                    { data: 'action', orderable: false, searchable: false },
                ],
            });
        });
    </script>
@endpush
