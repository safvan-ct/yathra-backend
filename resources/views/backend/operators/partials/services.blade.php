{{-- Service log tab (read-only; owners keep it in Yathra Fleet). Last 100 records. --}}
<p class="y-section-sub">Work done on the buses, as noted by the owner in Yathra Fleet. Read-only here.</p>
@if ($records->isEmpty())
    <p class="y-muted py-4 text-center mb-0">No service records.</p>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr><th>Date</th><th>Bus</th><th>Work</th><th class="text-end">Cost</th><th>Next due</th></tr>
            </thead>
            <tbody>
                @foreach ($records as $record)
                    @php $due = $record->next_due_on && $record->next_due_on->lte(today()->addDays(\App\Models\BusServiceRecord::WARN_DAYS)); @endphp
                    <tr>
                        <td class="text-nowrap">{{ $record->date->format('d M Y') }}</td>
                        <td>{{ $record->bus ? $record->bus->bus_name . ' · ' . $record->bus->bus_number : '—' }}</td>
                        <td><div class="y-cell"><span>{{ $record->work }}</span>@if ($record->note)<span class="y-muted">{{ $record->note }}</span>@endif</div></td>
                        <td class="text-end text-nowrap">{{ $record->cost !== null ? '₹' . number_format($record->cost, 2) : '—' }}</td>
                        <td class="text-nowrap">
                            @if ($record->next_due_on)
                                {{ $record->next_due_on->format('d M Y') }}
                                @if ($due)<span class="y-pill y-tone-warn ms-1"><i class="ti ti-tool"></i>Due</span>@endif
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
