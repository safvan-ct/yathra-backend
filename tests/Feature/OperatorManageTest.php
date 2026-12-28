<?php

use App\Models\ActivityLog;
use App\Models\Bus;
use App\Models\City;
use App\Models\CrewMember;
use App\Models\District;
use App\Models\FleetDocument;
use App\Models\Operator;
use App\Models\Role;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function opStaff(?string $role = null, string $email = 'admin@yathra.test'): Staff
{
    $staff = Staff::create(['name' => ucfirst($role ?? 'none') . ' Person', 'email' => $email, 'password' => Hash::make('secret123'), 'is_active' => true]);
    if ($role) {
        $staff->roles()->attach(Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)])->id);
    }

    return $staff;
}

function opBus(Operator $op, string $name, string $code): Bus
{
    return Bus::forceCreate(['operator_id' => $op->id, 'bus_name' => $name, 'bus_number' => $code, 'bus_number_code' => str_replace(' ', '', $code), 'total_seats' => 40, 'is_active' => true]);
}

/** Shared "Private" operator with two buses (trips, crew, a paper), an owned operator, a Government one. */
function opFixture(): array
{
    $shared = Operator::forceCreate(['name' => 'Private', 'type' => 'Private', 'phone' => '0491000000', 'is_active' => true]);
    $owned  = Operator::forceCreate(['name' => 'Owned Co', 'type' => 'Private', 'phone' => '0491000001', 'is_active' => true]);
    $gov    = Operator::forceCreate(['name' => 'KSRTC', 'type' => 'Government', 'phone' => '0471000000', 'is_active' => true]);
    $ownerOfOwned = User::create(['name' => 'Other Owner', 'phone' => '9000000002', 'pin' => Hash::make('2222'), 'is_active' => true]);
    $ownerOfOwned->forceFill(['operator_id' => $owned->id])->save();

    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $a = Station::forceCreate(['city_id' => $city->id, 'name' => 'Stand A', 'is_active' => true]);
    $b = Station::forceCreate(['city_id' => $city->id, 'name' => 'Stand B', 'is_active' => true]);
    $route = TransitRoute::forceCreate(['origin_id' => $a->id, 'destination_id' => $b->id, 'path_signature' => 'DIRECT', 'distance' => 20, 'is_active' => true]);

    $one = opBus($shared, 'Rosario', 'KL 07 AB 1001');
    $two = opBus($shared, 'Mercy', 'KL 07 AB 1002');
    $theirs = opBus($owned, 'Their Bus', 'KL 07 AB 2001');
    foreach ([$one, $two] as $bus) {
        Trip::forceCreate(['bus_id' => $bus->id, 'route_id' => $route->id, 'departure_time' => '08:00:00', 'arrival_time' => '09:00:00',
            'days_of_week' => [1, 1, 1, 1, 1, 1, 1], 'status' => 'Active', 'is_active' => true]);
    }
    $driver = CrewMember::create(['operator_id' => $shared->id, 'bus_id' => $one->id, 'name' => 'Old Driver', 'role' => 'Driver', 'is_active' => true]);
    $paper  = FleetDocument::create(['operator_id' => $shared->id, 'bus_id' => $one->id, 'type' => 'Insurance', 'expires_on' => today()->addDays(10)->toDateString()]);
    $foreignCrew = CrewMember::create(['operator_id' => $owned->id, 'name' => 'Not Yours', 'role' => 'Driver', 'is_active' => true]);

    return compact('shared', 'owned', 'gov', 'one', 'two', 'theirs', 'driver', 'paper', 'foreignCrew', 'ownerOfOwned');
}

test('the operator page and its tabs render for staff with a data role', function () {
    $fx = opFixture();
    $this->actingAs(opStaff('staff', 'desk@yathra.test'), 'staff');

    $this->get(route('backend.operators.show', $fx['shared']->id))->assertOk()
        ->assertSee('Private')->assertSee('Needs attention')->assertSee('Papers ending within 30 days')
        ->assertDontSee('Create a login'); // staff role: no login management
    foreach (['crew' => 'Old Driver', 'documents' => 'Insurance', 'services' => 'No service records', 'money' => 'Income'] as $tab => $text) {
        $this->get("/backend/operators/{$fx['shared']->id}/{$tab}")->assertOk()->assertSee($text);
    }
    $buses = $this->getJson("/backend/operators/{$fx['shared']->id}/buses?draw=1&start=0&length=10&columns[0][data]=bus&columns[0][name]=bus&order[0][column]=0&order[0][dir]=asc")
        ->assertOk()->json('data');
    expect($buses)->toHaveCount(2);

    $this->actingAs(opStaff(null, 'none@yathra.test'), 'staff')->get(route('backend.operators.show', $fx['shared']->id))->assertForbidden();
});

