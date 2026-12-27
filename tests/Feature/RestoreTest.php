<?php

use App\Models\ActivityLog;
use App\Models\Bus;
use App\Models\City;
use App\Models\District;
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

/** Operator with a linked owner, one bus with three daily trips, and a panel admin. */
function restoreFixture(): array
{
    $operator = Operator::forceCreate(['name' => 'Swift Travels', 'type' => 'Private', 'is_active' => true]);
    $owner    = User::create(['name' => 'Owner', 'phone' => '9876500001', 'pin' => Hash::make('1234'), 'is_active' => true]);
    $owner->forceFill(['operator_id' => $operator->id])->save();

    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $a = Station::forceCreate(['city_id' => $city->id, 'name' => 'Mannarkkad Stand', 'is_active' => true]);
    $b = Station::forceCreate(['city_id' => $city->id, 'name' => 'Perinthalmanna', 'is_active' => true]);
    $route = TransitRoute::forceCreate(['origin_id' => $a->id, 'destination_id' => $b->id, 'path_signature' => 'DIRECT', 'distance' => 30, 'is_active' => true]);

    $bus   = Bus::forceCreate(['operator_id' => $operator->id, 'bus_name' => 'Rosario', 'bus_number' => 'KL 07 AB 1234', 'bus_number_code' => 'KL07AB1234', 'total_seats' => 40, 'is_active' => true]);
    $trips = collect([['06:00', '07:00'], ['09:00', '10:00'], ['13:00', '14:00']])->map(fn ($t) => Trip::forceCreate([
        'bus_id' => $bus->id, 'route_id' => $route->id, 'departure_time' => "{$t[0]}:00", 'arrival_time' => "{$t[1]}:00",
        'days_of_week' => [1, 1, 1, 1, 1, 1, 1], 'status' => 'Active', 'is_active' => true,
    ]));

    $admin = Staff::create(['name' => 'Admin', 'email' => 'admin@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);

    return compact('operator', 'owner', 'route', 'bus', 'trips', 'admin');
}

function asOwner($test, User $owner, string $method, string $path)
{
    app('auth')->forgetGuards();

    return $test->withToken($owner->createToken('fleet_app', ['fleet'])->plainTextToken)->json($method, "/api/v1/fleet/{$path}");
}

test('restoring a bus removed in the fleet app brings back the trips removed with it', function () {
    $fx = restoreFixture();
    [$early, $second, $third] = $fx['trips']->all();

    // the owner removes one trip, then later the whole bus
    asOwner($this, $fx['owner'], 'DELETE', "trips/{$early->id}")->assertOk();
    $this->travel(5)->minutes();
    asOwner($this, $fx['owner'], 'DELETE', "buses/{$fx['bus']->id}")->assertOk();
    expect(Bus::find($fx['bus']->id))->toBeNull()->and(Trip::where('bus_id', $fx['bus']->id)->count())->toBe(0);

    app('auth')->forgetGuards();
    $this->actingAs($fx['admin'], 'staff');

    $rows = collect($this->getJson(route('backend.removed.buses'))->assertOk()->json('data'));
    expect($rows->firstWhere('id', $fx['bus']->id))
        ->trips_with_it->toBe(2)
        ->removed->toContain('by Fleet owner · Owner');

    $this->patchJson(route('backend.removed.restore-bus', $fx['bus']->id))
        ->assertOk()->assertJsonPath('restored_trips', 2)->assertJsonPath('skipped', []);

    expect(Bus::find($fx['bus']->id))->not->toBeNull()
        ->and(Trip::where('bus_id', $fx['bus']->id)->pluck('id')->sort()->values()->all())->toBe([$second->id, $third->id])
        ->and(Trip::onlyTrashed()->whereKey($early->id)->exists())->toBeTrue()
        ->and(ActivityLog::where('action', 'restored')->where('model_type', Bus::class)->where('model_id', $fx['bus']->id)->exists())->toBeTrue();

    // the trip removed on its own can be restored one by one
    $this->patchJson(route('backend.removed.restore-trip', $early->id))->assertOk();
    expect(Trip::where('bus_id', $fx['bus']->id)->count())->toBe(3);
});

test('a trip is not restored while its bus is removed, or when it clashes', function () {
    $fx = restoreFixture();
    [$first] = $fx['trips']->all();

    $fx['bus']->delete();
    $this->actingAs($fx['admin'], 'staff');
    $first->delete();

    $this->patchJson(route('backend.removed.restore-trip', $first->id))
        ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Restore Rosario KL 07 AB 1234 first'));

    // bring the bus back (its own trips were deleted at a different moment in this test)
    Bus::onlyTrashed()->find($fx['bus']->id)->restore();
    Trip::onlyTrashed()->where('id', '!=', $first->id)->get()->each->restore();

    // a new trip now uses 06:30–07:30, overlapping the removed 06:00–07:00
    Trip::forceCreate(['bus_id' => $fx['bus']->id, 'route_id' => $fx['route']->id, 'departure_time' => '06:30:00', 'arrival_time' => '07:30:00',
        'days_of_week' => [1, 1, 1, 1, 1, 1, 1], 'status' => 'Active', 'is_active' => true]);

    $this->patchJson(route('backend.removed.restore-trip', $first->id))
        ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'another trip of this bus runs at that time'));
    expect(Trip::onlyTrashed()->whereKey($first->id)->exists())->toBeTrue();
});

test('restoring a bus skips trips that clash with trips added since', function () {
    $fx = restoreFixture();
    asOwner($this, $fx['owner'], 'DELETE', "buses/{$fx['bus']->id}")->assertOk();

    // meanwhile someone re-adds a 09:00 trip on the same bus id (e.g. after the bus came back another way)
    Trip::forceCreate(['bus_id' => $fx['bus']->id, 'route_id' => $fx['route']->id, 'departure_time' => '09:00:00', 'arrival_time' => '10:00:00',
        'days_of_week' => [1, 1, 1, 1, 1, 1, 1], 'status' => 'Active', 'is_active' => true]);

    app('auth')->forgetGuards();
    $res = $this->actingAs($fx['admin'], 'staff')->patchJson(route('backend.removed.restore-bus', $fx['bus']->id))->assertOk();

    expect($res->json('restored_trips'))->toBe(2)
        ->and($res->json('skipped'))->toHaveCount(1)
        ->and($res->json('message'))->toContain('Not restored because they clash: 09:00–10:00');
});

test('restoring a bus is refused when its operator is switched off', function () {
    $fx = restoreFixture();
    $fx['bus']->delete();
    $fx['operator']->update(['is_active' => false]);

    $this->actingAs($fx['admin'], 'staff')->patchJson(route('backend.removed.restore-bus', $fx['bus']->id))
        ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Turn the operator on first'));
});

test('the removed page is for staff with a data role', function () {
    $fx     = restoreFixture();
    $staff  = Staff::create(['name' => 'Desk', 'email' => 'desk@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'staff'], ['display_name' => 'Staff'])->id);
    $noRole = Staff::create(['name' => 'None', 'email' => 'none@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);

    $this->actingAs($staff, 'staff')->get(route('backend.removed.index'))->assertOk()->assertSee('Removed buses &amp; trips', false);
    $this->actingAs($noRole, 'staff')->get(route('backend.removed.index'))->assertForbidden();
    $this->actingAs($noRole, 'staff')->patchJson(route('backend.removed.restore-bus', $fx['bus']->id))->assertForbidden();
});
