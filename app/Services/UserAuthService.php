<?php
namespace App\Services;

use App\Models\User;
use App\Repositories\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

class UserAuthService
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
        protected SecurityEventService $events
    ) {}

    /**
     * Register a new user.
     */
    public function register(string $phone, string $pin): User
    {
        return $this->userRepository->create(['phone' => $phone, 'pin' => Hash::make($pin)]);
    }

    /**
     * Login a user.
     */
    public function login(string $phone, string $pin): ?string
    {
        $user = $this->userRepository->findByPhone($phone);

        if (! $user) {
            Hash::check($pin, '$2y$12$' . str_repeat('a', 53)); // same timing as a real check
            $this->events->record(SecurityEventService::FAILED_LOGIN, $phone, ['actor' => 'user', 'reason' => 'unknown_phone']);
            return null;
        }

        if ($user->login_attempts >= 5 && $user->last_login_attempt && $user->last_login_attempt->diffInMinutes(now()) < 15) {
            $this->events->record(SecurityEventService::ACCOUNT_LOCKED, $phone, ['actor' => 'user', 'actor_id' => $user->id]);
            return null;
        }

        if (! Hash::check($pin, $user->pin)) {
            $this->incrementLoginAttempts($user);
            $this->events->record(SecurityEventService::FAILED_LOGIN, $phone, ['actor' => 'user', 'actor_id' => $user->id]);
            return null;
        }

        if (! $user->is_active) {
            $this->events->record(SecurityEventService::INACTIVE_LOGIN, $phone, ['actor' => 'user', 'actor_id' => $user->id]);
            return null;
        }

        $this->userRepository->update($user->id, ['login_attempts' => 0]);

        // One active session per user: old tokens are revoked only after the PIN is proven correct.
        $user->tokens()->delete();

        return $user->createToken(
            'user_app',
            ['user'],
            now()->addMinutes(config('security.tokens.user_minutes'))
        )->plainTextToken;
    }

    /**
     * Logout a user by revoking all tokens.
     */
    public function logout(User $user): bool
    {
        $user->tokens()->delete();
        return true;
    }

    /**
     * Reset PIN for a user, clear the login lockout and log out all devices.
     */
    public function resetPin(string $phone, string $newPin): ?User
    {
        $user = $this->userRepository->findByPhone($phone);

        if (! $user) {
            return null;
        }

        $user->tokens()->delete();

        return $this->userRepository->update($user->id, ['pin' => Hash::make($newPin), 'login_attempts' => 0]);
    }

    /**
     * Get user by phone.
     */
    public function getByPhone(string $phone): ?User
    {
        return $this->userRepository->findByPhone($phone);
    }

    /**
     * Update login attempts.
     */
    public function incrementLoginAttempts(User $user): void
    {
        $this->userRepository->update($user->id, ['login_attempts' => $user->login_attempts + 1, 'last_login_attempt' => now()]);
    }
}
