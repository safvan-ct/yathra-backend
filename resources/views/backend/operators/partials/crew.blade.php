{{-- Crew tab (loaded by AJAX). Phones masked; edit leaves the phone unchanged unless a new one is typed. --}}
<div class="y-op-tab-head">
    <p class="y-section-sub mb-0">Drivers, conductors and cleaners of this operator. Assign them to buses on the Buses tab.</p>
    <button type="button" class="btn btn-sm btn-primary" data-op-form="crew_add"><i class="ti ti-plus me-1"></i>Add crew</button>
</div>
@if ($crew->isEmpty())
    <p class="y-muted py-4 text-center mb-0">No crew yet.</p>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th>Name</th><th>Role</th><th>Bus</th><th>Status</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
                @foreach ($crew as $member)
                    <tr>
                        <td>
                            <div class="y-cell"><span>{{ $member->name }}</span>
                                <span class="y-muted">{{ $member->phone ? \App\Services\SecurityEventService::mask($member->phone) : 'No phone' }}</span></div>
                        </td>
                        <td>{{ $member->role }}</td>
                        <td>{{ $member->bus ? $member->bus->bus_name . ' · ' . $member->bus->bus_number : '—' }}</td>
                        <td>
                            @if ($member->is_active)
                                <span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>On duty</span>
                            @else
                                <span class="y-pill y-tone-bad"><i class="ti ti-circle-x"></i>Off</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-light-primary" data-op-form="crew_edit" data-id="{{ $member->id }}"
                                    data-label="{{ $member->name }}" data-values='@json(['name' => $member->name, 'role' => $member->role, 'is_active' => $member->is_active])'
                                    title="Edit" aria-label="Edit {{ $member->name }}"><i class="ti ti-edit"></i></button>
                                <button type="button" class="btn btn-sm btn-light-danger" data-op-delete="{{ route('backend.operators.crew.destroy', [$operatorId, $member->id]) }}"
                                    data-title="Remove {{ $member->name }} from the crew?" data-tab="crew"
                                    title="Remove" aria-label="Remove {{ $member->name }}"><i class="ti ti-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
