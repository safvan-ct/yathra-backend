<?php
namespace App\Services;

use App\Models\User;
use App\Repositories\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

class UserAuthService
{
    /** Token name => ability. Each app has its own session, so signing in to one keeps the other signed in. */
    public const USER_APP  = ['name' => 'user_app', 'ability' => 'user'];
    public const FLEET_APP = ['name' => 'fleet_app', 'ability' => 'fleet'];

    public function __construct(
        protected UserRepositoryInterface $userRepository,
        protected SecurityEventService $events
    ) {}

    /**
     * Register a new user.
     */
    public function register(string $phone, string $pin, ?string $name = null): User
    {
        return $this->userRepository->create(['name' => $name, 'phone' => $phone, 'pin' => Hash::make($pin)]);
    }

    /**
     * Login a user.
     */
    public function login(string $phone, string $pin, array $app = self::USER_APP): ?string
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

        // One active session per user and app: old tokens are revoked only after the PIN is proven correct.
        $user->tokens()->where('name', $app['name'])->delete();

        return $user->createToken(
            $app['name'],
            [$app['ability']],
            now()->addMinutes(config('security.tokens.user_minutes'))
        )->plainTextToken;
    }

    /**
     * Logout a user from one app by revoking its tokens.
     */
    public function logout(User $user, array $app = self::USER_APP): bool
    {
        $user->tokens()->where('name', $app['name'])->delete();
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
