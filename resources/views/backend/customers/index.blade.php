@extends('layouts.backend')

@section('title', 'Customers')

@section('content')
    <x-admin.page-head icon="user" title="Customers"
        subtitle="People using the Yathra app. Phone numbers are hidden; open a customer to see their details.">
        <select id="statusFilter" class="form-select form-select-sm y-head-filter" aria-label="Filter by status">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="blocked">Blocked</option>
            <option value="locked">Locked out</option>
        </select>
        <select id="trustFilter" class="form-select form-select-sm y-head-filter" aria-label="Filter by trust level">
            <option value="">All trust levels</option>
            <option value="high">High trust</option>
            <option value="medium">Medium trust</option>
            <option value="low">Low trust</option>
        </select>
        <select id="ownerFilter" class="form-select form-select-sm y-head-filter" aria-label="Filter fleet owners">
            <option value="">Everyone</option>
            <option value="1">Fleet owners only</option>
        </select>
    </x-admin.page-head>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="dataTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Trust</th>
                            <th title="Suggestions sent · approved">Suggestions</th>
                            <th>Points</th>
                            <th title="Operator this person manages in Yathra Fleet">Fleet owner of</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Last seen</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            CRUD.setResource('customers');

            const table = $('#dataTable').DataTable({
                processing: true,
                serverSide: true,
                order: [[8, 'desc']], // newest first
                language: { searchPlaceholder: 'Name or phone digits' },
                ajax: {
                    url: "{{ route('backend.customers.datatable') }}",
                    data: function(d) {
                        d.status = $('#statusFilter').val();
                        d.trust = $('#trustFilter').val();
                        d.owners = $('#ownerFilter').val();
                    }
                },
                columns: [
                    { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                    { data: 'name', name: 'name' },
                    { data: 'phone', name: 'phone', orderable: false },
                    { data: 'trust', name: 'trust_score', searchable: false },
                    { data: 'suggestions', name: 'suggestions_count', searchable: false },
                    { data: 'points', name: 'points', searchable: false },
                    { data: 'owner_of', name: 'operator_id', orderable: false, searchable: false },
                    { data: 'status', name: 'is_active', orderable: false, searchable: false },
                    { data: 'created_at', name: 'created_at', searchable: false },
                    { data: 'last_seen', name: 'last_seen', searchable: false }
                ]
            });

            $('#statusFilter, #trustFilter, #ownerFilter').on('change', () => table.ajax.reload());
        });
    </script>
@endpush
