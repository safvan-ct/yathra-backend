@php
    $statusValue = $suggestion->status->value;
    [$statusTone, $statusIcon] = [
        'Pending' => ['y-tone-warn', 'ti-clock'],
        'Approved' => ['y-tone-good', 'ti-circle-check'],
        'Rejected' => ['y-tone-bad', 'ti-x'],
        'Flagged' => ['y-tone-bad', 'ti-flag'],
    ][$statusValue] ?? ['y-tone-info', 'ti-info-circle'];
    $initials = collect(preg_split('/\s+/', trim($suggestion->user->name ?? 'U')))
        ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'U';
@endphp
<div class="card border-0 shadow-sm h-100 fade-in y-sg-detail" data-id="{{ $suggestion->id }}"
    data-status="{{ $statusValue }}">
    @php
        $phone = (string) ($suggestion->user->phone ?? '');
        $level = strtolower($suggestion->user->trust_level ?? 'medium');
        $trustTone = match ($level) {
            'high', 'verified' => 'y-tone-good',
            'low' => 'y-tone-bad',
            default => 'y-tone-warn',
        };
        $outcome = [
            'Approved' => ['y-tone-good', 'ti-circle-check'],
            'Rejected' => ['y-tone-bad', 'ti-x'],
            'Flagged' => ['y-tone-bad', 'ti-flag'],
        ][$statusValue] ?? null;
    @endphp

    <div class="y-sg-head">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <h4 class="mb-0 fw-bold text-dark">{{ $suggestion->proposed_for }} suggestion
                <span class="text-muted fw-normal">#{{ $suggestion->id }}</span></h4>
            <span class="y-pill {{ $statusTone }}"><i class="ti {{ $statusIcon }}"></i>{{ $statusValue }}</span>
        </div>

        <div class="y-sg-meta-line">
            <span class="d-inline-flex align-items-center gap-2">
                <span class="y-sg-avatar" aria-hidden="true">{{ $initials }}</span>
                <span class="fw-semibold text-dark">{{ $suggestion->user->name ?? 'Unknown user' }}</span>
            </span>

            @if ($phone !== '')
                <span class="d-inline-flex align-items-center gap-1" data-phone-box>
                    <i class="ti ti-phone" aria-hidden="true"></i>
                    <span data-phone-text>{{ \App\Services\SecurityEventService::mask($phone) }}</span>
                    <button type="button" class="btn btn-link btn-sm p-0 y-sg-mask"
                        data-reveal-phone="{{ route('backend.suggestions.phone', $suggestion->id) }}"
                        aria-label="Show full phone number">Show</button>
                </span>
            @endif

            <span class="d-inline-flex align-items-center gap-2">
                <span class="y-pill {{ $trustTone }}"><i class="ti ti-shield-check"></i>{{ ucfirst($level) }} trust</span>
                <span>score <strong class="text-dark">{{ $suggestion->user->trust_score ?? 0 }}</strong></span>
            </span>

            <span class="d-inline-flex align-items-center gap-1">
                <i class="ti ti-calendar" aria-hidden="true"></i>
                <time datetime="{{ $suggestion->created_at->toIso8601String() }}">
                    {{ $suggestion->created_at->format('d M Y, g:i A') }}
                </time>
            </span>
        </div>
    </div>

    <div class="card-body p-0">
        @if ($outcome)
            <div class="y-sg-outcome {{ $outcome[0] }}">
                <i class="ti {{ $outcome[1] }}" aria-hidden="true"></i>
                <div>
                    <strong>{{ $statusValue }}</strong>
                    by {{ $suggestion->admin->name ?? 'an admin' }}
                    · {{ $suggestion->updated_at?->format('d M Y, g:i A') }}
                    @if (!empty($created))
                        · Created: {{ $created['label'] }}
                        <a href="{{ $created['url'] }}" class="fw-semibold ms-1">Open<i class="ti ti-arrow-right ms-1"></i></a>
                    @endif
                    @if ($suggestion->review_note)
                        <div class="y-sg-outcome-note">“{{ $suggestion->review_note }}”</div>
                    @endif
                </div>
            </div>
        @endif

        <div class="p-3 p-lg-4">
            <div class="row g-3">
                @if ($suggestion->proposed_for === 'Bus')
                    <div class="col-12">
                        <div class="bg-white rounded-3 border overflow-hidden shadow-sm">
                            <div class="px-4 py-4 bg-soft-warning border-bottom d-flex align-items-center gap-4">
                                <div class="icon-shape bg-white text-warning rounded-circle p-3 shadow-sm">
                                    <i class="ti ti-bus fs-2"></i>
                                </div>

                                <div class="flex-grow-1">
                                    <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                        Proposed Vehicle
                                    </small>

                                    <h3 class="mb-0 fw-bold text-dark">
                                        {{ $suggestion->proposed_data['bus_name'] ?? 'Untitled Bus' }}
                                    </h3>

                                    <small class="text-muted d-block mt-1">
                                        Operator: <strong>{{ $suggestion->proposed_data['operator_type'] ?? 'Unknown' }}</strong>
                                    </small>
                                </div>

                                <div class="text-end">
                                    <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                        Plate Number
                                    </small>
                                    <div class="bg-dark text-white px-3 py-1 rounded fw-bold fs-5 shadow-sm border border-secondary"
                                        style="letter-spacing: 1px;">
                                        {{ $suggestion->proposed_data['bus_number'] ?? 'N/A' }}
                                    </div>
                                </div>
                            </div>

                            @php
                                $extraFields = array_diff_key(
                                    $suggestion->proposed_data,
                                    array_flip(['bus_name', 'bus_number', 'bus_number_code', 'operator_id']),
                                );
                            @endphp

                            @if (count($extraFields) > 0)
                                <div class="p-3 bg-light bg-opacity-10">
                                    <div class="row g-2">
                                        @foreach ($extraFields as $key => $value)
                                            <div class="col-md-4">
                                                <div class="p-3 bg-white border rounded">
                                                    <small
                                                        class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                                        {{ str_replace('_', ' ', $key) }}
                                                    </small>
                                                    <div class="fw-bold text-dark">{{ $value ?: '—' }}</div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @elseif($suggestion->proposed_for === 'Stop')
                    <div class="col-12">
                        <div class="bg-white rounded-3 border overflow-hidden shadow-sm">
                            <div class="px-4 py-4 bg-soft-info border-bottom d-flex align-items-center gap-4">
                                <div class="icon-shape bg-white text-info rounded-circle p-3 shadow-sm">
                                    <i class="ti ti-map-pin fs-2"></i>
                                </div>

                                <div class="flex-grow-1">
                                    <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                        Proposed Stop
                                    </small>

                                    <h3 class="mb-0 fw-bold text-dark">
                                        {{ $suggestion->proposed_data['name'] ?? 'Untitled Station' }}
                                    </h3>

                                    @if (!empty($suggestion->proposed_data['local_name']))
                                        <div class="text-muted smaller fw-medium mt-1">
                                            {{ $suggestion->proposed_data['local_name'] }}
                                        </div>
                                    @endif
                                </div>

                                <div class="text-end">
                                    <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                        Station Code
                                    </small>
                                    <div class="badge bg-info text-white px-3 py-2 rounded fw-bold fs-6">
                                        {{ $suggestion->proposed_data['code'] ?? 'NEW' }}
                                    </div>
                                </div>
                            </div>

                            <div class="p-3 bg-light bg-opacity-10">
                                <div class="row g-2">
                                    <div class="col-12 mb-2">
                                        <div class="p-3 bg-white border rounded d-flex align-items-center">
                                            <i class="ti ti-world text-muted me-2"></i>
                                            <div
                                                class="d-flex align-items-center flex-wrap gap-2 text-muted smaller fw-bold">
                                                <span class="text-dark">{{ $metadata['state_id'] ?? 'State' }}</span>
                                                <i class="ti ti-chevron-right smaller"></i>
                                                <span class="text-dark">
                                                    {{ $metadata['district_id'] ?? 'District' }}
                                                </span>
                                                <i class="ti ti-chevron-right smaller"></i>
                                                <span class="text-dark">{{ $metadata['city_id'] ?? 'City' }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    @if (isset($suggestion->proposed_data['latitude'], $suggestion->proposed_data['longitude']))
                                        <div class="col-12">
                                            <div class="p-3 bg-white border rounded">
                                                <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                                    GPS Coordinates
                                                </small>
                                                <div class="fw-bold text-info">
                                                    <i class="ti ti-gps me-1"></i>
                                                    {{ $suggestion->proposed_data['latitude'] ?? 00 }},
                                                    {{ $suggestion->proposed_data['longitude'] ?? 00 }}
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @elseif($suggestion->proposed_for === 'Route')
                    <div class="col-12">
                        <div class="bg-white rounded-3 border overflow-hidden shadow-sm">
                            <div class="px-4 py-3 bg-soft-success border-bottom">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center">
                                        <i class="ti ti-map-2 text-success fs-3 me-2"></i>
                                        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center">
                                            @if (isset($metadata['origin']))
                                                {{ $metadata['origin']->name }}
                                                <i class="ti ti-arrow-right mx-3 text-success opacity-50"></i>
                                                {{ $metadata['destination']->name ?? 'End Station' }}
                                            @else
                                                Route Proposal
                                            @endif
                                        </h5>
                                    </div>
                                    <span class="badge bg-white text-success border">NEW ROUTE</span>
                                </div>
                            </div>

                            <div class="p-3 bg-light bg-opacity-10">
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <div class="p-3 bg-white border rounded">
                                            <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                                Route Code
                                            </small>
                                            <div class="fw-bold text-dark fs-5">
                                                {{ $metadata['origin']->code ?? '--' }}_
                                                {{ $metadata['destination']->code ?? '--' }}_
                                                {{ $suggestion->proposed_data['path_signature'] ?? '--' }}
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-4">
                                        <div class="p-3 bg-white border rounded">
                                            <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                                Total Distance
                                            </small>
                                            <div class="fw-bold text-success fs-5">
                                                {{ isset($suggestion->proposed_data['distance']) ? number_format($suggestion->proposed_data['distance']) : '0' }}
                                                <span class="smaller fw-normal text-muted">KM</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-4">
                                        <div class="p-3 bg-white border rounded">
                                            <small class="text-muted d-block fw-bold smaller text-uppercase mb-1">
                                                Path Signature
                                            </small>
                                            <code class="text-muted small d-block mt-1">
                                                {{ $suggestion->proposed_data['path_signature'] ?? 'Dynamic Path' }}
                                            </code>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @elseif ($suggestion->proposed_for === 'Trip')
                    <div class="col-12">
                        <div class="bg-white rounded-4 border shadow-sm overflow-hidden">
                            <div
                                class="px-4 py-3 bg-soft-primary border-bottom d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="ti ti-route text-primary fs-4 me-2"></i>
                                    <h5 class="mb-0 fw-bold text-dark d-flex align-items-center">
                                        @if (isset($metadata['route']))
                                            {{ $metadata['route']->origin->name }}
                                            <i class="ti ti-arrow-right mx-2 text-muted opacity-50"></i>
                                            {{ $metadata['route']->destination->name }}
                                        @else
                                            Route #{{ $suggestion->proposed_data['route_id'] ?? '?' }}
                                        @endif
                                    </h5>
                                </div>
                                <span class="badge bg-white text-primary border small">TRIP CONTRIBUTION</span>
                            </div>

                            <div class="p-4 border-bottom">
                                <div class="row align-items-center g-3">
                                    <div class="col-md-5">
                                        <div class="d-flex align-items-center">
                                            <div class="icon-shape bg-light text-primary rounded p-2 me-3">
                                                <i class="ti ti-bus fs-5"></i>
                                            </div>
                                            <div>
                                                <small class="text-muted d-block fw-bold smaller text-uppercase">
                                                    Bus Detail
                                                </small>
                                                <h6 class="mb-0 fw-bold">
                                                    @if (isset($metadata['bus']))
                                                        {{ $metadata['bus']->bus_name }}
                                                        <span
                                                            class="text-muted fw-normal">({{ $metadata['bus']->bus_number }})
                                                        </span>
                                                    @else
                                                        Bus #{{ $suggestion->proposed_data['bus_id'] ?? '?' }}
                                                    @endif
                                                </h6>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-2 text-center d-none d-md-block">
                                        <div class="h-100 d-flex flex-column align-items-center">
                                            <div class="vr bg-light flex-grow-1" style="width: 2px;"></div>
                                        </div>
                                    </div>

                                    <div class="col-md-5">
                                        <div class="d-flex align-items-center">
                                            <div class="icon-shape bg-light text-primary rounded p-2 me-3">
                                                <i class="ti ti-clock fs-5"></i>
                                            </div>
                                            <div>
                                                <small
                                                    class="text-muted d-block fw-bold smaller text-uppercase">Timeline</small>
                                                <h6 class="mb-0 fw-bold text-primary">
                                                    {{ \Carbon\Carbon::parse($suggestion->proposed_data['departure_time'])->format('h:i A') ?? '--:--' }}
                                                    <i class="ti ti-minus text-muted mx-1"></i>
                                                    {{ \Carbon\Carbon::parse($suggestion->proposed_data['arrival_time'])->format('h:i A') ?? '--:--' }}
                                                </h6>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="px-4 py-3 bg-light">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                                    <div class="d-flex align-items-center gap-1">
                                        <small class="text-muted fw-bold me-2 smaller">ACTIVE ON</small>
                                        @if (!empty($metadata['days_array']) && count($metadata['days_array']) === 7)
                                            <div class="d-flex gap-1">
                                                @foreach (['S', 'M', 'T', 'W', 'T', 'F', 'S'] as $idx => $label)
                                                    @php $isActive = $metadata['days_array'][$idx] == 1; @endphp
                                                    <div class="rounded d-flex align-items-center justify-content-center fw-bold"
                                                        style="width: 22px; height: 22px; font-size: 0.6rem;
                                                                background: {{ $isActive ? 'var(--bs-primary)' : '#e2e8f0' }};
                                                                color: {{ $isActive ? '#fff' : '#94a3b8' }};">
                                                        {{ $label }}
                                                    </div>
                                                @endforeach
                                            </div>
                                            <small class="ms-1 text-primary fw-bold smaller">
                                                ({{ $metadata['day_name'] }})
                                            </small>
                                        @else
                                            <span class="text-dark fw-bold small">
                                                {{ $metadata['day_name'] ?? 'Not set' }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-muted smaller">
                                        Route Path:
                                        <span class="fw-bold">
                                            {{ $metadata['route']->path_signature ?? 'Undefined' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @elseif($suggestion->proposed_for === 'Route Stop')
                    <div class="col-12">
                        <div class="bg-white rounded-4 border shadow-sm overflow-hidden">
                            <div
                                class="px-3 py-2 bg-soft-light border-bottom d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="ti ti-route text-muted me-2 small"></i>
                                    <span class="text-muted smaller fw-bold me-2">ROUTE:</span>
                                    <span class="fw-bold text-dark smaller">
                                        {{ isset($metadata['route']) ? $metadata['route']->origin->name . ' → ' . $metadata['route']->destination->name : 'Route #' . ($suggestion->proposed_data['route_id'] ?? '?') }}
                                    </span>
                                </div>
                                <div class="badge bg-soft-primary text-primary smaller">SEQUENCE INSERTION</div>
                            </div>

                            <div
                                class="px-3 py-2 bg-light border-bottom d-flex justify-content-between align-items-center">
                                <div class="d-flex align-items-center">
                                    <i class="ti ti-arrow-right-tail text-muted me-2"></i>
                                    <span class="text-muted small fw-bold">AFTER:</span>
                                    <span class="ms-2 fw-bold text-dark small">
                                        @if (isset($metadata['before_stop']))
                                            {{ $metadata['before_stop']->station->name }}
                                            <span class="text-muted fw-normal smaller ps-1">
                                                (Seq: {{ $metadata['before_stop']->stop_sequence }},
                                                {{ number_format($metadata['before_stop']->distance_from_origin) }}Km)
                                            </span>
                                        @else
                                            <span class="text-muted italic">Route Start</span>
                                        @endif
                                    </span>
                                </div>
                                <div class="text-primary smaller fw-bold">
                                    INSERTING AT NODE
                                    #{{ $suggestion->proposed_data['stop_sequence'] ?? '?' }}
                                </div>
                            </div>

                            <div class="p-4 bg-soft-primary bg-opacity-10">
                                <div class="row align-items-center justify-content-center">
                                    <div class="col-md-8 text-center text-md-start">
                                        <div
                                            class="d-flex align-items-center mb-3 justify-content-center justify-content-md-start">
                                            <div
                                                class="icon-shape bg-primary text-white rounded-circle p-2 me-3 shadow">
                                                <i class="ti ti-map-pin fs-4"></i>
                                            </div>
                                            <div>
                                                <small class="text-primary d-block fw-bold smaller text-uppercase"
                                                    style="letter-spacing: 1px;">Confirm Proposed Stop</small>
                                                <h2 class="mb-0 fw-bold text-dark">
                                                    @if (isset($metadata['station']))
                                                        {{ $metadata['station']->name }}
                                                    @else
                                                        Station #{{ $suggestion->proposed_data['station_id'] ?? '?' }}
                                                    @endif
                                                </h2>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div
                                            class="bg-white p-3 rounded-3 shadow-sm border-start border-4 border-primary">
                                            <div class="d-flex justify-content-between mb-2">
                                                <span class="text-muted small fw-bold">SEQUENCE</span>
                                                <span class="fw-bold text-primary">
                                                    {{ $suggestion->proposed_data['stop_sequence'] ?? '?' }}
                                                </span>
                                            </div>
                                            <div class="d-flex justify-content-between">
                                                <span class="text-muted small fw-bold text-uppercase">
                                                    DISTANCE FROM
                                                    ({{ isset($metadata['route']) ? $metadata['route']->origin->name : 'ORIGIN' }})
                                                </span>
                                                <span class="fw-bold text-primary">
                                                    {{ $suggestion->proposed_data['distance_from_origin'] ?? '0' }}
                                                    <small class="smaller">KM</small>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @else
                    @foreach ($suggestion->proposed_data as $key => $value)
                        @if (!is_array($value))
                            <div class="col-md-4">
                                <div class="p-3 bg-white border rounded rounded-3 shadow-none">
                                    <small class="text-muted d-block fw-bold smaller text-uppercase mb-1"
                                        style="letter-spacing: 0.5px;">
                                        {{ str_replace('_', ' ', $key) }}
                                    </small>
                                    <div class="fw-bold text-dark">
                                        @if (isset($metadata[$key]))
                                            {{ $metadata[$key] }}
                                            <span class="text-muted smaller fw-normal">(#{{ $value }})</span>
                                        @else
                                            {{ $value ?: '—' }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="col-12">
                                <label
                                    class="text-muted smaller fw-bold mb-1">{{ str_replace('_', ' ', Str::title($key)) }}</label>
                                <div class="bg-light p-2 rounded border overflow-auto" style="max-height: 150px;">
                                    <pre class="mb-0 smaller text-dark" style="white-space: pre-wrap; font-size: 0.75rem;">
                                        {{ json_encode($value, JSON_PRETTY_PRINT) }}
                                    </pre>
                                </div>
                            </div>
                        @endif
                    @endforeach
                @endif

                @if ($statusValue === 'Pending' && isset($similarItems) && $similarItems->isNotEmpty())
                    <div class="col-12">
                        <div class="y-sg-dupes">
                            <h6 class="y-sg-dupes-title">
                                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                                Possible duplicates · check these before approving
                            </h6>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($similarItems as $sim)
                                    <div class="y-sg-dupe">
                                        <i class="ti {{ $icon ?? 'ti-map-pin' }}" aria-hidden="true"></i>
                                        <div>
                                            <div class="fw-semibold text-dark">{{ $sim['primary'] ?? '' }}</div>
                                            @if (!empty($sim['secondary']))
                                                <div class="text-muted">{{ $sim['secondary'] }}</div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @if ($statusValue === 'Pending')
            <div class="card-footer bg-white y-sg-actions">
                <button type="button" class="btn btn-outline-danger" data-review="Rejected" title="Reject (R)">
                    <i class="ti ti-x me-1"></i>Reject <kbd>R</kbd>
                </button>
                <button type="button" class="btn btn-outline-warning" data-review="Flagged" title="Flag as spam (F)">
                    <i class="ti ti-flag me-1"></i>Flag spam <kbd>F</kbd>
                </button>
                <button type="button" class="btn btn-success" data-review="Approved" title="Approve and apply (A)">
                    <i class="ti ti-check me-1"></i>Approve &amp; apply <kbd>A</kbd>
                </button>
            </div>
        @endif
    </div>
