{{-- Money tab (read-only): one month of the owner's collection and expenses, per bus. --}}
@php $rupees = fn ($v) => '₹' . number_format((float) $v, 2); @endphp
<div class="y-op-tab-head">
    <p class="y-section-sub mb-0">Collection and expenses noted by the owner in Yathra Fleet. Read-only here.</p>
    <label class="d-flex align-items-center gap-2 mb-0">
        <span class="small y-muted">Month</span>
        <input type="month" class="form-control form-control-sm" id="opMoneyMonth" value="{{ $month }}" max="{{ now()->format('Y-m') }}" style="width: auto;">
    </label>
</div>
<div class="row g-3 mb-3">
    @foreach ([['Income', $data['income'], 'cash', 'y-tone-good'], ['Expenses', $data['expense'], 'receipt', 'y-tone-bad'], ['Profit', $data['profit'], 'coin', 'y-tone-brand']] as [$label, $value, $icon, $tone])
        <div class="col-md-4">
            <div class="card y-stat">
                <span class="y-stat-top"><span class="y-stat-label">{{ $label }}</span>
                    <span class="y-stat-icon {{ $tone }}" aria-hidden="true"><i class="ti ti-{{ $icon }}"></i></span></span>
                <span class="y-stat-value">{{ $rupees($value) }}</span>
            </div>
        </div>
    @endforeach
</div>
@if (empty($data['buses']))
    <p class="y-muted py-3 text-center mb-0">Nothing noted for {{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->format('F Y') }}.</p>
@else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Bus</th><th class="text-end">Income</th><th class="text-end">Expenses</th><th class="text-end">Profit</th></tr></thead>
            <tbody>
                @foreach ($data['buses'] as $row)
                    <tr>
                        <td>{{ $row['bus'] ? $row['bus']['bus_name'] . ' · ' . $row['bus']['bus_number'] : 'Not for one bus' }}</td>
                        <td class="text-end">{{ $rupees($row['income']) }}</td>
                        <td class="text-end">{{ $rupees($row['expense']) }}</td>
                        <td class="text-end fw-semibold">{{ $rupees($row['profit']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
