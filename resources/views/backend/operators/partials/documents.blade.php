{{-- Papers tab (loaded by AJAX): bus papers and driver licences, soonest expiry first. --}}
@php
    $states = [
        'expired' => ['y-tone-bad', 'file-alert', 'Expired'],
        'ending'  => ['y-tone-warn', 'clock', 'Ending soon'],
        'valid'   => ['y-tone-good', 'circle-check', 'Valid'],
    ];
@endphp
<div class="y-op-tab-head">
    <p class="y-section-sub mb-0">Insurance, permit, fitness, pollution and tax of buses, and driver licences. "Ending soon" = within {{ \App\Models\FleetDocument::WARN_DAYS }} days.</p>
    <button type="button" class="btn btn-sm btn-primary" data-op-form="doc_add"><i class="ti ti-plus me-1"></i>Add paper</button>
</div>
@if ($papers->isEmpty())
    <p class="y-muted py-4 text-center mb-0">No papers added yet.</p>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th>Paper</th><th>For</th><th>Expires</th><th>State</th><th class="text-end"><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
                @foreach ($papers as $paper)
                    @php
                        [$tone, $icon, $word] = $states[$paper->state()];
                        $for = $paper->bus ? $paper->bus->bus_name . ' · ' . $paper->bus->bus_number : ($paper->crewMember->name ?? '—');
                    @endphp
                    <tr>
                        <td><div class="y-cell"><span>{{ $paper->type }}</span><span class="y-muted">{{ $paper->number ?: 'No number' }}</span></div></td>
                        <td>{{ $for }}</td>
                        <td>
                            <div class="y-cell"><span>{{ $paper->expires_on->format('d M Y') }}</span>
                                <span class="y-muted">{{ $paper->daysLeft() < 0 ? abs($paper->daysLeft()) . ' days ago' : 'in ' . $paper->daysLeft() . ' days' }}</span></div>
                        </td>
                        <td><span class="y-pill {{ $tone }}"><i class="ti ti-{{ $icon }}"></i>{{ $word }}</span></td>
                        <td class="text-end">
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-light-primary" data-op-form="doc_edit" data-id="{{ $paper->id }}"
                                    data-label="{{ $paper->type }} · {{ $for }}" data-values='@json(['number' => $paper->number, 'expires_on' => $paper->expires_on->format('Y-m-d')])'
                                    title="Edit" aria-label="Edit {{ $paper->type }} of {{ $for }}"><i class="ti ti-edit"></i></button>
                                <button type="button" class="btn btn-sm btn-light-danger" data-op-delete="{{ route('backend.operators.documents.destroy', [$operatorId, $paper->id]) }}"
                                    data-title="Remove {{ $paper->type }} of {{ $for }}?" data-tab="documents"
                                    title="Remove" aria-label="Remove {{ $paper->type }} of {{ $for }}"><i class="ti ti-trash"></i></button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