test('an admin creates an owner login whose generated PIN works once given, and is never logged', function () {
    $fx = opFixture();
    $op = Operator::forceCreate(['name' => 'Swift Travels', 'type' => 'Private', 'phone' => '0491000009', 'is_active' => true]);
    $this->actingAs(opStaff('admin'), 'staff');

    $res = $this->postJson("/backend/operators/{$op->id}/owner", ['owner_name' => 'Ravi', 'owner_phone' => '+91 98765 43210'])->assertOk();
    $pin = $res->json('pin');
    expect($pin)->toMatch('/^\d{6}$/')->and($res->headers->get('Cache-Control'))->toContain('no-store')
        ->and(User::where('phone', '9876543210')->value('operator_id'))->toBe($op->id)
        ->and(ActivityLog::where('action', 'owner_created')->exists())->toBeTrue()
        ->and(ActivityLog::all()->contains(fn ($l) => str_contains(json_encode($l->changes), $pin)))->toBeFalse();

    app('auth')->forgetGuards();
    $this->postJson('/api/v1/fleet/login', ['phone' => '9876543210', 'pin' => $pin])->assertOk();

    // refused: phone already used, operator already has an owner, Government operator
    $this->actingAs(Staff::first(), 'staff');
    $op2 = Operator::forceCreate(['name' => 'Another', 'type' => 'Private', 'phone' => '1', 'is_active' => true]);
    $this->postJson("/backend/operators/{$op2->id}/owner", ['owner_name' => 'X', 'owner_phone' => '9000000002'])
        ->assertStatus(422)->assertJsonPath('errors.owner_phone.0', fn ($m) => str_contains($m, 'Link an existing account'));
    $this->postJson("/backend/operators/{$op->id}/owner", ['owner_name' => 'X', 'owner_phone' => '9111111111'])->assertStatus(422);
    $this->postJson("/backend/operators/{$fx['gov']->id}/owner", ['owner_name' => 'X', 'owner_phone' => '9111111111'])
        ->assertStatus(422)->assertJsonPath('errors.owner_phone.0', fn ($m) => str_contains($m, 'shared'));
});

test('staff without admin or developer role cannot hand out logins', function () {
    $fx = opFixture();
    $this->actingAs(opStaff('staff', 'desk@yathra.test'), 'staff');

    $this->postJson("/backend/operators/{$fx['owned']->id}/owner/reset-pin")->assertForbidden();
    $this->postJson("/backend/operators/{$fx['shared']->id}/owner", ['owner_name' => 'X', 'owner_phone' => '9111111111'])->assertForbidden();
    $this->postJson(route('backend.operators.store-full'), ['name' => 'N', 'type' => 'Private', 'phone' => '1', 'owner_mode' => 'new', 'owner_name' => 'X', 'owner_phone' => '9111111111'])
        ->assertForbidden();
    expect(User::where('phone', '9111111111')->exists())->toBeFalse();
});

test('reset PIN: the old PIN stops working, the new one works, sessions end', function () {
    $fx = opFixture();
    $old = $fx['ownerOfOwned']->createToken('fleet_app', ['fleet']);
    $this->actingAs(opStaff('developer'), 'staff');

    $pin = $this->postJson("/backend/operators/{$fx['owned']->id}/owner/reset-pin")->assertOk()->json('pin');

    expect($fx['ownerOfOwned']->tokens()->count())->toBe(0)
        ->and(ActivityLog::where('action', 'reset_pin')->where('model_id', $fx['ownerOfOwned']->id)->exists())->toBeTrue();
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/fleet/login', ['phone' => '9000000002', 'pin' => '2222'])->assertStatus(401);
    $this->postJson('/api/v1/fleet/login', ['phone' => '9000000002', 'pin' => $pin])->assertOk();
});

