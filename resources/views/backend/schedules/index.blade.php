@extends('layouts.backend')

@section('title', 'Schedules · ' . $depot->name)
@section('crumb_section', 'Transit data · Depots')

@section('content')
    <x-admin.page-head icon="building-warehouse" :title="$depot->name . ' depot'"
        :subtitle="'Schedules: the trips one bus runs in a day' . ($depot->is_active ? '' : ' · depot is switched off')">
        <a href="{{ route('backend.depots.index') }}" class="btn btn-light"><i class="ti ti-arrow-left me-1"></i>Depots</a>
        <a href="{{ route('backend.schedules.create', ['depot_id' => $depot->id]) }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i>Add schedule</a>
    </x-admin.page-head>

    @if ($schedules->total() > 10 || $search !== '')
        <form method="get" class="mb-3" role="search">
            <input type="hidden" name="depot_id" value="{{ $depot->id }}">
            <input type="search" name="search" class="form-control" value="{{ $search }}" placeholder="Find a schedule, stop or bus" aria-label="Find a schedule, stop or bus">
        </form>
    @endif

    <div class="card">
        <div class="card-body p-0">
            @forelse ($schedules as $s)
                <div class="y-trip">
                    <div class="y-trip-main">
                        <div class="y-trip-time">
                            <span class="y-trip-clock">{{ $s->trips->count() }} {{ Str::plural('trip', $s->trips->count()) }}</span>
                            @if ($s->trips->isNotEmpty())
                                <span class="y-muted small">{{ substr($s->trips->first()->departure_time, 0, 5) }} – {{ substr($s->trips->last()->arrival_time, 0, 5) }}</span>
                            @endif
                        </div>
                        <div class="y-trip-route">
                            <div class="fw-semibold text-truncate">{{ $s->name }}</div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                <span class="y-pill y-tone-info">{{ $s->service_type }}</span>
                                <span class="y-muted small">{{ $s->planLabel() }}</span>
                            </div>
                        </div>
                        <div class="y-trip-state">
                            @if ($s->status === 'Cancelled')
                                <span class="y-pill y-tone-bad"><i class="ti ti-ban"></i>Stopped</span>
                            @endif
                            <span class="y-muted small">{{ $s->bus?->bus_number ?? 'Bus set each day' }}</span>
                        </div>
                        <div class="y-trip-actions btn-group">
                            <a class="btn btn-sm btn-light-primary" href="{{ route('backend.schedules.edit', $s->id) }}" title="Edit" aria-label="Edit {{ $s->name }}"><i class="ti ti-edit"></i></a>
                            <button type="button" class="btn btn-sm btn-light-danger schedule-delete" data-url="{{ route('backend.schedules.destroy', $s->id) }}" data-name="{{ $s->name }}"
                                data-count="{{ $s->trips->count() }}" title="Delete" aria-label="Delete {{ $s->name }}"><i class="ti ti-trash"></i></button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center y-muted py-5">
                    <i class="ti ti-calendar-time fs-2 d-block mb-2" aria-hidden="true"></i>
                    {{ $search !== '' ? 'No schedule matches your search.' : 'No schedules yet. Add one: all trips of one bus are entered together.' }}
                </div>
            @endforelse
        </div>
    </div>
    <div class="mt-3">{{ $schedules->links('pagination::bootstrap-5') }}</div>
@endsection

@push('scripts')
    <script>
        $(document).on('click', '.schedule-delete', async function() {
            const { url, name, count } = this.dataset;
            if (!await YDialog.confirm({ title: `Delete ${name}?`, message: `Its ${count} trips are removed too, and passengers no longer see them.` })) return;
            $.ajax({ url, method: 'DELETE', headers: { 'X-CSRF-TOKEN': document.querySelector("meta[name='csrf-token']").content, Accept: 'application/json' } })
                .done(() => location.reload())
                .fail((xhr) => toastr.error(xhr.responseJSON?.message || 'Could not delete the schedule.'));
        });
    </script>
@endpush
