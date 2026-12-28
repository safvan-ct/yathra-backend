<?php
namespace App\Services;

use App\Models\Depot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Yathra Fleet logins of a depot's staff, from the admin panel. Who works at a depot is always
 * decided by DepotService::setStaff (it refuses bus owners and staff of another depot, and signs
 * removed people out); this service creates accounts and builds the phone list for it.
 * A generated PIN is returned once to the caller and never stored in plain text or logged.
 */
class DepotAccountService
{
    public function __construct(
        protected DepotService $depots,
        protected OperatorService $operators,
        protected UserAuthService $auth,
        protected ActivityLogService $log,
    ) {}

    /** @return array{user: User, pin: string} */
    public function createStaff(Depot $depot, string $name, string $phone): array
    {
        $digits = $this->operators->cleanPhone($phone);
        $error  = match (true) {
            ! preg_match('/^[0-9]{10}$/', $digits)  => 'Enter a 10-digit mobile number.',
            User::where('phone', $digits)->exists() => "An account already uses {$digits}. Use \"Link an existing account\" instead.",
            default                                 => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['staff_phone' => [$error]]);
        }

        return DB::transaction(function () use ($depot, $name, $digits) {
            $pin  = (string) random_int(100000, 999999);
            $user = User::create(['name' => trim($name), 'phone' => $digits, 'pin' => Hash::make($pin), 'is_active' => true]);
            $this->depots->setStaff($depot, [...$this->phones($depot), $digits]);
            $this->log->log('depot_staff_created', Depot::class, $depot->id, ['staff' => $user->name, 'phone' => $digits], subject: $depot);

            return ['user' => $user->fresh(), 'pin' => $pin];
        });
    }

    public function linkStaff(Depot $depot, string $phone): User
    {
        $digits = $this->operators->cleanPhone($phone);
        if (! preg_match('/^[0-9]{10,15}$/', $digits)) {
            throw ValidationException::withMessages(['staff_phone' => ['Enter the phone number of the account.']]);
        }

        return DB::transaction(function () use ($depot, $digits) {
            $this->depots->setStaff($depot, [...$this->phones($depot), $digits]);
            $user = User::where('phone', $digits)->firstOrFail();
            $this->log->log('depot_staff_linked', Depot::class, $depot->id, ['staff' => $user->name, 'phone' => $digits], subject: $depot);

            return $user;
        });
    }

    public function removeStaff(Depot $depot, int $userId): User
    {
        $user = $this->member($depot, $userId);
        DB::transaction(function () use ($depot, $user) {
            $this->depots->setStaff($depot, array_values(array_diff($this->phones($depot), [$user->phone])));
            $this->log->log('depot_staff_removed', Depot::class, $depot->id, ['staff' => $user->name, 'phone' => $user->phone], subject: $depot);
        });

        return $user;
    }

    /** @return array{user: User, pin: string} */
    public function resetPin(Depot $depot, int $userId): array
    {
        $user = $this->member($depot, $userId);
        $pin  = (string) random_int(100000, 999999);
        $user = $this->auth->resetPin($user->phone, $pin);
        $this->log->log('reset_pin', User::class, $user->id, null, subject: $user);

        return ['user' => $user, 'pin' => $pin];
    }

    /** Phones of the people working at the depot now. */
    public function phones(Depot $depot): array
    {
        return User::where('depot_id', $depot->id)->pluck('phone')->all();
    }

    protected function member(Depot $depot, int $userId): User
    {
        return User::where('depot_id', $depot->id)->find($userId)
            ?? throw ValidationException::withMessages(['staff_phone' => ['This person does not work at this depot.']]);
    }
}
