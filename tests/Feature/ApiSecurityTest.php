<?php

use App\Models\ActivityLog;
use App\Models\ApiRequestLog;
use App\Models\OtpVerification;
use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function makeUser(array $attrs = []): User
{
    return User::create(array_merge(['phone' => '9876543210', 'pin' => Hash::make('1234'), 'is_active' => true], $attrs));
}

function makeStaff(string $role = 'admin', array $attrs = []): Staff
{
    $staff = Staff::create(array_merge(['name' => 'Admin', 'email' => 'admin@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true], $attrs));
    $staff->roles()->attach(Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)])->id);

    return $staff;
}

// ---------------------------------------------------------------- headers & envelope

test('api responses carry security headers', function () {
    $this->getJson('/api/v1/buses')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
});

test('unknown api routes return the ApiResponse envelope', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJson(['status' => false, 'message' => 'Not found']);
});

test('validation errors use the ApiResponse envelope', function () {
    $this->postJson('/api/v1/user/login', [])
        ->assertStatus(422)
        ->assertJsonPath('status', false)
        ->assertJsonStructure(['status', 'message', 'errors' => ['phone', 'pin']]);
});

test('per_page is capped', function () {
    $this->getJson('/api/v1/buses?per_page=100000')
        ->assertOk()
        ->assertJsonPath('pagination.per_page', 100);
});

test('one station can be read without logging in', function () {
    $state = \App\Models\State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = \App\Models\District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city = \App\Models\City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $station = \App\Models\Station::forceCreate(['city_id' => $city->id, 'name' => 'Mannarkkad Stand', 'is_active' => true]);

    $this->getJson("/api/v1/stations/{$station->id}")->assertOk()->assertJsonPath('data.name', 'Mannarkkad Stand');
    $this->getJson('/api/v1/stations/999999')->assertNotFound();
});

test('trips/active is not swallowed by trips/{id}', function () {
    $this->getJson('/api/v1/trips/active')->assertUnauthorized(); // reaches the auth group, not show("active")
});

// ---------------------------------------------------------------- tokens & login

test('user login issues an expiring token with the user ability', function () {
    $user = makeUser();

    $token = $this->postJson('/api/v1/user/login', ['phone' => '9876543210', 'pin' => '1234'])
        ->assertOk()
        ->json('data.token');

    $record = $user->tokens()->first();
    expect($token)->not->toBeEmpty()
        ->and($record->abilities)->toBe(['user'])
        ->and($record->expires_at->between(now()->addDays(29), now()->addDays(31)))->toBeTrue();
});

test('a wrong PIN does not log out the real user and is recorded masked', function () {
    $user = makeUser();
    $user->createToken('user_app', ['user']);

    $this->postJson('/api/v1/user/login', ['phone' => '9876543210', 'pin' => '9999'])->assertUnauthorized();

    expect($user->tokens()->count())->toBe(1);

    $event = SecurityEvent::where('type', 'failed_login')->first();
    expect($event)->not->toBeNull()
        ->and($event->identifier)->toBe('******3210');
});

test('inactive users cannot log in', function () {
    makeUser(['is_active' => false]);

    $this->postJson('/api/v1/user/login', ['phone' => '9876543210', 'pin' => '1234'])->assertUnauthorized();
    expect(SecurityEvent::where('type', 'inactive_account_login')->count())->toBe(1);
});

test('staff login issues a 12 hour token with the staff ability', function () {
    $staff = makeStaff();

    $this->postJson('/api/v1/staff/login', ['email' => 'admin@yathra.test', 'password' => 'secret123'])->assertOk();

    $record = $staff->tokens()->first();
    expect($record->abilities)->toBe(['staff'])
        ->and($record->expires_at->between(now()->addHours(11), now()->addHours(13)))->toBeTrue();
});

