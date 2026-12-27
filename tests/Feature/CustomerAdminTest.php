<?php

use App\Models\ActivityLog;
use App\Models\Operator;
use App\Models\Role;
use App\Models\Staff;
use App\Models\Suggestion;
use App\Models\User;
use App\Models\UserReward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function customerStaff(?string $role, string $email): Staff
{
    $staff = Staff::create(['name' => 'Panel ' . ($role ?? 'none'), 'email' => $email, 'password' => Hash::make('secret123'), 'is_active' => true]);
    if ($role) {
        $staff->roles()->attach(Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)])->id);
    }

    return $staff;
}

function customer(array $attrs = []): User
{
    return User::forceCreate(array_merge(['name' => 'Asha Menon', 'phone' => '9876543210', 'pin' => Hash::make('1234'), 'is_active' => true, 'trust_score' => 60, 'trust_level' => 'medium'], $attrs));
}

function customerSuggestion(User $user, string $status, array $data = ['bus_name' => 'Swift', 'bus_number' => 'KL 07 AB 1234']): Suggestion
{
    return Suggestion::forceCreate([
        'user_id' => $user->id, 'suggestable_type' => 'App\\Models\\Bus', 'proposed_for' => 'Bus',
        'proposed_data' => $data, 'status' => $status, 'type' => 'new_entry',
    ]);
}

function customerRows($test, Staff $staff, array $query = []): array
{
    return $test->actingAs($staff, 'staff')
        ->getJson(route('backend.customers.datatable', array_merge(['draw' => 1, 'start' => 0, 'length' => 50, 'columns' => [
            // same searchable columns as customers/index.blade.php
            ['data' => 'name', 'name' => 'name', 'searchable' => 'true', 'orderable' => 'true'],
            ['data' => 'phone', 'name' => 'phone', 'searchable' => 'true', 'orderable' => 'false'],
            ['data' => 'created_at', 'name' => 'created_at', 'searchable' => 'false', 'orderable' => 'true'],
        ]], $query)))
        ->assertOk()->json('data');
}

test('customers pages are for admin and developer only', function (?string $role, int $status) {
    $staff = customerStaff($role, 'p@yathra.test');
    $user  = customer();

    $this->actingAs($staff, 'staff')->get(route('backend.customers.index'))->assertStatus($status);
    $this->actingAs($staff, 'staff')->getJson(route('backend.customers.datatable'))->assertStatus($status);
    $this->actingAs($staff, 'staff')->get(route('backend.customers.show', $user->id))->assertStatus($status);
    $this->actingAs($staff, 'staff')->getJson(route('backend.customers.phone', $user->id))->assertStatus($status);
    $this->actingAs($staff, 'staff')->patchJson(route('backend.customers.block', $user->id))->assertStatus($status);
})->with([
    'admin'     => ['admin', 200],
    'developer' => ['developer', 200],
    'staff'     => ['staff', 403],
    'no role'   => [null, 403],
]);

test('the list masks phones and shows counts, points and the operator owned', function () {
    $admin    = customerStaff('admin', 'a@yathra.test');
    $operator = Operator::forceCreate(['name' => 'Swift Travels', 'type' => 'Private', 'is_active' => true]);
    $user     = customer(['operator_id' => $operator->id]);
    customerSuggestion($user, 'Approved');
    customerSuggestion($user, 'Pending');
    UserReward::forceCreate(['user_id' => $user->id, 'points' => 10, 'source_id' => customerSuggestion($user, 'Approved')->id, 'activity_type' => 'new_entry']);

    $response = $this->actingAs($admin, 'staff')->getJson(route('backend.customers.datatable'))->assertOk();
    $row      = collect($response->json('data'))->firstWhere('id', $user->id);

    expect($row['phone'])->toBe('******3210')
        ->and($response->getContent())->not->toContain('9876543210')
        ->and($row['suggestions'])->toBe('3 · 2 approved')
        ->and($row['points'])->toBe(10)
        ->and($row['owner_of'])->toBe('Swift Travels')
        ->and($row['status'])->toContain('Active')
        ->and(array_keys($row))->not->toContain('pin');
});

