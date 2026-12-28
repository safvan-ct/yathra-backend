{{-- Day bar + trip list for one bus. Reloaded by AJAX after every change (route: backend.trips.list). --}}
@php
    use App\Support\TripTimetable;
    // Change bus: same operator only, never for Government buses (their trips go through depots).
    $canChangeBus = $bus->operator?->type !== 'Government';
@endphp

<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
                <h2 class="y-section-title mb-0">Day at a glance</h2>
                <p class="y-section-sub mb-0" id="tripSummary"
                    data-count="{{ $summary['count'] }}">
                    @if ($summary['count'])
                        {{ $summary['count'] }} {{ Str::plural('trip', $summary['count']) }} · {{ $summary['onRoad'] }} on the road · first {{ $summary['first'] }} · last {{ $summary['last'] }}
                    @else
                        No trips yet.
                    @endif
                </p>
            </div>
            <div class="y-legend small">
                <span><i class="y-swatch y-swatch-active"></i>Active</span>
                <span><i class="y-swatch y-swatch-delayed"></i>Delayed</span>
                <span><i class="y-swatch y-swatch-cancelled"></i>Cancelled</span>
                <span><i class="y-swatch y-swatch-hidden"></i>Hidden from app</span>
            </div>
        </div>

        <div class="y-daybar" role="img"
            aria-label="Timeline of {{ $summary['count'] }} trips between midnight and midnight">
            @foreach ([0, 4, 8, 12, 16, 20] as $h)
                <span class="y-daybar-tick" style="left: {{ $h / 24 * 100 }}%">{{ sprintf('%02d', $h) }}</span>
            @endforeach
            @foreach ($trips as $t)
                <span class="y-daybar-block is-{{ strtolower($t['status']) }} {{ $t['is_active'] ? '' : 'is-hidden' }}"
                    data-trip="{{ $t['id'] }}" data-days="{{ implode('', $t['days']) }}"
                    style="left: {{ $t['dep_min'] / 1440 * 100 }}%; width: {{ max(0.4, ($t['arr_min'] - $t['dep_min']) / 1440 * 100) }}%"
                    title="{{ $t['dep'] }}–{{ $t['arr'] }} · {{ $t['origin'] }} → {{ $t['destination'] }} · {{ $t['status'] }}"></span>
            @endforeach
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        @forelse ($trips as $t)
            <div class="y-trip {{ $t['is_active'] ? '' : 'is-hidden' }}" data-trip="{{ $t['id'] }}"
                @unless ($t['schedule']) data-movable="{{ $t['dep'] }}–{{ $t['arr'] }} · {{ $t['origin'] }} → {{ $t['destination'] }} · {{ $t['days_label'] }}" @endunless
                data-days="{{ implode('', $t['days']) }}" data-dep="{{ $t['dep_min'] }}" data-arr="{{ $t['arr_min'] }}"
                data-status="{{ $t['status'] }}" data-origin="{{ $t['origin'] }}" data-destination="{{ $t['destination'] }}">
                <div class="y-layover d-none" aria-hidden="true"></div>
                <div class="y-trip-main">
                    <div class="y-trip-time">
                        <span class="y-trip-clock">{{ $t['dep'] }} <i class="ti ti-arrow-right"></i> {{ $t['arr'] }}</span>
                        <span class="y-muted small">{{ $t['duration'] }}</span>
                    </div>

                    <div class="y-trip-route">
                        <div class="fw-semibold text-truncate">{{ $t['origin'] }} → {{ $t['destination'] }}</div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                            @if ($t['variant'])
                                <span class="y-pill y-tone-brand">{{ $t['variant'] }}</span>
                            @endif
                            <span class="y-days" title="Runs: {{ $t['days_label'] }}" aria-label="Runs: {{ $t['days_label'] }}">
                                @foreach (TripTimetable::DAY_LETTER as $i => $letter)
                                    <span class="{{ $t['days'][$i] ? 'on' : '' }}">{{ $letter }}</span>
                                @endforeach
                            </span>
                            <span class="y-muted small">{{ $t['days_label'] }}</span>
                        </div>
                    </div>

                    <div class="y-trip-state">
                        @include('backend.trips.partials.status', ['status' => $t['status']])
                        @unless ($t['schedule'])
                        <button type="button" class="btn p-0 border-0 bg-transparent trip-toggle" data-id="{{ $t['id'] }}"
                            title="Click to {{ $t['is_active'] ? 'hide from' : 'show in' }} the app"
                            aria-label="{{ $t['is_active'] ? 'Shown in app' : 'Hidden from app' }}. Click to change">
                            @if ($t['is_active'])
                                <span class="y-pill y-tone-info"><i class="ti ti-eye"></i>In app</span>
                            @else
                                <span class="y-pill y-tone-bad"><i class="ti ti-eye-off"></i>Hidden</span>
                            @endif
                        </button>
                        @endunless
                    </div>

                    @if ($t['schedule'])
                        <a class="btn btn-sm btn-light-primary y-trip-actions" href="{{ route('backend.schedules.edit', $t['schedule']['id']) }}"
                            title="Part of a depot schedule. Change it there."><i class="ti ti-calendar-time me-1"></i>{{ $t['schedule']['name'] }}</a>
                    @else
                    <div class="y-trip-actions btn-group">
                        <button type="button" class="btn btn-sm btn-light-success trip-open" data-copy="{{ $t['id'] }}" data-mode="return"
                            title="Add return trip" aria-label="Add return trip"><i class="ti ti-arrow-back-up"></i></button>
                        <button type="button" class="btn btn-sm btn-light-primary trip-open" data-copy="{{ $t['id'] }}" data-mode="duplicate"
                            title="Duplicate" aria-label="Duplicate"><i class="ti ti-copy"></i></button>
                        <button type="button" class="btn btn-sm btn-light-primary trip-open" data-id="{{ $t['id'] }}"
                            title="Edit" aria-label="Edit"><i class="ti ti-edit"></i></button>
                        @if ($canChangeBus)
                        <button type="button" class="btn btn-sm btn-light-primary trip-change-bus" data-id="{{ $t['id'] }}"
                            title="Change bus" aria-label="Change bus of {{ $t['dep'] }} {{ $t['origin'] }} → {{ $t['destination'] }}"><i class="ti ti-switch-horizontal"></i></button>
                        @endif
                        <button type="button" class="btn btn-sm btn-light-danger trip-delete" data-id="{{ $t['id'] }}"
                            data-label="{{ $t['dep'] }} {{ $t['origin'] }} → {{ $t['destination'] }}"
                            title="Delete" aria-label="Delete"><i class="ti ti-trash"></i></button>
                    </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="text-center y-muted py-5">
                <i class="ti ti-calendar-time fs-2 d-block mb-2" aria-hidden="true"></i>
                No trips yet. Add one, or use <strong>Repeat</strong> to create a day's timetable at once.
            </div>
        @endforelse
        <div class="text-center y-muted py-4 d-none" id="noTripsForDay">No trips run on this day.</div>
    </div>
</div>
