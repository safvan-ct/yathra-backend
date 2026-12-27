{{-- Trust level pill: low < 50, medium 50–149, high ≥ 150 (TrustService). --}}
@php
    [$tone, $icon] = match ($user->trust_level) {
        'high'   => ['y-tone-good', 'ti-shield-check'],
        'medium' => ['y-tone-info', 'ti-shield'],
        default  => ['y-tone-warn', 'ti-shield-x'],
    };
@endphp
<span class="y-pill {{ $tone }}" title="Trust score {{ (int) $user->trust_score }}"><i class="ti {{ $icon }}"></i>{{ ucfirst($user->trust_level ?? 'low') }}</span>
