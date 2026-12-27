{{-- Account status pill: icon + word (never colour alone). --}}
@if (! $user->is_active)
    <span class="y-pill y-tone-bad"><i class="ti ti-ban"></i>Blocked</span>
@elseif (\App\Services\UserAdminService::isLocked($user))
    <span class="y-pill y-tone-warn" title="5 wrong PINs in a row; unlocks by itself after 15 minutes"><i class="ti ti-lock"></i>Locked</span>
@else
    <span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>
@endif
