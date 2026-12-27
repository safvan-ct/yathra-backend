@extends('layouts.backend')

@section('title', 'Dashboard')

@php
    $statusMeta = [
        'good'     => ['Healthy', 'ti-circle-check', 'y-tone-good'],
        'warning'  => ['Watch', 'ti-alert-triangle', 'y-tone-warn'],
        'critical' => ['Problem', 'ti-alert-octagon', 'y-tone-bad'],
    ];
@endphp

@section('content')
    {{-- Greeting + quick actions --}}
    <x-admin.page-head icon="dashboard" title="{{ $greeting }}, {{ $staff?->name }}"
        subtitle="{{ now()->format('l, d F Y') }} · here is what needs your attention today.">
        <a href="{{ route('backend.buses.index') }}" class="btn btn-outline-primary"><i class="ti ti-bus me-1"></i>Buses</a>
        <a href="{{ route('backend.transit-routes.index') }}" class="btn btn-outline-primary"><i class="ti ti-route me-1"></i>Routes</a>
        <a href="{{ route('backend.suggestions.index') }}" class="btn btn-primary"><i class="ti ti-message-2 me-1"></i>Review suggestions</a>
    </x-admin.page-head>

    {{-- Work to do --}}
    <h2 class="y-section-title">Work to do</h2>
    <p class="y-section-sub">Things waiting on someone. Each card opens the right page.</p>
    <div class="row g-3 mb-4">
        <div class="col-lg-4 col-md-6">
            <a href="{{ route('backend.suggestions.index') }}" class="card y-todo">
                <span class="y-todo-icon {{ $todo['pending'] ? 'y-tone-warn' : 'y-tone-good' }}" aria-hidden="true">
                    <i class="ti {{ $todo['pending'] ? 'ti-message-2' : 'ti-circle-check' }}"></i>
                </span>
                <span>
                    <span class="y-todo-count d-block">{{ number_format($todo['pending']) }}</span>
                    <span class="y-todo-title d-block">Suggestions waiting for review</span>
                    <span class="y-todo-sub d-block">
                        @if ($todo['oldest_pending'])
                            Oldest sent {{ $todo['oldest_pending']->diffForHumans() }}
                        @else
                            All caught up
                        @endif
                    </span>
                </span>
                <i class="ti ti-chevron-right y-todo-go" aria-hidden="true"></i>
            </a>
        </div>
        <div class="col-lg-4 col-md-6">
            <a href="{{ route('backend.buses.index') }}" class="card y-todo">
                <span class="y-todo-icon {{ $todo['buses_no_trips'] ? 'y-tone-info' : 'y-tone-good' }}" aria-hidden="true">
                    <i class="ti {{ $todo['buses_no_trips'] ? 'ti-calendar-time' : 'ti-circle-check' }}"></i>
                </span>
                <span>
                    <span class="y-todo-count d-block">{{ number_format($todo['buses_no_trips']) }}</span>
                    <span class="y-todo-title d-block">Active buses with no trips</span>
                    <span class="y-todo-sub d-block">Riders can't find these buses until they have a timetable.</span>
                </span>
                <i class="ti ti-chevron-right y-todo-go" aria-hidden="true"></i>
            </a>
        </div>
        <div class="col-lg-4 col-md-6">
            <a href="{{ route('backend.transit-routes.index') }}" class="card y-todo">
                <span class="y-todo-icon {{ $todo['inactive_routes'] ? 'y-tone-bad' : 'y-tone-good' }}" aria-hidden="true">
                    <i class="ti {{ $todo['inactive_routes'] ? 'ti-route' : 'ti-circle-check' }}"></i>
                </span>
                <span>
                    <span class="y-todo-count d-block">{{ number_format($todo['inactive_routes']) }}</span>
                    <span class="y-todo-title d-block">Inactive routes</span>
                    <span class="y-todo-sub d-block">Switched off and hidden from the app. Re-enable or remove them.</span>
                </span>
                <i class="ti ti-chevron-right y-todo-go" aria-hidden="true"></i>
            </a>
        </div>
    </div>

    {{-- Network counts --}}
    <h2 class="y-section-title">Transit network</h2>
    <p class="y-section-sub">Everything in the database. Only active items are shown in the app.</p>
    <div class="row g-3 mb-4">
        @foreach ($network as $tile)
            <div class="col-xl col-md-4 col-6">
                <a href="{{ route($tile['route']) }}" class="card y-stat">
                    <span class="y-stat-top">
                        <span class="y-stat-label">{{ $tile['label'] }}</span>
                        <span class="y-stat-icon" aria-hidden="true"><i class="ti ti-{{ $tile['icon'] }}"></i></span>
                    </span>
                    <span class="y-stat-value d-block">{{ number_format($tile['total']) }}</span>
                    <span class="y-stat-meta d-block">
                        {{ number_format($tile['active']) }} active
                        @if ($tile['inactive'])
                            · {{ number_format($tile['inactive']) }} inactive
                        @endif
                    </span>
                    <span class="y-stat-link">View {{ strtolower($tile['label']) }} <i class="ti ti-arrow-right"></i></span>
                </a>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        {{-- Recent activity: activity logs are admin / developer only --}}
        @if ($canSeeActivity)
        <div class="{{ $health ? 'col-lg-7' : 'col-12' }}">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <h2 class="y-section-title">Recent activity</h2>
                            <p class="y-section-sub">The latest changes, by staff in this panel or by app users.</p>
                        </div>
                        <a href="{{ route('backend.activity-logs.index') }}" class="btn btn-sm btn-light">See all</a>
                    </div>
                    @if (count($activity))
                        <ul class="y-feed">
                            @foreach ($activity as $a)
                                <li>
                                    <span class="y-feed-dot {{ $a['tone'] }}" aria-hidden="true"><i class="ti ti-{{ $a['icon'] }}"></i></span>
                                    <div class="flex-grow-1">
                                        <div class="y-feed-text"><strong>{{ $a['actor'] }}</strong> {{ $a['verb'] }} {{ $a['what'] }}</div>
                                        <div class="y-feed-time" title="{{ $a['when']?->format('d M Y H:i') }}">{{ $a['when']?->diffForHumans() }}</div>
                                    </div>
                                    <a href="{{ route('backend.activity-logs.show', $a['id']) }}" class="btn btn-sm btn-light align-self-center"
                                        title="View details" aria-label="View details"><i class="ti ti-chevron-right"></i></a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="y-muted mb-0">No changes recorded yet.</p>
                    @endif
                </div>
            </div>
        </div>
        @endif

        {{-- Health summary (admin / developer) --}}
        @if ($health)
            @php
                $v = $health['verdicts'];
                $o = $health['overview'];
                $overall = $statusMeta[$v['overall']];
            @endphp
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h2 class="y-section-title">System health</h2>
                                <p class="y-section-sub">API and database, last 24 hours.</p>
                            </div>
                            <a href="{{ route('backend.monitoring.index') }}" class="btn btn-sm btn-light">Details</a>
                        </div>

                        <div class="d-flex align-items-center gap-3 p-3 rounded-3 mb-3 {{ $overall[2] }}">
                            <i class="ti {{ $overall[1] }} fs-2" aria-hidden="true"></i>
                            <div>
                                <div class="fw-semibold">
                                    {{ ['good' => 'Everything looks healthy', 'warning' => 'A few things need a look', 'critical' => 'Something needs attention now'][$v['overall']] }}
                                </div>
                                <div class="small">{{ number_format($o['requests']) }} API requests today</div>
                            </div>
                        </div>

                        @foreach ([
                            'speed' => ['Speed', number_format($o['p95_ms']) . ' ms (95% of requests)'],
                            'errors' => ['Reliability', $o['error_rate'] . '% server errors'],
                            'security' => ['Security', number_format($o['security']) . ' events'],
                            'database' => ['Database', number_format($o['slow_queries']) . ' slow queries'],
                        ] as $key => [$label, $detail])
                            @php $m = $statusMeta[$v[$key]]; @endphp
                            <div class="d-flex align-items-center justify-content-between py-2 {{ ! $loop->last ? 'border-bottom' : '' }}">
                                <div>
                                    <div class="fw-semibold small">{{ $label }}</div>
                                    <div class="small y-muted">{{ $detail }}</div>
                                </div>
                                <span class="y-pill {{ $m[2] }}"><i class="ti {{ $m[1] }}"></i>{{ $m[0] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
