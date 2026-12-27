@php
    $meta = [
        'Active'    => ['y-tone-good', 'ti-circle-check'],
        'Delayed'   => ['y-tone-warn', 'ti-alert-triangle'],
        'Cancelled' => ['y-tone-bad', 'ti-ban'],
    ][$status ?? 'Active'] ?? ['y-tone-info', 'ti-point'];
@endphp
<span class="y-pill {{ $meta[0] }}"><i class="ti {{ $meta[1] }}"></i>{{ $status ?? 'Active' }}</span>
