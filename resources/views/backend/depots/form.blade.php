<input type="hidden" name="id" value="{{ $id ?? 0 }}">

{{-- lg modal: details on the left, Yathra Fleet logins on the right; stacks below lg. --}}
<div class="row g-4">
    <div class="col-lg-7">
        <div class="row">
            <div class="col-md-8 mb-3">
                <label class="form-label" for="dp_name">Depot name</label>
                <input type="text" name="name" id="dp_name" class="form-control" maxlength="100" value="{{ $depot?->name }}" placeholder="Mannarkkad" required>
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label" for="dp_code">Code</label>
                <input type="text" name="code" id="dp_code" class="form-control" maxlength="10" value="{{ $depot?->code }}">
            </div>
            <div class="col-12 mb-3">
                <label class="form-label" for="dp_operator">Operator</label>
                <select name="operator_id" id="dp_operator" class="form-select" required>
                    @foreach ($operators as $operator)
                        <option value="{{ $operator->id }}" @selected($depot?->operator_id === $operator->id)>{{ $operator->name }}</option>
                    @endforeach
                </select>
                @if ($operators->isEmpty())
                    <div class="form-text">There is no Government operator yet. Add one under Operators first.</div>
                @endif
            </div>
            <div class="col-12 mb-3">
                <label class="form-label" for="dp_station">Station</label>
                <select name="station_id" id="dp_station" class="form-select" required>
                    @if ($depot?->station)
                        <option value="{{ $depot->station_id }}" selected>{{ $depot->station->name }}</option>
                    @endif
                </select>
                <div class="form-text">Staff see every Government bus trip that passes this station or a stop inside it.</div>
            </div>
            <div class="col-12">
                <label class="form-label" for="dp_phone">Office phone</label>
                <input type="text" name="phone" id="dp_phone" class="form-control" maxlength="20" value="{{ $depot?->phone }}">
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="y-form-panel h-100">
            <h3 class="y-form-panel-title"><i class="ti ti-device-mobile" aria-hidden="true"></i> Yathra Fleet staff logins</h3>

            <label class="form-label" for="dp_staff">Mobile numbers, one per line</label>
            <textarea name="staff_phones" id="dp_staff" class="form-control" rows="4" inputmode="tel">{{ $depot?->staff->pluck('phone')->implode("\n") }}</textarea>
            @if ($depot?->staff->isNotEmpty())
                <div class="form-text">Linked: {{ $depot->staff->map(fn ($u) => ($u->name ?: 'no name') . ' (' . $u->phone . ')')->implode(', ') }}. Take a number out to unlink that person.</div>
            @endif
            <div class="y-form-panel-note y-tone-warn mt-3">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                <span>Sign-up does not verify numbers. Call each person through the depot office first, because they can
                    change what passengers see for this depot's trips.</span>
            </div>
        </div>
    </div>
</div>

<script>
    setTimeout(() => {
        const station = document.getElementById('dp_station');
        if (station && !station.closest('.choices')) {
            CRUD.initAjaxChoices(station, "{{ route('backend.stations.search') }}", 'Search station...');
        }
    }, 100);
</script>
