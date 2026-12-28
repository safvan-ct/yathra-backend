@php
    use App\Support\ActivityLogFormatter as Fmt;
    [$actionLabel] = Fmt::action($log->action);
@endphp
<div class="y-log-detail">
    {{-- One sentence an investigator can copy into a report --}}
    <div class="y-log-head">
        {!! Fmt::actionPill($log->action) !!}
        <p class="y-log-sentence mb-0">
            <strong>{{ $who }}</strong>
            {{ strtolower($actionLabel) }}
            @if ($log->model_type)
                {{ strtolower($type) }} <strong>{{ $record }}</strong>
                @if ($log->model_id)<span class="y-muted">#{{ $log->model_id }}</span>@endif
            @endif
            <span class="y-muted">· {{ $log->created_at->format('d M Y, g:i:s A') }} ({{ $log->created_at->diffForHumans() }})</span>
        </p>
    </div>

    <dl class="y-log-facts">
        <div>
            <dt>From where</dt>
            <dd><i class="ti ti-{{ $source[1] }}" aria-hidden="true"></i> {{ $source[0] }}</dd>
        </div>
        <div>
            <dt>Account</dt>
            <dd>
                @if ($log->actor_type)
                    {{ Fmt::type($log->actor_type) }} #{{ $log->actor_id }}
                @else
                    <span class="y-muted">None (server command or not signed in)</span>
                @endif
            </dd>
        </div>
        <div>
            <dt>IP address</dt>
            <dd>{{ $log->ip_address ?: '—' }}</dd>
        </div>
        <div>
            <dt>{{ $log->method ? 'Request' : 'Command' }}</dt>
            <dd class="text-break">{{ $log->method ? $log->method . ' /' . $log->route : ($log->route ?: '—') }}</dd>
        </div>
        <div class="y-log-facts-wide">
            <dt>Device / browser</dt>
            <dd class="small text-break">{{ $log->user_agent ?: '—' }}</dd>
        </div>
    </dl>

    <div class="y-log-links">
        @if ($recordUrl)
            <a class="btn btn-sm btn-light-primary" href="{{ $recordUrl }}"><i class="ti ti-link me-1"></i>Open this {{ strtolower($type) }}</a>
        @elseif ($log->model_type && $log->model_id)
            <span class="y-pill y-tone-warn"><i class="ti ti-trash"></i>Record removed or no page for it</span>
        @endif
        @isset($links['record'])
            <a class="btn btn-sm btn-light" href="{{ $links['record'] }}"><i class="ti ti-history me-1"></i>History of this record</a>
        @endisset
        @isset($links['actor'])
            <a class="btn btn-sm btn-light" href="{{ $links['actor'] }}"><i class="ti ti-user me-1"></i>Everything by {{ $who }}</a>
        @endisset
        @isset($links['ip'])
            <a class="btn btn-sm btn-light" href="{{ $links['ip'] }}"><i class="ti ti-world me-1"></i>Everything from this IP</a>
        @endisset
        @isset($links['people'])
            <a class="btn btn-sm btn-light" href="{{ $links['people'] }}"><i class="ti ti-id me-1"></i>Customer profile</a>
        @endisset
    </div>

    @if ($rows)
        <h6 class="y-log-h">What changed</h6>
        <div class="table-responsive border rounded-3">
            <table class="table table-sm mb-0 y-diff">
                <thead>
                    <tr>
                        <th style="width: 26%;">Field</th>
                        <th>Before</th>
                        <th>After</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as [$field, $label, $before, $after])
                        <tr>
                            <th scope="row" class="fw-semibold" title="{{ $field }}">{{ $label }}</th>
                            <td class="{{ $before !== null ? 'y-old' : '' }}">{{ $before ?? '—' }}</td>
                            <td class="{{ $after !== null ? 'y-new' : '' }}">{{ $after ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="small y-muted mt-1">Phone numbers are masked; PINs and passwords are never stored.</div>
    @elseif (in_array($log->action, ['signed_in', 'signed_out'], true))
        <p class="y-muted small mb-0">Sign-in and sign-out entries have no field changes.</p>
    @endif

    @if ($related->isNotEmpty())
        <h6 class="y-log-h">Done in the same action <span class="y-muted fw-normal">({{ $related->count() }}{{ $related->count() === 50 ? '+' : '' }} more)</span></h6>
        <ul class="y-log-related">
            @foreach ($related as $item)
                <li>
                    {!! Fmt::actionPill($item->action) !!}
                    <span>{{ Fmt::type($item->model_type) }}
                        <strong>{{ $item->subject_label ?? ($item->model_id ? '#' . $item->model_id : '') }}</strong></span>
                    <span class="y-muted small ms-auto">{{ $item->created_at->format('g:i:s A') }}</span>
                    <button type="button" class="btn btn-sm btn-light-primary y-log-view" data-id="{{ $item->id }}"
                        title="Details" aria-label="Details of entry {{ $item->id }}"><i class="ti ti-eye"></i></button>
                </li>
            @endforeach
        </ul>
        <a class="small" href="{{ route('backend.activity-logs.index', ['request' => $log->request_id, 'range' => 'all']) }}">Show all of them in the list</a>
    @endif

    <p class="y-muted small mt-3 mb-0">Entry #{{ $log->id }}. Log entries cannot be edited or deleted; they are kept {{ (int) config('security.activity_logs.retention_days', 365) }} days.</p>
</div>