test('a user token on a staff route gets 403, not a 500', function () {
    $token = makeUser()->createToken('user_app', ['user'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/admin/suggestions')
        ->assertForbidden()
        ->assertJsonPath('status', false);

    expect(SecurityEvent::where('type', 'forbidden')->count())->toBe(1);
});

test('a staff token reaches staff routes', function () {
    $token = makeStaff()->createToken('staff_api', ['staff'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/admin/suggestions')->assertOk();
});

test('expired tokens are rejected', function () {
    $token = makeUser()->createToken('user_app', ['user'], now()->subMinute())->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/user/me')
        ->assertUnauthorized()
        ->assertJson(['status' => false, 'message' => 'Please log in again.']);
});

// ---------------------------------------------------------------- rate limits & app key

test('public endpoints are rate limited with a friendly 429', function () {
    config(['security.rate_limits.public' => 2]);

    $this->getJson('/api/v1/buses')->assertOk();
    $this->getJson('/api/v1/buses')->assertOk();
    $this->getJson('/api/v1/buses')
        ->assertStatus(429)
        ->assertJsonPath('status', false)
        ->assertHeader('Retry-After');

    expect(SecurityEvent::where('type', 'rate_limited')->count())->toBe(1);
});

test('sign-in is limited per phone, so people sharing one address do not block each other', function (string $app) {
    $try = fn (string $phone) => $this->postJson("/api/v1/{$app}/login", ['phone' => $phone, 'pin' => '0000'])->status();

    foreach (range(1, 10) as $i) {
        expect($try('9876500000'))->toBe(401);
    }
    expect($try('9876500000'))->toBe(429)->and($try('9876500001'))->toBe(401);

    config(['security.rate_limits.login_ip' => 12]); // one address trying many phones still stops
    expect($try('9876500002'))->toBe(401)->and($try('9876500003'))->toBe(429);
})->with(['user', 'fleet']);

test('app key is enforced only when switched on', function () {
    $this->getJson('/api/v1/buses')->assertOk();

    config(['security.app_key.required' => true, 'security.app_key.keys' => ['old-key', 'new-key']]);

    $this->getJson('/api/v1/buses')->assertForbidden()->assertJsonPath('status', false);
    $this->getJson('/api/v1/buses', ['X-App-Key' => 'wrong'])->assertForbidden();
    $this->getJson('/api/v1/buses', ['X-App-Key' => 'new-key'])->assertOk();
});

test('CORS only allows configured origins', function () {
    config(['cors.allowed_origins' => ['https://app.yathra.test']]);

    $this->getJson('/api/v1/buses', ['Origin' => 'https://app.yathra.test'])
        ->assertHeader('Access-Control-Allow-Origin', 'https://app.yathra.test');

    // With one allowed origin Laravel always names it; the browser then blocks every other site.
    $header = $this->getJson('/api/v1/buses', ['Origin' => 'https://evil.test'])->headers->get('Access-Control-Allow-Origin');
    expect($header)->not->toBe('https://evil.test')->not->toBe('*');
});

// ---------------------------------------------------------------- data protection

test('OTPs are stored hashed and destroyed after 5 wrong guesses', function () {
    config(['auth.pin_reset_otp_enabled' => true]);
    makeUser();

    // Created directly so the 5 guesses below stay inside the 5/min pin-reset rate limit.
    $plain = app(\App\Services\OtpService::class)->generateOtpForPinReset('9876543210')->plainOtp;

    $otp = OtpVerification::first();
    expect($otp->getRawOriginal('otp'))->toHaveLength(64)->not->toContain($plain); // HMAC-SHA256, not the code

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/user/verify-otp', ['phone' => '9876543210', 'otp' => '000000']);
    }

    expect(OtpVerification::count())->toBe(0);
});

test('PIN reset does not reveal whether a phone is registered', function () {
    config(['auth.pin_reset_otp_enabled' => true]);
    makeUser();

    $known   = $this->postJson('/api/v1/user/request-pin-reset-otp', ['phone' => '9876543210'])->json('message');
    $unknown = $this->postJson('/api/v1/user/request-pin-reset-otp', ['phone' => '9000000000'])->json('message');

    expect($known)->toBe($unknown);
});

test('activity log never stores the PIN and masks the phone', function () {
    makeUser();

    $changes = ActivityLog::where('model_type', User::class)->first()->changes;

    expect($changes['new'])->not->toHaveKey('pin')
        ->and($changes['new']['phone'])->toBe('******3210');
});

// ---------------------------------------------------------------- monitoring

test('api requests are recorded by route pattern', function () {
    $this->getJson('/api/v1/buses?search=secret')->assertOk();

    $log = ApiRequestLog::first();
    expect($log->route)->toBe('api/v1/buses')
        ->and($log->status)->toBe(200)
        ->and($log->query_count)->toBeGreaterThan(0);
});

test('system health page is for admins and developers only', function () {
    $admin = makeStaff('admin');
    $dev   = makeStaff('developer', ['email' => 'dev@yathra.test']);
    $other = makeStaff('operator', ['email' => 'ops@yathra.test']);

    $this->getJson('/api/v1/buses'); // some data to show

    foreach (['24h', '7d', '30d'] as $range) {
        $this->actingAs($admin, 'staff')->get("/backend/monitoring?range={$range}")
            ->assertOk()
            ->assertSee('System Health')
            ->assertSee('Speed');
    }

    $this->actingAs($dev, 'staff')->get('/backend/monitoring')->assertOk();
    $this->actingAs($other, 'staff')->get('/backend/monitoring')->assertForbidden();
});

test('panel login is throttled and inactive staff are refused', function () {
    makeStaff('admin', ['is_active' => false]);

    $this->post('/backend/login', ['email' => 'admin@yathra.test', 'password' => 'secret123'])->assertSessionHasErrors('email');
    $this->assertGuest('staff');

    config(['security.rate_limits.panel_login' => 1]);
    $this->post('/backend/login', ['email' => 'x@yathra.test', 'password' => 'nope']);
    $this->post('/backend/login', ['email' => 'x@yathra.test', 'password' => 'nope'])->assertSessionHasErrors('email');

    // Retry-After is 59 or 60 depending on when the second ticks over.
    expect(session('errors')->first('email'))->toMatch('/^Too many login attempts\. Please try again in \d+ seconds\.$/');
});

test('operator contact details are hidden from app users unless shown in the app', function () {
    $shown  = \App\Models\Operator::forceCreate(['name' => 'Shown Travels', 'type' => 'Private', 'phone' => '9000000001', 'email' => 'shown@op.test', 'address' => 'Palakkad', 'is_public' => true, 'is_active' => true]);
    $hidden = \App\Models\Operator::forceCreate(['name' => 'Quiet Travels', 'type' => 'Private', 'phone' => '9000000002', 'email' => 'quiet@op.test', 'address' => 'Thrissur', 'is_public' => false, 'is_active' => true]);

    \Laravel\Sanctum\Sanctum::actingAs(makeUser(), ['user']);
    $this->getJson("/api/v1/operators/{$hidden->id}")->assertOk()
        ->assertJsonPath('data.name', 'Quiet Travels')
        ->assertJsonPath('data.phone', null)->assertJsonPath('data.email', null)->assertJsonPath('data.address', null);
    $this->getJson("/api/v1/operators/{$shown->id}")->assertOk()->assertJsonPath('data.phone', '9000000001');

    $list = collect($this->getJson('/api/v1/operators')->assertOk()->json('data'))->keyBy('id');
    expect($list[$hidden->id]['phone'])->toBeNull()->and($list[$shown->id]['phone'])->toBe('9000000001');

    // nested in a bus as well
    $bus = \App\Models\Bus::forceCreate(['operator_id' => $hidden->id, 'bus_name' => 'Quiet', 'bus_number' => 'KL 07 AB 1111', 'bus_number_code' => 'KL07AB1111', 'total_seats' => 40, 'is_active' => true]);
    $this->getJson("/api/v1/buses/{$bus->id}")->assertOk()->assertJsonPath('data.operator.phone', null);

    // staff still see everything
    \Laravel\Sanctum\Sanctum::actingAs(makeStaff(), ['staff']);
    $this->getJson("/api/v1/operators/{$hidden->id}")->assertOk()->assertJsonPath('data.phone', '9000000002')->assertJsonPath('data.address', 'Thrissur');
});
