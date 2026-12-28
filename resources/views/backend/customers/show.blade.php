@extends('layouts.backend')

@section('title', 'Customer')

@php
    $name     = $user->name ?: 'No name';
    $initials = collect(explode(' ', trim($user->name ?? '')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') ?: '?';
    $statusPills = [
        'Pending'  => ['y-tone-warn', 'ti-clock'],
        'Approved' => ['y-tone-good', 'ti-circle-check'],
        'Rejected' => ['y-tone-bad', 'ti-x'],
        'Flagged'  => ['y-tone-bad', 'ti-flag'],
    ];
    $tiles = [
        ['Suggestions', $counts['total'], 'message-2', 'y-tone-brand', 'sent in total'],
        ['Approved', $counts['approved'], 'circle-check', 'y-tone-good', 'added to Yathra'],
        ['Waiting', $counts['pending'], 'clock', 'y-tone-warn', 'pending review'],
        ['Rejected or flagged', $counts['refused'], 'x', 'y-tone-bad', 'not accepted'],
        ['Reward points', $points, 'star', 'y-tone-info', 'from approved suggestions'],
    ];
@endphp

@section('content')
    <a href="{{ route('backend.customers.index') }}" class="y-back-link"><i class="ti ti-arrow-left" aria-hidden="true"></i> Back to customers</a>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body y-cust-head">
            <span class="y-avatar y-cust-avatar" aria-hidden="true">{{ $initials }}</span>
            <div class="flex-grow-1 min-w-0">
                <h1 class="y-cust-name">{{ $name }}</h1>
                <div class="y-cust-meta">
                    <span data-phone-text><i class="ti ti-phone" aria-hidden="true"></i>
                        {{ \App\Services\SecurityEventService::mask((string) $user->phone) }}</span>
                    <button type="button" class="btn btn-link btn-sm p-0 y-sg-mask" data-reveal-phone="{{ route('backend.customers.phone', $user->id) }}"
                        title="Show the full number (this is logged)"><i class="ti ti-eye" aria-hidden="true"></i> Show</button>
                    @include('backend.customers.partials.status')
                    @include('backend.customers.partials.trust')
                    <span>Trust score {{ (int) $user->trust_score }}</span>
                    <span>Joined {{ $user->created_at?->format('d M Y') }}</span>
                    <span title="{{ $lastSeen ? \Illuminate\Support\Carbon::parse($lastSeen)->format('d M Y H:i') : '' }}">
                        Last seen {{ $lastSeen ? \Illuminate\Support\Carbon::parse($lastSeen)->diffForHumans() : 'never' }}</span>
                </div>
            </div>
            <div class="y-cust-actions">
                <a class="btn btn-light btn-sm" href="{{ route('backend.activity-logs.index', ['actor' => 'user:' . $user->id, 'range' => 'all']) }}"
                    title="Everything this person did, in the activity log"><i class="ti ti-history me-1" aria-hidden="true"></i>Activity</a>
                <a class="btn btn-light btn-sm" href="{{ route('backend.activity-logs.index', ['type' => 'User', 'record' => $user->id, 'range' => 'all']) }}"
                    title="Changes made to this account (blocks, phone views, edits)"><i class="ti ti-file-text me-1" aria-hidden="true"></i>Account history</a>
                @if ($locked)
                    <button type="button" class="btn btn-light-warning btn-sm" data-cust-action="{{ route('backend.customers.clear-lock', $user->id) }}"
                        data-confirm-title="Clear the login lock for {{ $name }}?" data-confirm-text="They can try their PIN again straight away."
                        data-confirm-ok="Clear lock" data-tone="warn" data-icon="lock-open">
                        <i class="ti ti-lock-open me-1" aria-hidden="true"></i>Clear login lock
                    </button>
                @endif
                @if ($user->is_active)
                    <button type="button" class="btn btn-light-danger btn-sm" data-cust-action="{{ route('backend.customers.block', $user->id) }}"
                        data-confirm-title="Block {{ $name }}?" data-confirm-text="They're signed out of the Yathra app{{ $user->operator_id ? ' and Yathra Fleet' : '' }} and can't log in until unblocked."
                        data-confirm-ok="Block" data-tone="bad" data-icon="ban">
                        <i class="ti ti-ban me-1" aria-hidden="true"></i>Block
                    </button>
                @else
                    <button type="button" class="btn btn-light-success btn-sm" data-cust-action="{{ route('backend.customers.unblock', $user->id) }}"
                        data-confirm-title="Unblock {{ $name }}?" data-confirm-text="They can log in to the app again."
                        data-confirm-ok="Unblock" data-tone="brand" data-icon="circle-check">
                        <i class="ti ti-circle-check me-1" aria-hidden="true"></i>Unblock
                    </button>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach ($tiles as [$label, $value, $icon, $tone, $meta])
            <div class="col-xl col-md-4 col-6">
                <div class="card y-stat">
                    <span class="y-stat-top">
                        <span class="y-stat-label">{{ $label }}</span>
                        <span class="y-stat-icon {{ $tone }}" aria-hidden="true"><i class="ti ti-{{ $icon }}"></i></span>
                    </span>
                    <span class="y-stat-value">{{ number_format($value) }}</span>
                    <span class="y-stat-meta">{{ $meta }}</span>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="{{ $user->operator ? 'col-lg-8' : 'col-12' }}">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h2 class="y-section-title">Recent suggestions</h2>
                    <p class="y-section-sub">The last 20 things this person suggested. Open one to see it in the Suggestion Hub.</p>
                    @if ($suggestions->isEmpty())
                        <p class="y-muted mb-0">No suggestions yet.</p>
                    @else
                        <ul class="y-cust-list">
                            @foreach ($suggestions as $s)
                                @php [$tone, $icon] = $statusPills[$s->status->value] ?? ['y-tone-info', 'ti-info-circle']; @endphp
                                <li>
                                    <a href="{{ route('backend.suggestions.index', ['id' => $s->id, 'status' => $s->status->value]) }}">
                                        <span class="y-cust-list-main">
                                            <strong>{{ \App\Http\Controllers\Backend\CustomerController::suggestionLabel($s) }}</strong>
                                            <span class="y-muted">{{ $s->proposed_for }} · #{{ $s->id }} · {{ $s->created_at?->format('d M Y') }}</span>
                                        </span>
                                        <span class="y-pill {{ $tone }}"><i class="ti {{ $icon }}"></i>{{ $s->status->value }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>

        @if ($user->operator)
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h2 class="y-section-title">Fleet owner</h2>
                        <p class="y-section-sub">This person manages an operator's buses in Yathra Fleet.</p>
                        <div class="y-form-panel">
                            <div class="fw-semibold"><i class="ti ti-building-community me-1" aria-hidden="true"></i>{{ $user->operator->name }}</div>
                            <div class="y-muted small">{{ $user->operator->type }} · {{ $user->operator->is_active ? 'Active' : 'Inactive' }}</div>
                            <a href="{{ route('backend.operators.index') }}" class="small d-inline-block mt-2">Open Operators</a>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const csrf = document.querySelector("meta[name='csrf-token']").content;

            // Reveal the full phone (logged as viewed_phone), then make it a tap-to-call link.
            $(document).on('click', '[data-reveal-phone]', function() {
                const $btn = $(this);
                $btn.prop('disabled', true);
                $.getJSON($btn.data('reveal-phone'))
                    .done((res) => {
                        const $text = $('[data-phone-text]').empty();
                        $('<i class="ti ti-phone" aria-hidden="true"></i>').appendTo($text);
                        $('<a>').attr('href', 'tel:' + res.phone).text(' ' + res.phone).appendTo($text);
                        $btn.remove();
                    })
                    .fail(() => { toastr.error('Could not load the number.'); $btn.prop('disabled', false); });
            });

            // Block / unblock / clear lock: app-style confirm, then reload the page.
            $(document).on('click', '[data-cust-action]', async function() {
                const $btn = $(this);
                const sure = await YDialog.confirm({
                    title: $btn.data('confirm-title'),
                    message: $btn.data('confirm-text'),
                    confirmText: $btn.data('confirm-ok'),
                    tone: $btn.data('tone'),
                    icon: $btn.data('icon'),
                });
                if (!sure) return;

                $btn.prop('disabled', true);
                $.ajax({ url: $btn.data('cust-action'), method: 'PATCH', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } })
                    .done((res) => { toastr.success(res.message); setTimeout(() => location.reload(), 700); })
                    .fail((xhr) => { toastr.error(xhr.responseJSON?.message || 'Something went wrong.'); $btn.prop('disabled', false); });
            });
        });
    </script>
@endpush
