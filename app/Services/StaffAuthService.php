<?php
namespace App\Services;

use App\Models\Staff;
use App\Repositories\Interfaces\StaffRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class StaffAuthService
{
    public function __construct(
        protected StaffRepositoryInterface $staffRepository,
        protected SecurityEventService $events
    ) {}

    /**
     * API login. Returns a "staff"-ability token that expires after
     * security.tokens.staff_minutes, or null on any failure (reason is recorded
     * as a security event, never told to the caller).
     */
    public function login(string $email, string $password): ?string
    {
        $staff = $this->checkCredentials($email, $password);

        if (! $staff) {
            return null;
        }

        // Old tokens are revoked only after the password is proven correct.
        $staff->tokens()->delete();
        $this->logSession('signed_in', $staff);

        return $staff->createToken(
            'staff_api',
            ['staff'],
            now()->addMinutes(config('security.tokens.staff_minutes'))
        )->plainTextToken;
    }

    /**
     * Panel (session) login, with the same lockout, active-account and event rules as the API.
     */
    public function sessionLogin(array $credentials, bool $remember = false): bool
    {
        $staff = $this->checkCredentials($credentials['email'], $credentials['password']);

        if (! $staff) {
            return false;
        }

        Auth::guard('staff')->login($staff, $remember);
        $this->logSession('signed_in', $staff);

        return true;
    }

    /** Shared checks: exists, not locked, active, correct password. Resets attempts on success. */
    protected function checkCredentials(string $email, string $password): ?Staff
    {
        $staff = $this->staffRepository->findByEmail($email);

        if (! $staff) {
            Hash::check($password, '$2y$12$' . str_repeat('a', 53)); // same timing as a real check
            $this->events->record(SecurityEventService::FAILED_LOGIN, $email, ['actor' => 'staff', 'reason' => 'unknown_email']);
            return null;
        }

        if ($staff->login_attempts >= 5 && $staff->last_login_attempt && $staff->last_login_attempt->diffInMinutes(now()) < 15) {
            $this->events->record(SecurityEventService::ACCOUNT_LOCKED, $email, ['actor' => 'staff', 'actor_id' => $staff->id]);
            return null;
        }

        if (! Hash::check($password, $staff->password)) {
            $this->incrementLoginAttempts($staff);
            $this->events->record(SecurityEventService::FAILED_LOGIN, $email, ['actor' => 'staff', 'actor_id' => $staff->id]);
            return null;
        }

        if (! $staff->is_active) {
            $this->events->record(SecurityEventService::INACTIVE_LOGIN, $email, ['actor' => 'staff', 'actor_id' => $staff->id]);
            return null;
        }

        $this->staffRepository->update($staff->id, ['login_attempts' => 0]);

        return $staff;
    }

    public function logout(Staff $staff): bool
    {
        $this->logSession('signed_out', $staff);
        $staff->tokens()->delete();
        return true;
    }

    public function sessionLogout(): void
    {
        if ($staff = Auth::guard('staff')->user()) {
            $this->logSession('signed_out', $staff);
        }
        Auth::guard('staff')->logout();
    }

    /** Sign-in / sign-out row in the activity log (the actor is passed: at sign-in nobody is authenticated yet). */
    protected function logSession(string $action, Staff $staff): void
    {
        app(ActivityLogService::class)->log($action, Staff::class, $staff->id, null, subject: $staff, actor: $staff);
    }

    public function getByEmail(string $email): ?Staff
    {
        return $this->staffRepository->findByEmail($email);
    }

    public function getByIdWithRelations(int $id): ?Staff
    {
        return $this->staffRepository->getByIdWithRelations($id);
    }

    public function incrementLoginAttempts(Staff $staff): void
    {
        $this->staffRepository->update($staff->id, ['login_attempts' => $staff->login_attempts + 1, 'last_login_attempt' => now()]);
    }
}
