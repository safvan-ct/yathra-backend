<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label text-muted fw-bold">Actor</label>
        <div class="p-2 bg-light rounded shadow-sm">
            <strong>{{ $actorName }}</strong>
            <span class="badge bg-soft-info text-info rounded-pill ms-2">
                {{ class_basename($log->actor_type) }} #{{ $log->actor_id }}
            </span>
        </div>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label text-muted fw-bold">Date & Time</label>
        <div class="p-2 bg-light rounded shadow-sm">
            {{ $log->created_at->format('M d, Y h:i:s A') }} ({{ $log->created_at->diffForHumans() }})
        </div>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label text-muted fw-bold">Action</label>
        <div class="p-2 bg-light rounded shadow-sm">
            <span
                class="badge bg-{{ str_contains($log->action, 'delete') ? 'danger' : (str_starts_with($log->action, 'update') ? 'warning' : 'success') }} px-3 rounded-pill">
                {{ strtoupper($log->action) }}
            </span>
        </div>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label text-muted fw-bold">Model</label>
        <div class="p-2 bg-light rounded shadow-sm">
            <strong>{{ $modelName }}</strong>
            @if ($log->model_type)
                <span class="badge bg-soft-secondary text-secondary rounded-pill ms-2">
                    {{ class_basename($log->model_type) }}
                </span>
            @endif
        </div>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label text-muted fw-bold">IP Address</label>
        <div class="p-2 bg-light rounded shadow-sm">
            {{ $log->ip_address }}
        </div>
    </div>

    <div class="col-md-6 mb-3">
        <label class="form-label text-muted fw-bold">User Agent</label>
        <div class="p-2 bg-light rounded shadow-sm small text-wrap">
            {{ $log->user_agent }}
        </div>
    </div>

    @if ($log->changes)
        @php
            // Normalise the three stored shapes into rows of [field, before, after]:
            // created {new:{..}}, deleted {old:{..}}, updated {field:{old,new}}.
            $fmt = fn ($v) => $v === null ? '—' : (is_scalar($v) ? (is_bool($v) ? ($v ? 'true' : 'false') : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE));
            $rows = [];
            $c = $log->changes;
            if (isset($c['new']) && is_array($c['new']) && count($c) === 1) {
                foreach ($c['new'] as $k => $v) { $rows[] = [$k, null, $fmt($v)]; }
            } elseif (isset($c['old']) && is_array($c['old']) && count($c) === 1) {
                foreach ($c['old'] as $k => $v) { $rows[] = [$k, $fmt($v), null]; }
            } else {
                foreach ($c as $k => $v) {
                    $rows[] = is_array($v) && (array_key_exists('old', $v) || array_key_exists('new', $v))
                        ? [$k, $fmt($v['old'] ?? null), $fmt($v['new'] ?? null)]
                        : [$k, null, $fmt($v)];
                }
            }
        @endphp
        <div class="col-12 mt-3">
            <label class="form-label text-muted fw-bold">What changed</label>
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
                        @foreach ($rows as [$field, $before, $after])
                            <tr>
                                <th scope="row" class="fw-semibold" style="font-family: inherit;">{{ \Illuminate\Support\Str::headline($field) }}</th>
                                <td class="{{ $before !== null ? 'y-old' : '' }}">{{ $before ?? '—' }}</td>
                                <td class="{{ $after !== null ? 'y-new' : '' }}">{{ $after ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="small y-muted mt-1">Phone numbers are masked; PINs and passwords are never stored.</div>
        </div>
    @endif
</div>
