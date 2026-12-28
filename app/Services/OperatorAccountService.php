<?php
namespace App\Services;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * The bus owner's Yathra Fleet login, managed from the admin panel: create one with a generated
 * PIN, link an existing account, reset the PIN, unlink. A PIN is returned once to the caller and
 * never stored in plain text or logged (`pin` is in security.never_log).
 */
class OperatorAccountService
{
    public function __construct(
        protected OperatorService $operators,
        protected UserAuthService $auth,
        protected ActivityLogService $log,
    ) {}

    /** @return array{user: User, pin: string} */
    public function createOwner(Operator $operator, string $name, string $phone): array
    {
        $digits = $this->operators->cleanPhone($phone);

        $error = match (true) {
            (bool) $this->operators->ownerBlockedReason($operator) => $this->operators->ownerBlockedReason($operator),
            ! $operator->is_active                              => 'Turn the operator on first.',
            (bool) $operator->owner()->exists()                 => 'This operator already has an owner login. Unlink it first.',
            ! preg_match('/^[0-9]{10}$/', $digits)              => 'Enter a 10-digit mobile number.',
            User::where('phone', $digits)->exists()             => 'An account already uses this number. Use "Link an existing account" instead.',
            default                                             => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['owner_phone' => [$error]]);
        }

        return DB::transaction(function () use ($operator, $name, $digits) {
            $pin  = $this->newPin();
            $user = User::create(['name' => trim($name), 'phone' => $digits, 'pin' => Hash::make($pin), 'is_active' => true]);
            $user->forceFill(['operator_id' => $operator->id])->save();

            $this->log->log('owner_created', Operator::class, $operator->id, ['owner' => $user->name, 'phone' => $digits], subject: $operator);

            return ['user' => $user, 'pin' => $pin];
        });
    }

    public function linkOwner(Operator $operator, string $phone): User
    {
        $user = $this->operators->setOwner($operator, $phone);
        if (! $user) {
            throw ValidationException::withMessages(['owner_phone' => ['Enter the phone number of the account.']]);
        }
        $this->log->log('owner_linked', Operator::class, $operator->id, ['owner' => $user->name, 'phone' => $user->phone], subject: $operator);

        return $user;
    }

    public function unlink(Operator $operator): void
    {
        $owner = $operator->owner;
        if (! $owner) {
            throw ValidationException::withMessages(['owner_phone' => ['This operator has no owner login.']]);
        }
        $this->operators->setOwner($operator, null); // also signs them out of Yathra Fleet
        $this->log->log('owner_unlinked', Operator::class, $operator->id, ['owner' => $owner->name, 'phone' => $owner->phone], subject: $operator);
    }

    /** New PIN for the owner; signs them out everywhere. @return array{user: User, pin: string} */
    public function resetPin(Operator $operator): array
    {
        $owner = $operator->owner;
        if (! $owner) {
            throw ValidationException::withMessages(['owner_phone' => ['This operator has no owner login.']]);
        }

        $pin  = $this->newPin();
        $user = $this->auth->resetPin($owner->phone, $pin);
        $this->log->log('reset_pin', User::class, $owner->id, null, subject: $owner);

        return ['user' => $user, 'pin' => $pin];
    }

    protected function newPin(): string
    {
        return (string) random_int(100000, 999999);
    }
}
