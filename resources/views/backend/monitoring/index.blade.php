@extends('layouts.backend')

@php
    // Status meta: never colour alone - every badge carries an icon and a word.
    $statusMeta = [
        'good'     => ['label' => 'Healthy', 'icon' => 'ti-circle-check'],
        'warning'  => ['label' => 'Watch', 'icon' => 'ti-alert-triangle'],
        'critical' => ['label' => 'Problem', 'icon' => 'ti-alert-octagon'],
    ];
    $o = $report['overview'];
    $v = $report['verdicts'];
    $u = $report['usage'];
    $db = $report['database'];
    $sec = $report['security'];
    $overallText = [
        'good'     => ['Everything looks healthy', 'The API is fast, errors are rare and nothing unusual is happening.'],
        'warning'  => ['A few things need a look', 'Nothing is broken, but at least one area below is outside its normal range.'],
        'critical' => ['Something needs attention now', 'At least one area below is in the problem range. Start with the red cards.'],
    ][$v['overall']];
@endphp

@push('styles')
    <style>
        .sh-root {
            --status-good: #0aac23;
            --status-warning: #fbb315;
            --status-critical: #dc3c3d;
            --series-1: #257de0;
            --series-2: #f47230;
            --text-primary: #191919;
            --text-secondary: #666666;
        }

        .sh-badge {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            padding: .2rem .6rem;
            border-radius: 999px;
            font-size: .78rem;
            font-weight: 600;
            color: var(--text-primary);
            background: #f2f2f2;
            white-space: nowrap;
        }

        .sh-badge i { font-size: 1rem; }
        .sh-badge.good { background: rgba(10, 172, 35, .12); }
        .sh-badge.good i { color: var(--status-good); }
        .sh-badge.warning { background: rgba(251, 179, 21, .18); }
        .sh-badge.warning i { color: #b07a00; }
        .sh-badge.critical { background: rgba(220, 60, 61, .12); }
        .sh-badge.critical i { color: var(--status-critical); }

        .sh-banner { border-left: 6px solid var(--status-good); }
        .sh-banner.warning { border-left-color: var(--status-warning); }
        .sh-banner.critical { border-left-color: var(--status-critical); }
        .sh-banner .sh-banner-icon { font-size: 2.4rem; color: var(--status-good); }
        .sh-banner.warning .sh-banner-icon { color: #b07a00; }
        .sh-banner.critical .sh-banner-icon { color: var(--status-critical); }

        .sh-kpi .sh-kpi-value { font-size: 1.9rem; font-weight: 700; color: var(--text-primary); line-height: 1.1; }
        .sh-kpi .sh-kpi-unit { font-size: .95rem; font-weight: 500; color: var(--text-secondary); }
        .sh-kpi .sh-kpi-help { color: var(--text-secondary); font-size: .82rem; }
        .sh-mini { color: var(--text-secondary); font-size: .8rem; }
        .sh-mini strong { color: var(--text-primary); font-size: 1.15rem; display: block; }

        .sh-help { color: var(--text-secondary); font-size: .85rem; }
        .sh-table th { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--text-secondary); }
        .sh-table td { vertical-align: middle; font-size: .88rem; }
        .sh-sql { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .78rem; white-space: pre-wrap; word-break: break-word; max-width: 520px; }
        .sh-chart { min-height: 260px; }
        .nav-tabs .nav-link { font-weight: 500; }
    </style>
@endpush

@section('content')
    <div class="sh-root">

        {{-- Header + range filter (one row, above everything) --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h4 class="mb-0 fw-bold"><i class="ti ti-activity-heartbeat me-2 text-primary"></i>System Health</h4>
                <div class="sh-help">
                    How the API and app are doing. {{ $report['range_label'] }} · updated
                    {{ $report['generated']->format('d M, H:i') }} (numbers refresh every minute)
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="btn-group" role="group" aria-label="Time range">
                    @foreach ($ranges as $key => $meta)
                        <a href="{{ route('backend.monitoring.index', ['range' => $key]) }}"
                            class="btn btn-sm {{ $report['range'] === $key ? 'btn-primary' : 'btn-outline-primary' }}">{{ $meta[0] }}</a>
                    @endforeach
                </div>
                <a href="{{ route('backend.monitoring.index', ['range' => $report['range']]) }}"
                    class="btn btn-sm btn-light" title="Refresh"><i class="ti ti-refresh"></i></a>
            </div>
        </div>

        {{-- Overall verdict --}}
        <div class="card border-0 shadow-sm mb-3 sh-banner {{ $v['overall'] }}">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="ti {{ $statusMeta[$v['overall']]['icon'] }} sh-banner-icon"></i>
                <div>
                    <h5 class="mb-1">{{ $overallText[0] }}</h5>
                    <div class="sh-help mb-0">{{ $overallText[1] }}</div>
                </div>
            </div>
        </div>

        {{-- Four headline cards --}}
        <div class="row g-3 mb-3">
            @php
                $cards = [
                    [
                        'title' => 'Speed',
                        'icon' => 'ti-bolt',
                        'status' => $v['speed'],
                        'value' => number_format($o['p95_ms']),
                        'unit' => 'ms',
                        'help' => $o['requests']
                            ? '95% of requests finished within this time. Average: ' . number_format($o['avg_ms']) . ' ms.'
                            : 'No API requests recorded in this period yet.',
                        'target' => 'Healthy below ' . number_format(\App\Services\MonitoringService::P95_GOOD_MS) . ' ms',
                    ],
                    [
                        'title' => 'Reliability',
                        'icon' => 'ti-shield-check',
                        'status' => $v['errors'],
                        'value' => rtrim(rtrim(number_format($o['error_rate'], 2), '0'), '.'),
                        'unit' => '% errors',
                        'help' => number_format($o['server_errors']) . ' of ' . number_format($o['requests']) . ' requests failed because of a problem on our side.',
                        'target' => 'Healthy below ' . \App\Services\MonitoringService::ERROR_GOOD . '%',
                    ],
                    [
                        'title' => 'Security',
                        'icon' => 'ti-lock',
                        'status' => $v['security'],
                        'value' => number_format($o['security']),
                        'unit' => 'events',
                        'help' => 'Wrong passwords, blocked floods, expired logins and other suspicious attempts.',
                        'target' => 'Healthy up to ' . \App\Services\MonitoringService::SECURITY_GOOD,
                    ],
                    [
                        'title' => 'Database',
                        'icon' => 'ti-database',
                        'status' => $v['database'],
                        'value' => number_format($o['slow_queries']),
                        'unit' => 'slow queries',
                        'help' => 'Database queries that took longer than ' . $db['threshold_ms'] . ' ms.',
                        'target' => 'Healthy at 0',
                    ],
                ];
            @endphp

            @foreach ($cards as $card)
                <div class="col-xl-3 col-md-6">
                    <div class="card border-0 shadow-sm h-100 sh-kpi">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <span class="fw-semibold"><i class="ti {{ $card['icon'] }} me-1"></i>{{ $card['title'] }}</span>
                                <span class="sh-badge {{ $card['status'] }}">
                                    <i class="ti {{ $statusMeta[$card['status']]['icon'] }}"></i>{{ $statusMeta[$card['status']]['label'] }}
                                </span>
                            </div>
                            <div class="sh-kpi-value">{{ $card['value'] }} <span class="sh-kpi-unit">{{ $card['unit'] }}</span></div>
                            <div class="sh-kpi-help mt-2">{{ $card['help'] }}</div>
                            <div class="sh-kpi-help mt-1"><i class="ti ti-target"></i> {{ $card['target'] }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Small numbers row --}}
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <div class="row text-center g-3">
                    <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($o['requests']) }}</strong>API requests</div>
                    <div class="col-6 col-md-2 sh-mini"><strong>{{ $o['avg_queries'] }}</strong>DB queries per request</div>
                    <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($o['client_errors']) }}</strong>Client errors (4xx)</div>
                    <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['active_users']) }}</strong>Active app users</div>
                    <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['new_users']) }}</strong>New sign-ups</div>
                    <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['pending']) }}</strong>Suggestions waiting</div>
                </div>
            </div>
        </div>

        {{-- Detail tabs --}}
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-0 pb-0">
                <ul class="nav nav-tabs card-header-tabs" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-api" type="button"><i class="ti ti-api me-1"></i>API performance</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-security" type="button"><i class="ti ti-lock me-1"></i>Security</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-db" type="button"><i class="ti ti-database me-1"></i>Database</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-usage" type="button"><i class="ti ti-users me-1"></i>App usage</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-help" type="button"><i class="ti ti-help me-1"></i>What do these mean?</button></li>
                </ul>
            </div>

            <div class="card-body tab-content">

                {{-- ================= API PERFORMANCE ================= --}}
                <div class="tab-pane fade show active" id="tab-api" role="tabpanel">
                    <div class="row g-4">
                        <div class="col-lg-6">
                            <h6 class="mb-0">Requests</h6>
                            <div class="sh-help mb-2">How many calls the app made to the API in each {{ $report['range'] === '24h' ? 'hour' : 'day' }}.</div>
                            <div id="chart-requests" class="sh-chart" role="img" aria-label="Requests over time"></div>
                        </div>
                        <div class="col-lg-6">
                            <h6 class="mb-0">Average response time (ms)</h6>
                            <div class="sh-help mb-2">How long the API took to answer. Lower is better; gaps mean no traffic.</div>
                            <div id="chart-latency" class="sh-chart" role="img" aria-label="Average response time over time"></div>
                        </div>
                        <div class="col-12">
                            <details>
                                <summary class="sh-help">Show these charts as a table</summary>
                                <div class="table-responsive mt-2" style="max-height: 300px;">
                                    <table class="table table-sm sh-table">
                                        <thead><tr><th>Time</th><th class="text-end">Requests</th><th class="text-end">Avg ms</th><th class="text-end">Server errors</th></tr></thead>
                                        <tbody>
                                            @foreach ($report['timeline'] as $p)
                                                <tr><td>{{ $p['label'] }}</td><td class="text-end">{{ number_format($p['requests']) }}</td><td class="text-end">{{ $p['avg_ms'] ?? '–' }}</td><td class="text-end">{{ $p['errors'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        </div>

                        <div class="col-12">
                            <h6 class="mb-0">Slowest endpoints</h6>
                            <div class="sh-help mb-2">The API addresses that take longest on average. A <i class="ti ti-database"></i> means the endpoint runs many database queries per call, often a missing <code>with()</code> (N+1).</div>
                            <div class="table-responsive">
                                <table class="table table-hover sh-table">
                                    <thead><tr><th>Endpoint</th><th>Status</th><th class="text-end">Calls</th><th class="text-end">Avg ms</th><th class="text-end">Slowest ms</th><th class="text-end">Queries / call</th><th class="text-end">Server errors</th></tr></thead>
                                    <tbody>
                                        @forelse ($report['slowest'] as $row)
                                            <tr>
                                                <td><code>{{ $row['endpoint'] }}</code></td>
                                                <td><span class="sh-badge {{ $row['status'] }}"><i class="ti {{ $statusMeta[$row['status']]['icon'] }}"></i>{{ $statusMeta[$row['status']]['label'] }}</span></td>
                                                <td class="text-end">{{ number_format($row['calls']) }}</td>
                                                <td class="text-end fw-semibold">{{ number_format($row['avg_ms']) }}</td>
                                                <td class="text-end">{{ number_format($row['max_ms']) }}</td>
                                                <td class="text-end">{{ $row['avg_queries'] }} @if ($row['many_queries'])<i class="ti ti-database text-danger" title="Many queries per call"></i>@endif</td>
                                                <td class="text-end">{{ $row['errors'] }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="7" class="text-center sh-help py-4">No API requests recorded in this period yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="col-12">
                            <h6 class="mb-0">Endpoints returning errors</h6>
                            <div class="sh-help mb-2">Failed calls grouped by endpoint. Expired logins (401) and form mistakes (422) are left out because they are normal.</div>
                            <div class="table-responsive">
                                <table class="table table-hover sh-table">
                                    <thead><tr><th>Endpoint</th><th>Code</th><th>Meaning</th><th class="text-end">Times</th><th>Last seen</th></tr></thead>
                                    <tbody>
                                        @forelse ($report['failing'] as $row)
                                            <tr>
                                                <td><code>{{ $row['endpoint'] }}</code></td>
                                                <td>{{ $row['status'] }}</td>
                                                <td>
                                                    @if ($row['status'] >= 500)
                                                        <span class="sh-badge critical"><i class="ti ti-alert-octagon"></i>{{ $row['meaning'] }}</span>
                                                    @else
                                                        {{ $row['meaning'] }}
                                                    @endif
                                                </td>
                                                <td class="text-end">{{ number_format($row['hits']) }}</td>
                                                <td>{{ $row['last_seen']->diffForHumans() }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center sh-help py-4"><i class="ti ti-circle-check text-success"></i> No failing endpoints in this period.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ================= SECURITY ================= --}}
                <div class="tab-pane fade" id="tab-security" role="tabpanel">
                    <div class="row g-4">
                        <div class="col-lg-6">
                            <h6 class="mb-0">What happened</h6>
                            <div class="sh-help mb-2">Each kind of event, counted for {{ strtolower($report['range_label']) }}. Phone numbers and emails are masked.</div>
                            <table class="table sh-table">
                                <tbody>
                                    @foreach ($sec['types'] as $t)
                                        <tr>
                                            <td>{{ $t['label'] }}</td>
                                            <td class="text-end fw-semibold">{{ number_format($t['total']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="col-lg-6">
                            <h6 class="mb-0">Most active addresses (IP)</h6>
                            <div class="sh-help mb-2">One address with many events is usually a bot or someone guessing passwords. A few events per address is normal.</div>
                            <table class="table sh-table">
                                <thead><tr><th>IP address</th><th class="text-end">Events</th><th>Last seen</th></tr></thead>
                                <tbody>
                                    @forelse ($sec['top_ips'] as $ip)
                                        <tr>
                                            <td><code>{{ $ip['ip'] }}</code></td>
                                            <td class="text-end fw-semibold">{{ number_format($ip['total']) }}</td>
                                            <td>{{ $ip['last_seen']->diffForHumans() }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="text-center sh-help py-4"><i class="ti ti-circle-check text-success"></i> No security events in this period.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="col-12">
                            <h6 class="mb-0">Latest events</h6>
                            <div class="sh-help mb-2">The 25 most recent. Repeated "too many requests" from one address are stored once a minute.</div>
                            <div class="table-responsive">
                                <table class="table table-hover sh-table">
                                    <thead><tr><th>When</th><th>Event</th><th>Account</th><th>Endpoint</th><th>IP address</th></tr></thead>
                                    <tbody>
                                        @forelse ($sec['recent'] as $e)
                                            <tr>
                                                <td title="{{ $e['time']->format('d M Y H:i:s') }}">{{ $e['time']->diffForHumans() }}</td>
                                                <td>{{ $e['label'] }}</td>
                                                <td>{{ $e['identifier'] ?? '–' }}</td>
                                                <td><code>{{ $e['route'] ?? '–' }}</code></td>
                                                <td><code>{{ $e['ip'] ?? '–' }}</code></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center sh-help py-4">Nothing recorded yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ================= DATABASE ================= --}}
                <div class="tab-pane fade" id="tab-db" role="tabpanel">
                    <div class="row g-4">
                        <div class="col-lg-4">
                            <h6 class="mb-2">Connection</h6>
                            <table class="table sh-table">
                                <tbody>
                                    <tr><td>Status</td><td class="text-end">
                                        @if ($db['ping_ms'] !== null)
                                            <span class="sh-badge good"><i class="ti ti-circle-check"></i>Connected</span>
                                        @else
                                            <span class="sh-badge critical"><i class="ti ti-alert-octagon"></i>Not reachable</span>
                                        @endif
                                    </td></tr>
                                    <tr><td>Round trip</td><td class="text-end">{{ $db['ping_ms'] !== null ? $db['ping_ms'] . ' ms' : '–' }}</td></tr>
                                    <tr><td>Engine</td><td class="text-end">{{ $db['driver'] }} {{ $db['version'] }}</td></tr>
                                    <tr><td>Slow query limit</td><td class="text-end">{{ $db['threshold_ms'] }} ms</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="col-lg-8">
                            <h6 class="mb-0">Largest tables</h6>
                            <div class="sh-help mb-2">Row counts are MySQL estimates. The monitoring tables (<code>api_request_logs</code>, <code>security_events</code>, <code>slow_queries</code>) keep 30 days and are cleaned every night.</div>
                            <table class="table table-sm sh-table">
                                <thead><tr><th>Table</th><th class="text-end">Rows (approx.)</th><th class="text-end">Size</th></tr></thead>
                                <tbody>
                                    @forelse ($db['tables'] as $t)
                                        <tr><td><code>{{ $t['name'] }}</code></td><td class="text-end">{{ number_format($t['rows']) }}</td><td class="text-end">{{ number_format($t['size_mb'], 2) }} MB</td></tr>
                                    @empty
                                        <tr><td colspan="3" class="text-center sh-help py-4">Table sizes are only available on MySQL.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="col-12">
                            <h6 class="mb-0">Slow queries</h6>
                            <div class="sh-help mb-2">Queries slower than {{ $db['threshold_ms'] }} ms, grouped. Values are shown as <code>?</code>: user data is never stored. A query seen many times usually needs an index.</div>
                            <div class="table-responsive">
                                <table class="table table-hover sh-table">
                                    <thead><tr><th>Query</th><th class="text-end">Times</th><th class="text-end">Avg ms</th><th class="text-end">Slowest ms</th><th>From endpoint</th><th>Last seen</th></tr></thead>
                                    <tbody>
                                        @forelse ($db['slow'] as $q)
                                            <tr>
                                                <td><div class="sh-sql">{{ \Illuminate\Support\Str::limit($q['sql'], 400) }}</div></td>
                                                <td class="text-end fw-semibold">{{ number_format($q['seen']) }}</td>
                                                <td class="text-end">{{ number_format($q['avg_ms']) }}</td>
                                                <td class="text-end">{{ number_format($q['max_ms']) }}</td>
                                                <td><code>{{ $q['route'] }}</code></td>
                                                <td>{{ $q['last_seen']->diffForHumans() }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-center sh-help py-4"><i class="ti ti-circle-check text-success"></i> No slow queries in this period.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ================= APP USAGE ================= --}}
                <div class="tab-pane fade" id="tab-usage" role="tabpanel">
                    <div class="row g-3 mb-2 text-center">
                        <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['total_users']) }}</strong>Registered users</div>
                        <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['new_users']) }}</strong>New sign-ups</div>
                        <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['active_users']) }}</strong>Active users</div>
                        <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['pending']) }}</strong>Waiting for review</div>
                        <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['approved']) }}</strong>Approved</div>
                        <div class="col-6 col-md-2 sh-mini"><strong>{{ number_format($u['rejected']) }}</strong>Rejected</div>
                    </div>
                    <div class="sh-help text-center mb-3">"Active" means signed-in users who used the app in this period. Approved and rejected count reviews done in this period.</div>

                    <div class="row g-4">
                        <div class="col-lg-7">
                            <h6 class="mb-0">Suggestions submitted vs approved</h6>
                            <div class="sh-help mb-2">Contributions from users each {{ $report['range'] === '24h' ? 'hour' : 'day' }}.</div>
                            <div id="chart-suggestions" class="sh-chart" role="img" aria-label="Suggestions submitted and approved over time"></div>
                            <details class="mt-2">
                                <summary class="sh-help">Show as a table</summary>
                                <div class="table-responsive mt-2" style="max-height: 300px;">
                                    <table class="table table-sm sh-table">
                                        <thead><tr><th>Time</th><th class="text-end">Submitted</th><th class="text-end">Approved</th></tr></thead>
                                        <tbody>
                                            @foreach ($u['series'] as $p)
                                                <tr><td>{{ $p['label'] }}</td><td class="text-end">{{ $p['submitted'] }}</td><td class="text-end">{{ $p['approved'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        </div>
                        <div class="col-lg-5">
                            <h6 class="mb-0">Top contributors</h6>
                            <div class="sh-help mb-2">Users who sent the most suggestions in this period.</div>
                            <table class="table sh-table">
                                <thead><tr><th>User</th><th>Trust</th><th class="text-end">Sent</th><th class="text-end">Approved</th></tr></thead>
                                <tbody>
                                    @forelse ($u['top_contributors'] as $c)
                                        <tr>
                                            <td>{{ $c['name'] }}<div class="sh-help">{{ $c['phone'] }}</div></td>
                                            <td class="text-capitalize">{{ $c['trust_level'] }}</td>
                                            <td class="text-end fw-semibold">{{ $c['submitted'] }}</td>
                                            <td class="text-end">{{ $c['approved'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center sh-help py-4">No suggestions in this period.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- ================= GLOSSARY ================= --}}
                <div class="tab-pane fade" id="tab-help" role="tabpanel">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <dl class="mb-0">
                                <dt>Response time / "95% within"</dt>
                                <dd class="sh-help">How long the API takes to answer one request. "95% within 400 ms" means 95 of every 100 requests answered in 400 ms or less; it ignores rare outliers but catches real slowness.</dd>
                                <dt>Server errors (5xx)</dt>
                                <dd class="sh-help">The request failed because of a bug or outage on our side. These should be close to zero. Check <code>storage/logs/laravel.log</code> for details.</dd>
                                <dt>Client errors (4xx)</dt>
                                <dd class="sh-help">The request itself was wrong: missing login (401), not allowed (403), not found (404), invalid form (422) or too many requests (429). Some are normal.</dd>
                                <dt>Queries per request</dt>
                                <dd class="sh-help">How many database queries one API call runs. Under 10 is good; a high number usually means related data is loaded one row at a time.</dd>
                            </dl>
                        </div>
                        <div class="col-md-6">
                            <dl class="mb-0">
                                <dt>Too many requests (rate limiting)</dt>
                                <dd class="sh-help">Each person or address may only make so many calls a minute (public 60, signed-in 120, changes 30, suggestions 10 an hour). Extra calls are blocked to stop scrapers and password guessing.</dd>
                                <dt>Account locked</dt>
                                <dd class="sh-help">After 5 wrong PINs or passwords the account is blocked for 15 minutes.</dd>
                                <dt>Slow query</dt>
                                <dd class="sh-help">A single database query that took longer than {{ $db['threshold_ms'] }} ms. Seen often, it usually needs an index.</dd>
                                <dt>Status badges</dt>
                                <dd class="sh-help mb-0">
                                    <span class="sh-badge good"><i class="ti ti-circle-check"></i>Healthy</span> normal ·
                                    <span class="sh-badge warning"><i class="ti ti-alert-triangle"></i>Watch</span> outside normal, keep an eye on it ·
                                    <span class="sh-badge critical"><i class="ti ti-alert-octagon"></i>Problem</span> needs action
                                </dd>
                            </dl>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('backend/js/plugins/apexcharts.min.js') }}"></script>
    <script>
        (function () {
            const timeline = @json($report['timeline']);
            const usage = @json($u['series']);
            const css = getComputedStyle(document.querySelector('.sh-root'));
            const c = (name) => css.getPropertyValue(name).trim();

            // Shared, recessive styling: thin marks, light grid, text in text inks.
            const base = {
                chart: { height: 260, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: c('--text-secondary') },
                grid: { borderColor: '#ececec', strokeDashArray: 0, xaxis: { lines: { show: false } } },
                dataLabels: { enabled: false },
                legend: { show: false },
                xaxis: { categories: timeline.map(p => p.label), tickAmount: 8, labels: { rotate: 0, hideOverlappingLabels: true }, axisTicks: { show: false } },
                yaxis: { min: 0, forceNiceScale: true, labels: { formatter: v => Math.round(v).toLocaleString() } },
                tooltip: { shared: true, intersect: false },
            };

            new ApexCharts(document.querySelector('#chart-requests'), Object.assign({}, base, {
                chart: Object.assign({}, base.chart, { type: 'bar' }),
                series: [{ name: 'Requests', data: timeline.map(p => p.requests) }],
                colors: [c('--series-1')],
                plotOptions: { bar: { columnWidth: '70%', borderRadius: 4, borderRadiusApplication: 'end' } },
                stroke: { show: true, width: 2, colors: ['#ffffff'] },
            })).render();

            new ApexCharts(document.querySelector('#chart-latency'), Object.assign({}, base, {
                chart: Object.assign({}, base.chart, { type: 'line' }),
                series: [{ name: 'Average ms', data: timeline.map(p => p.avg_ms) }],
                colors: [c('--series-1')],
                stroke: { width: 2, curve: 'straight' },
                markers: { size: 0, hover: { size: 5 } },
                tooltip: { shared: true, intersect: false, y: { formatter: v => v === null ? 'no traffic' : v + ' ms' } },
            })).render();

            new ApexCharts(document.querySelector('#chart-suggestions'), Object.assign({}, base, {
                chart: Object.assign({}, base.chart, { type: 'bar' }),
                series: [
                    { name: 'Submitted', data: usage.map(p => p.submitted) },
                    { name: 'Approved', data: usage.map(p => p.approved) },
                ],
                colors: [c('--series-1'), c('--series-2')],
                legend: { show: true, position: 'top', horizontalAlign: 'left', labels: { colors: c('--text-primary') } },
                xaxis: Object.assign({}, base.xaxis, { categories: usage.map(p => p.label) }),
                plotOptions: { bar: { columnWidth: '70%', borderRadius: 4, borderRadiusApplication: 'end' } },
                stroke: { show: true, width: 2, colors: ['#ffffff'] },
            })).render();

            // Charts inside hidden tabs need a resize once their tab is shown; keep the tab in the URL.
            document.querySelectorAll('button[data-bs-toggle="tab"]').forEach(btn => {
                btn.addEventListener('shown.bs.tab', e => {
                    window.dispatchEvent(new Event('resize'));
                    history.replaceState(null, '', e.target.dataset.bsTarget);
                });
            });
            if (location.hash) {
                const btn = document.querySelector(`button[data-bs-target="${location.hash}"]`);
                if (btn && window.bootstrap) bootstrap.Tab.getOrCreateInstance(btn).show();
            }
            // Range links keep the open tab.
            document.querySelectorAll('.btn-group a').forEach(a => a.addEventListener('click', () => { a.href = a.href.split('#')[0] + location.hash; }));
        })();
    </script>
@endpush
