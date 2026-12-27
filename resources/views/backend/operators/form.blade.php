<input type="hidden" name="id" value="{{ $id ?? 0 }}">

{{-- lg modal (CRUD.setResource('operators', 'lg')): details on the left, Yathra Fleet owner login on the right; stacks below lg. --}}
<div class="row g-4">
    <div class="col-lg-7">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label" for="op_type">Type</label>
                <select name="type" id="op_type" class="form-select">
                    <option value="Private" {{ isset($operator) && $operator->type == 'Private' ? 'selected' : '' }}>
                        Private
                    </option>
                    <option value="Government" {{ isset($operator) && $operator->type == 'Government' ? 'selected' : '' }}>
                        Government
                    </option>
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label" for="op_name">Operator Name</label>
                <input type="text" name="name" id="op_name" class="form-control" value="{{ $operator->name ?? '' }}" required>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label" for="op_phone">Phone</label>
                <input type="text" name="phone" id="op_phone" class="form-control" value="{{ $operator->phone ?? '' }}" required>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label" for="op_email">Email</label>
                <input type="email" name="email" id="op_email" class="form-control" value="{{ $operator->email ?? '' }}">
            </div>
            <div class="col-12 mb-3">
                <label class="form-label" for="op_address">Address</label>
                <textarea name="address" id="op_address" class="form-control" rows="2">{{ $operator->address ?? '' }}</textarea>
            </div>
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_public" value="1" id="is_public" aria-describedby="is_public_help"
                        {{ isset($operator) && $operator->is_public ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_public">Show contact details in the app</label>
                </div>
                <div class="form-text" id="is_public_help">When off, passengers see the operator's name and type only, not its
                    phone, email or address. Its buses and trips still show in search.</div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="y-form-panel h-100">
            <h3 class="y-form-panel-title"><i class="ti ti-device-mobile" aria-hidden="true"></i> Yathra Fleet owner login</h3>

            <label class="form-label" for="owner_phone">Owner login phone (Yathra Fleet)</label>
            <input type="tel" name="owner_phone" id="owner_phone" class="form-control" maxlength="20"
                value="{{ $operator?->owner?->phone }}">
            @if ($operator?->owner)
                <div class="form-text">Linked to <strong>{{ $operator->owner->name ?: 'no name' }}</strong>, signed up
                    {{ $operator->owner->created_at?->format('j M Y') }}. Clear the number to unlink.</div>
            @endif
            <div class="y-form-panel-note y-tone-warn mt-3">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i>
                <span>Sign-up does not verify numbers. Call the owner on this number and confirm they
                    created the account, because it can edit every bus of this operator.</span>
            </div>
        </div>
    </div>
</div>
