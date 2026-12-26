<?php
namespace App\Console\Commands;

use App\Services\UserAuthService;
use Illuminate\Console\Command;

class ResetUserPin extends Command
{
    protected $signature = 'user:reset-pin {phone : Registered phone number}';

    protected $description = 'Set a new random PIN for a user who contacted support';

    public function handle(UserAuthService $userAuthService): int
    {
        $phone = $this->argument('phone');

        if (! $userAuthService->getByPhone($phone)) {
            $this->error("No user found with phone {$phone}.");
            return self::FAILURE;
        }

        if (! $this->confirm("Did the request come from {$phone} itself, and do you want to reset its PIN?")) {
            $this->info('Cancelled. The PIN was not changed.');
            return self::FAILURE;
        }

        $pin = (string) random_int(100000, 999999);
        $userAuthService->resetPin($phone, $pin);

        $this->info("New PIN for {$phone}: {$pin}");
        $this->line('Send it to the user now. It will not be shown again.');

        return self::SUCCESS;
    }
}
