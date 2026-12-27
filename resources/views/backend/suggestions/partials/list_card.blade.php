{{-- Rows for the Suggestion Hub queue. Only rows: the page appends them as it scrolls. --}}
@php
    $typeIcons = [
        'Bus' => 'ti-bus',
        'Stop' => 'ti-map-pin',
        'Route' => 'ti-route',
        'Trip' => 'ti-clock',
        'Route Stop' => 'ti-map-pins',
    ];
    $statusPills = [
        'Pending' => ['y-tone-warn', 'ti-clock'],
        'Approved' => ['y-tone-good', 'ti-circle-check'],
        'Rejected' => ['y-tone-bad', 'ti-x'],
        'Flagged' => ['y-tone-bad', 'ti-flag'],
    ];
    $time = function ($value) {
        try {
            return $value ? \Carbon\Carbon::parse($value)->format('H:i') : '--:--';
        } catch (\Throwable) {
            return '--:--';
        }
    };
@endphp

@foreach ($suggestions as $suggestion)
    @php
        $d = is_array($suggestion->proposed_data) ? $suggestion->proposed_data : [];
        $label = match ($suggestion->proposed_for) {
            'Bus' => trim(($d['bus_name'] ?? 'Bus') . ' · ' . ($d['bus_number'] ?? '')),
            'Stop' => $d['name'] ?? 'Stop',
            'Route' => ($d['origin_name'] ?? '?') . ' → ' . ($d['destination_name'] ?? '?') . (!empty($d['path_signature']) ? ' · ' . $d['path_signature'] : ''),
            'Trip' => $time($d['departure_time'] ?? null) . '–' . $time($d['arrival_time'] ?? null) . ' · ' . ($d['route_name'] ?? 'Route #' . ($d['route_id'] ?? '?')),
            'Route Stop' => ($d['stop_name'] ?? 'Stop') . ' on ' . ($d['route_name'] ?? 'route #' . ($d['route_id'] ?? '?')),
            default => $suggestion->proposed_for,
        };
        $statusValue = $suggestion->status->value;
        [$tone, $statusIcon] = $statusPills[$statusValue] ?? ['y-tone-info', 'ti-info-circle'];
    @endphp

    <div class="y-sg-row" role="option" tabindex="-1" data-id="{{ $suggestion->id }}" aria-selected="false">
        <input type="checkbox" class="form-check-input y-sg-check" value="{{ $suggestion->id }}"
            aria-label="Select suggestion #{{ $suggestion->id }}" tabindex="-1">
        <span class="y-sg-icon" title="{{ $suggestion->proposed_for }}">
            <i class="ti {{ $typeIcons[$suggestion->proposed_for] ?? 'ti-info-circle' }}" aria-hidden="true"></i>
        </span>
        <span class="y-sg-main">
            <span class="y-sg-title" title="{{ $label }}">{{ $label }}</span>
            <span class="y-sg-meta">
                <span class="y-sg-type">{{ $suggestion->proposed_for }}</span>
                · {{ $suggestion->user->name ?? 'Unknown user' }}
                · #{{ $suggestion->id }}
            </span>
        </span>
        <span class="y-sg-side">
            @if ($statusValue !== 'Pending')
                <span class="y-pill {{ $tone }}"><i class="ti {{ $statusIcon }}"></i>{{ $statusValue }}</span>
            @endif
            <time class="y-sg-age" datetime="{{ $suggestion->created_at?->toIso8601String() }}"
                title="{{ $suggestion->created_at?->format('d M Y, h:i A') }}">
                {{ $suggestion->created_at?->diffForHumans(null, true, true) }}
            </time>
        </span>
    </div>
@endforeach
