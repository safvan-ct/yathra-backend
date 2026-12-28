<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function pinUser(): User
{
    return User::create(['name' => 'Owner Ravi', 'phone' => '9876500321', 'pin' => Hash::make('4826'), 'is_active' => true]);
}

function changePin($test, string $token, array $data)
{
    app('auth')->forgetGuards();

    return $test->withToken($token)->postJson('/api/v1/fleet/change-pin', $data);
}

test('the right current PIN changes it; other sessions end, this one stays', function () {
    $user  = pinUser();
    $mine  = $user->createToken('fleet_app', ['fleet'])->plainTextToken;
    $user->createToken('fleet_app', ['fleet']);
    $user->createToken('user_app', ['user']);

    changePin($this, $mine, ['current_pin' => '4826', 'pin' => '7391', 'confirm_pin' => '7391'])->assertOk();

    expect($user->tokens()->count())->toBe(1)
        ->and(ActivityLog::where('action', 'changed_pin')->where('model_id', $user->id)->value('source'))->toBe('fleet')
        ->and(ActivityLog::all()->contains(fn ($l) => str_contains((string) json_encode($l->changes), '7391')))->toBeFalse();

    app('auth')->forgetGuards();
    $this->withToken($mine)->getJson('/api/v1/fleet/me')->assertOk();
    app('auth')->forgetGuards();
    $this->withHeaders(['Authorization' => ''])->postJson('/api/v1/fleet/login', ['phone' => '9876500321', 'pin' => '4826'])->assertStatus(401);
    $this->postJson('/api/v1/fleet/login', ['phone' => '9876500321', 'pin' => '7391'])->assertOk();
});

test('a wrong current PIN counts towards the sign-in lock', function () {
    $user  = pinUser();
    $token = $user->createToken('fleet_app', ['fleet'])->plainTextToken;

    changePin($this, $token, ['current_pin' => '0000', 'pin' => '7391', 'confirm_pin' => '7391'])
        ->assertStatus(422)->assertJsonPath('errors.current_pin.0', 'Your current PIN is not right.');
    expect($user->fresh()->login_attempts)->toBe(1);

    $user->forceFill(['login_attempts' => 5, 'last_login_attempt' => now()])->save();
    changePin($this, $token, ['current_pin' => '4826', 'pin' => '7391', 'confirm_pin' => '7391'])
        ->assertStatus(422)->assertJsonPath('errors.current_pin.0', fn ($m) => str_contains($m, '15 minutes'));
    expect(Hash::check('4826', $user->fresh()->pin))->toBeTrue();
});

test('easy, mismatched or unchanged PINs are refused', function (array $data, string $field) {
    $token = pinUser()->createToken('fleet_app', ['fleet'])->plainTextToken;

    changePin($this, $token, $data + ['current_pin' => '4826'])->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'mismatch'     => [['pin' => '7391', 'confirm_pin' => '7392'], 'confirm_pin'],
    'same as now'  => [['pin' => '4826', 'confirm_pin' => '4826'], 'pin'],
    'one digit'    => [['pin' => '1111', 'confirm_pin' => '1111'], 'pin'],
    'run up'       => [['pin' => '1234', 'confirm_pin' => '1234'], 'pin'],
    'run down'     => [['pin' => '9876', 'confirm_pin' => '9876'], 'pin'],
    'letters'      => [['pin' => '73a1', 'confirm_pin' => '73a1'], 'pin'],
    'too short'    => [['pin' => '739', 'confirm_pin' => '739'], 'pin'],
]);

test('change PIN needs a Yathra Fleet session', function () {
    $user = pinUser();
    $data = ['current_pin' => '4826', 'pin' => '7391', 'confirm_pin' => '7391'];

    $this->postJson('/api/v1/fleet/change-pin', $data)->assertStatus(401);
    changePin($this, $user->createToken('user_app', ['user'])->plainTextToken, $data)->assertStatus(403);
});
