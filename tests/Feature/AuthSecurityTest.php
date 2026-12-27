<?php

use App\Models\OtpVerification;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const PHONE = '9876543210';

beforeEach(function () {
    $this->user = User::create(['phone' => PHONE, 'pin' => Hash::make('1234')]);
});

function resetPayload(array $extra = []): array
{
    return array_merge(['phone' => PHONE, 'new_pin' => '5678', 'confirm_pin' => '5678'], $extra);
}

function pinIs(string $pin): bool
{
    return Hash::check($pin, User::where('phone', PHONE)->first()->pin);
}

test('staff cannot be registered through the public api', function () {
    $this->postJson('/api/v1/staff/register', [
        'name' => 'X', 'email' => 'x@example.com', 'password' => 'password123', 'role' => 'admin',
    ])->assertNotFound();

    expect(Staff::count())->toBe(0);
});

test('pin reset endpoints are closed by default', function () {
    config(['auth.pin_reset_otp_enabled' => false]);

    $this->postJson('/api/v1/user/request-pin-reset-otp', ['phone' => PHONE])->assertStatus(503);
    $this->postJson('/api/v1/user/verify-otp', ['phone' => PHONE])->assertStatus(503);
    $this->postJson('/api/v1/user/reset-pin', resetPayload())->assertStatus(503);

    expect(pinIs('1234'))->toBeTrue()->and(OtpVerification::count())->toBe(0);
});

test('the otp is never returned', function () {
    config(['auth.pin_reset_otp_enabled' => true]);

    $response = $this->postJson('/api/v1/user/request-pin-reset-otp', ['phone' => PHONE])->assertOk();

    $response->assertJsonMissingPath('data.otp');
    expect($response->getContent())->not->toContain(OtpVerification::first()->otp);
});

test('a pin reset needs a verified otp', function () {
    config(['auth.pin_reset_otp_enabled' => true]);
    OtpVerification::create(['phone' => PHONE, 'otp' => hash_hmac('sha256', '111111', config('app.key')), 'type' => 'pin_reset', 'expires_at' => now()->addMinutes(10)]);

    $this->postJson('/api/v1/user/verify-otp', ['phone' => PHONE])->assertStatus(422);
    $this->postJson('/api/v1/user/reset-pin', resetPayload())->assertStatus(422);
    $this->postJson('/api/v1/user/reset-pin', resetPayload(['otp' => '222222']))->assertStatus(400);
    $this->postJson('/api/v1/user/reset-pin', resetPayload(['otp' => '111111']))->assertStatus(400);

    expect(pinIs('1234'))->toBeTrue();
});

test('a verified otp resets the pin only once', function () {
    config(['auth.pin_reset_otp_enabled' => true]);
    OtpVerification::create(['phone' => PHONE, 'otp' => hash_hmac('sha256', '111111', config('app.key')), 'type' => 'pin_reset', 'expires_at' => now()->addMinutes(10)]);

    $this->postJson('/api/v1/user/verify-otp', ['phone' => PHONE, 'otp' => '111111'])->assertOk();
    $this->postJson('/api/v1/user/reset-pin', resetPayload(['otp' => '111111']))->assertOk();
    expect(pinIs('5678'))->toBeTrue();

    $this->postJson('/api/v1/user/reset-pin', resetPayload(['otp' => '111111', 'new_pin' => '9999', 'confirm_pin' => '9999']))
        ->assertStatus(400);
    expect(pinIs('5678'))->toBeTrue();
});

test('pin reset requests are rate limited', function () {
    config(['auth.pin_reset_otp_enabled' => true]);

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/user/verify-otp', ['phone' => PHONE, 'otp' => '000000'])->assertStatus(400);
    }

    $this->postJson('/api/v1/user/verify-otp', ['phone' => PHONE, 'otp' => '000000'])->assertStatus(429);
});

test('five wrong pins lock the user, and the lock ends after 15 minutes', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/user/login', ['phone' => PHONE, 'pin' => '0000'])->assertUnauthorized();
    }

    $this->postJson('/api/v1/user/login', ['phone' => PHONE, 'pin' => '1234'])->assertUnauthorized();

    $this->travel(16)->minutes();
    $this->postJson('/api/v1/user/login', ['phone' => PHONE, 'pin' => '1234'])->assertOk();
});

test('five wrong passwords lock a staff member', function () {
    Staff::create(['name' => 'A', 'email' => 'a@example.com', 'password' => Hash::make('password123')]);

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/staff/login', ['email' => 'a@example.com', 'password' => 'wrong-password'])->assertUnauthorized();
    }

    $this->postJson('/api/v1/staff/login', ['email' => 'a@example.com', 'password' => 'password123'])->assertUnauthorized();
});

test('support can reset a pin from the command line', function () {
    $this->user->createToken('auth_token');
    $this->user->update(['login_attempts' => 5, 'last_login_attempt' => now()]);

    $this->artisan('user:reset-pin', ['phone' => PHONE])->expectsConfirmation(
        'Did the request come from ' . PHONE . ' itself, and do you want to reset its PIN?', 'no'
    )->assertFailed();
    expect(pinIs('1234'))->toBeTrue();

    $this->withoutMockingConsoleOutput();
    $command = Mockery::mock(\App\Console\Commands\ResetUserPin::class . '[confirm]');
    $command->shouldReceive('confirm')->once()->andReturnTrue();
    app(\Illuminate\Contracts\Console\Kernel::class)->registerCommand($command);

    expect(Artisan::call('user:reset-pin', ['phone' => PHONE]))->toBe(0);
    preg_match('/New PIN for \d+: (\d{6})/', Artisan::output(), $match);

    expect($this->user->tokens()->count())->toBe(0);
    $this->postJson('/api/v1/user/login', ['phone' => PHONE, 'pin' => $match[1]])->assertOk();
});

test('the reset command rejects an unknown phone', function () {
    $this->artisan('user:reset-pin', ['phone' => '9000000000'])->assertFailed();
});

test('staff can be created and updated in the admin panel', function () {
    $admin = Staff::create(['name' => 'A', 'email' => 'a@example.com', 'password' => Hash::make('password123'), 'is_active' => true]);
    $role  = Role::create(['name' => 'admin', 'display_name' => 'Admin']);
    $admin->roles()->attach($role->id); // staff management is admin-only

    $this->actingAs($admin, 'staff')->postJson('/backend/staffs', [
        'name' => 'B', 'email' => 'b@example.com', 'password' => 'password123', 'roles' => [$role->id],
    ])->assertOk();

    $staff = Staff::where('email', 'b@example.com')->first();
    expect($staff->hasRole('admin'))->toBeTrue();

    $this->actingAs($admin, 'staff')->putJson("/backend/staffs/{$staff->id}", [
        'name' => 'B2', 'email' => 'b@example.com', 'roles' => [$role->id],
    ])->assertOk();
});