test('the list filters by status, trust and fleet owners, and searches by phone digits', function () {
    $admin   = customerStaff('admin', 'a@yathra.test');
    $active  = customer();
    $blocked = customer(['name' => 'Barred User', 'phone' => '9000000001', 'is_active' => false]);
    $locked  = customer(['name' => 'Locked Person', 'phone' => '9000000002', 'login_attempts' => 5, 'last_login_attempt' => now()]);
    $high    = customer(['name' => 'High Trust', 'phone' => '9000000003', 'trust_score' => 200, 'trust_level' => 'high']);
    $owner   = customer(['name' => 'Owner Person', 'phone' => '9000000004', 'operator_id' => Operator::forceCreate(['name' => 'Own Bus', 'type' => 'Private', 'is_active' => true])->id]);

    $ids = fn (array $query) => collect(customerRows($this, $admin, $query))->pluck('id')->all();

    expect($ids(['status' => 'blocked']))->toBe([$blocked->id])
        ->and($ids(['status' => 'locked']))->toBe([$locked->id])
        ->and($ids(['trust' => 'high']))->toBe([$high->id])
        ->and($ids(['owners' => 1]))->toBe([$owner->id])
        ->and($ids(['search' => ['value' => '543210']]))->toBe([$active->id])
        ->and($ids(['search' => ['value' => 'Locked']]))->toBe([$locked->id]);
});

test('the detail page shows the profile, suggestions and fleet operator without the full phone', function () {
    $admin    = customerStaff('developer', 'd@yathra.test');
    $operator = Operator::forceCreate(['name' => 'Swift Travels', 'type' => 'Private', 'is_active' => true]);
    $user     = customer(['operator_id' => $operator->id]);
    customerSuggestion($user, 'Approved', ['bus_name' => 'Rosario', 'bus_number' => 'KL 50 A 2001']);
    customerSuggestion($user, 'Rejected');

    $this->actingAs($admin, 'staff')->get(route('backend.customers.show', $user->id))
        ->assertOk()
        ->assertSee('Asha Menon')
        ->assertSee('******3210')
        ->assertDontSee('9876543210')
        ->assertSee('Rosario · KL 50 A 2001')
        ->assertSee('Rejected or flagged')
        ->assertSee('Fleet owner')
        ->assertSee('Swift Travels');

    $this->actingAs($admin, 'staff')->get(route('backend.customers.show', 999999))->assertNotFound();
});

test('revealing a phone returns it and is logged', function () {
    $admin = customerStaff('admin', 'a@yathra.test');
    $user  = customer();

    $this->actingAs($admin, 'staff')->getJson(route('backend.customers.phone', $user->id))
        ->assertOk()->assertJsonPath('phone', '9876543210');

    expect(ActivityLog::where('action', 'viewed_phone')->where('model_type', User::class)->where('model_id', $user->id)->exists())->toBeTrue();
});

test('blocking signs the user out and stops login; unblocking and clearing the lock restore it', function () {
    $admin = customerStaff('admin', 'a@yathra.test');
    $user  = customer();
    $token = $user->createToken('user_app', ['user'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/user/me')->assertOk();
    $this->app['auth']->forgetGuards();

    $this->actingAs($admin, 'staff')->patchJson(route('backend.customers.block', $user->id))->assertOk();
    expect($user->fresh()->is_active)->toBeFalse()
        ->and($user->tokens()->count())->toBe(0)
        ->and(ActivityLog::where('action', 'blocked')->where('model_id', $user->id)->exists())->toBeTrue();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/user/me')->assertUnauthorized();
    $this->postJson('/api/v1/user/login', ['phone' => '9876543210', 'pin' => '1234'])->assertStatus(401);

    $this->actingAs($admin, 'staff')->patchJson(route('backend.customers.unblock', $user->id))->assertOk();
    expect($user->fresh()->is_active)->toBeTrue();
    $this->postJson('/api/v1/user/login', ['phone' => '9876543210', 'pin' => '1234'])->assertOk();

    $user->forceFill(['login_attempts' => 5, 'last_login_attempt' => now()])->save();
    $this->actingAs($admin, 'staff')->patchJson(route('backend.customers.clear-lock', $user->id))->assertOk();
    expect($user->fresh()->login_attempts)->toBe(0)
        ->and(ActivityLog::where('action', 'cleared_login_lock')->where('model_id', $user->id)->exists())->toBeTrue();
});

test('the sidebar shows Customers only to admin and developer', function () {
    $admin = $this->actingAs(customerStaff('admin', 'a@yathra.test'), 'staff')->get('/backend/dashboard')->getContent();
    $staff = $this->actingAs(customerStaff('staff', 's@yathra.test'), 'staff')->get('/backend/dashboard')->getContent();

    expect($admin)->toContain(route('backend.customers.index'))
        ->and($staff)->not->toContain(route('backend.customers.index'));
});