test('new operator page: details, new login and two buses in one save; trips move, old crew and papers stay', function () {
    $fx = opFixture();
    $this->actingAs(opStaff('admin'), 'staff');

    $res = $this->postJson(route('backend.operators.store-full'), [
        'name' => 'Rosario Travels', 'type' => 'Private', 'phone' => '0491222333', 'is_public' => true,
        'owner_mode' => 'new', 'owner_name' => 'Joseph', 'owner_phone' => '9447000111',
        'bus_ids' => [$fx['one']->id, $fx['two']->id],
    ])->assertOk();

    $op = Operator::where('name', 'Rosario Travels')->first();
    expect($res->json('pin'))->toMatch('/^\d{6}$/')
        ->and($res->json('redirect'))->toBe(route('backend.operators.show', $op->id))
        ->and(Bus::whereIn('id', [$fx['one']->id, $fx['two']->id])->pluck('operator_id')->unique()->all())->toBe([$op->id])
        ->and(Trip::where('bus_id', $fx['one']->id)->count())->toBe(1)
        ->and($fx['driver']->fresh()->bus_id)->toBeNull()
        ->and($fx['paper']->fresh()->operator_id)->toBe($fx['shared']->id)
        ->and($op->owner->phone)->toBe('9447000111');

    // a failure rolls everything back (phone already taken)
    $this->postJson(route('backend.operators.store-full'), ['name' => 'Half Saved', 'type' => 'Private', 'phone' => '1', 'owner_mode' => 'new', 'owner_name' => 'X', 'owner_phone' => '9447000111'])
        ->assertStatus(422);
    expect(Operator::where('name', 'Half Saved')->exists())->toBeFalse();
});

test('moving buses: to an inactive operator is refused, move out works, delete needs no buses', function () {
    $fx = opFixture();
    $this->actingAs(opStaff('admin'), 'staff');
    $off = Operator::forceCreate(['name' => 'Dormant', 'type' => 'Private', 'phone' => '1', 'is_active' => false]);

    $this->postJson("/backend/operators/{$off->id}/buses", ['bus_ids' => [$fx['one']->id]])->assertStatus(422);
    $this->patchJson("/backend/operators/{$fx['shared']->id}/buses/{$fx['one']->id}/move", ['operator_id' => $fx['owned']->id])->assertOk();
    expect($fx['one']->fresh()->operator_id)->toBe($fx['owned']->id);

    // a bus of another operator cannot be moved through this operator's page
    $this->patchJson("/backend/operators/{$fx['shared']->id}/buses/{$fx['theirs']->id}/move", ['operator_id' => $fx['gov']->id])->assertNotFound();

    $this->deleteJson(route('backend.operators.destroy', $fx['shared']->id))
        ->assertStatus(422)->assertJsonPath('errors.id.0', 'Move or remove its 1 bus first.');
    $this->deleteJson(route('backend.operators.destroy', $off->id))->assertOk();
});

test('crew and papers are managed through the operator, scoped to it', function () {
    $fx = opFixture();
    $this->actingAs(opStaff('staff', 'desk@yathra.test'), 'staff');
    $base = "/backend/operators/{$fx['shared']->id}";

    $this->postJson("{$base}/crew", ['name' => 'New Driver', 'phone' => '9000011111', 'role' => 'Driver'])->assertOk();
    $new = CrewMember::where('name', 'New Driver')->first();
    expect($new->operator_id)->toBe($fx['shared']->id);

    $this->putJson("{$base}/buses/{$fx['two']->id}/crew", ['driver_id' => $new->id, 'staff_id' => null])->assertOk();
    expect($new->fresh()->bus_id)->toBe($fx['two']->id);

    $this->putJson("{$base}/crew/{$new->id}", ['name' => 'New Driver', 'role' => 'Driver', 'is_active' => true])->assertOk();
    expect($new->fresh()->phone)->toBe('9000011111'); // phone left out = unchanged

    $this->putJson("{$base}/crew/{$fx['foreignCrew']->id}", ['name' => 'Hacked'])->assertNotFound();
    $this->deleteJson("{$base}/crew/{$fx['foreignCrew']->id}")->assertNotFound();

    $this->postJson("{$base}/documents", ['bus_id' => $fx['two']->id, 'type' => 'Permit', 'expires_on' => today()->addYear()->toDateString()])->assertOk();
    $this->postJson("{$base}/documents", ['crew_member_id' => $new->id, 'type' => 'Licence', 'expires_on' => today()->addYear()->toDateString()])->assertOk();
    $this->postJson("{$base}/documents", ['bus_id' => $fx['theirs']->id, 'type' => 'Permit', 'expires_on' => today()->addYear()->toDateString()])->assertStatus(422);
    $this->putJson("{$base}/documents/{$fx['paper']->id}", ['number' => 'POL-9', 'expires_on' => today()->addYear()->toDateString()])->assertOk();
    expect($fx['paper']->fresh()->number)->toBe('POL-9');

    $theirPaper = FleetDocument::create(['operator_id' => $fx['owned']->id, 'bus_id' => $fx['theirs']->id, 'type' => 'Tax', 'expires_on' => today()->addYear()->toDateString()]);
    $this->deleteJson("{$base}/documents/{$theirPaper->id}")->assertNotFound();
    $this->deleteJson("{$base}/crew/{$new->id}")->assertOk();
});
