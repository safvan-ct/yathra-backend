<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Admin actions on app users (Customers page). is_active and login_attempts are in User::$dontLog,
 * so the observer doesn't record these changes: each action logs itself.
 */
class UserAdminService
{
    /** Failed-login lock, same rule as UserAuthService::login (5 fails within 15 minutes). */
    public const LOCK_ATTEMPTS = 5;
    public const LOCK_MINUTES  = 15;

    public function __construct(protected ActivityLogService $log) {}

    public static function isLocked(User $user): bool
    {
        return $user->login_attempts >= self::LOCK_ATTEMPTS
            && $user->last_login_attempt
            && $user->last_login_attempt->diffInMinutes(now()) < self::LOCK_MINUTES;
    }

    /**
     * Block: deactivate and revoke every token. App routes don't re-check is_active on each request,
     * so revoking is what signs the user out of the app and Yathra Fleet; login already refuses inactive users.
     */
    public function block(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill(['is_active' => false])->save();
            $user->tokens()->delete();
            $this->log->log('blocked', User::class, $user->id, []);
        });
    }

    public function unblock(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill(['is_active' => true])->save();
            $this->log->log('unblocked', User::class, $user->id, []);
        });
    }

    public function clearLock(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill(['login_attempts' => 0])->save();
            $this->log->log('cleared_login_lock', User::class, $user->id, []);
        });
    }
}
