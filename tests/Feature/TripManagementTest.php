<?php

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const EVERY_DAY = [1, 1, 1, 1, 1, 1, 1];
const MON_FRI   = [0, 1, 1, 1, 1, 1, 0];
const WEEKENDS  = [1, 0, 0, 0, 0, 0, 1];

/** Admin, one bus, and a route A→B plus its reverse B→A. */
function tripFixture(): array
{
    $staff = Staff::create(['name' => 'Trip Admin', 'email' => 'trips@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);

    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $a = Station::forceCreate(['city_id' => $city->id, 'name' => 'Mannarkkad Stand', 'is_active' => true]);
    $b = Station::forceCreate(['city_id' => $city->id, 'name' => 'Perinthalmanna', 'is_active' => true]);

    $operator = Operator::forceCreate(['name' => 'Swift Travels', 'is_active' => true]);
    $bus = Bus::forceCreate(['operator_id' => $operator->id, 'bus_name' => 'Swift', 'bus_number' => 'KL-07-AB-1234', 'bus_number_code' => 'KL07AB1234', 'total_seats' => 52, 'is_active' => true]);

    $there = TransitRoute::forceCreate(['origin_id' => $a->id, 'destination_id' => $b->id, 'path_signature' => 'DIRECT', 'distance' => 30, 'is_active' => true]);
    $back  = TransitRoute::forceCreate(['origin_id' => $b->id, 'destination_id' => $a->id, 'path_signature' => 'DIRECT', 'distance' => 30, 'is_active' => true]);

    return compact('staff', 'bus', 'there', 'back');
}

function tripPayload(array $fx, array $over = []): array
{
    return array_merge([
        'bus_id' => $fx['bus']->id, 'route_id' => $fx['there']->id,
        'departure_time' => '06:30', 'arrival_time' => '07:45',
        'days_of_week' => EVERY_DAY, 'status' => 'Active', 'is_active' => 1,
    ], $over);
}

test('timetable page shows the bus, day bar, summary and trips', function () {
    $fx = tripFixture();
    $this->actingAs($fx['staff'], 'staff')->postJson(route('backend.trips.store'), tripPayload($fx))->assertOk();

    $this->actingAs($fx['staff'], 'staff')->get(route('backend.trips.index', ['bus_id' => $fx['bus']->id]))
        ->assertOk()
        ->assertSee('Trips · Swift')
        ->assertSee('KL-07-AB-1234 · Swift Travels · 52 seats')
        ->assertSee('y-daybar', false)
        ->assertSee('1 trip · 1 h 15 m on the road · first 06:30 · last 06:30')
        ->assertSee('Mannarkkad Stand → Perinthalmanna')
        ->assertSee('Every day');

    $this->actingAs($fx['staff'], 'staff')->get(route('backend.trips.index', ['bus_id' => 999999]))->assertNotFound();
    $this->actingAs($fx['staff'], 'staff')->get(route('backend.trips.index'))->assertOk()->assertSee('All trips');
    $this->actingAs($fx['staff'], 'staff')->get(route('backend.trips.list', $fx['bus']->id))->assertOk()->assertSee('06:30');
});

test('run days and status are saved and can be changed', function () {
    $fx = tripFixture();
    $this->actingAs($fx['staff'], 'staff')
        ->postJson(route('backend.trips.store'), tripPayload($fx, ['days_of_week' => MON_FRI, 'status' => 'Delayed']))
        ->assertOk();

    $trip = Trip::firstOrFail();
    expect($trip->days_of_week)->toBe(MON_FRI)
        ->and($trip->status)->toBe('Delayed')
        ->and($trip->departure_time)->toBe('06:30:00');

    $this->actingAs($fx['staff'], 'staff')
        ->putJson(route('backend.trips.update', $trip->id), tripPayload($fx, ['days_of_week' => WEEKENDS, 'status' => 'Cancelled']))
        ->assertOk();

    expect($trip->fresh()->days_of_week)->toBe(WEEKENDS)->and($trip->fresh()->status)->toBe('Cancelled');

    $this->actingAs($fx['staff'], 'staff')
        ->postJson(route('backend.trips.store'), tripPayload($fx, ['days_of_week' => [0, 0, 0, 0, 0, 0, 0], 'departure_time' => '10:00', 'arrival_time' => '11:00']))
        ->assertStatus(422)->assertJsonPath('errors.days_of_week.0', 'Pick at least one day the trip runs.');
});

test('overlap only counts trips that share a run day', function () {
    $fx = tripFixture();
    $post = fn ($over) => $this->actingAs($fx['staff'], 'staff')->postJson(route('backend.trips.store'), tripPayload($fx, $over));

    $post(['days_of_week' => MON_FRI])->assertOk();
    // same time, different days: allowed (different route to avoid the duplicate rule)
    $post(['days_of_week' => WEEKENDS, 'route_id' => $fx['back']->id])->assertOk();
    // overlapping time on a shared day: refused
    $post(['days_of_week' => [0, 0, 0, 1, 0, 0, 0], 'route_id' => $fx['back']->id, 'departure_time' => '07:00', 'arrival_time' => '08:00'])
        ->assertStatus(422)->assertJsonPath('errors.departure_time.0', 'Trip overlaps with an existing trip for this bus.');
});

test('a duplicate is caught even when stored with seconds', function () {
    $fx = tripFixture();
    Trip::forceCreate(['bus_id' => $fx['bus']->id, 'route_id' => $fx['there']->id, 'departure_time' => '06:30:00', 'arrival_time' => '07:45:00',
        'days_of_week' => WEEKENDS, 'status' => 'Cancelled', 'is_active' => true]);

    $this->actingAs($fx['staff'], 'staff')->postJson(route('backend.trips.store'), tripPayload($fx, ['days_of_week' => MON_FRI]))
        ->assertStatus(422)->assertJsonPath('errors.departure_time.0', 'Duplicate trip exists for the same bus, route and departure_time.');
});

test('repeat creates every trip, or none when one clashes', function () {
    $fx = tripFixture();
    $repeat = fn ($over = []) => $this->actingAs($fx['staff'], 'staff')->postJson(route('backend.trips.repeat'), array_merge([
        'bus_id' => $fx['bus']->id, 'route_id' => $fx['there']->id, 'first' => '06:00', 'until' => '09:00',
        'every' => 60, 'length' => 45, 'days_of_week' => EVERY_DAY, 'status' => 'Active',
    ], $over));

    $repeat()->assertOk()->assertJsonPath('count', 4); // 06:00 07:00 08:00 09:00
    expect(Trip::count())->toBe(4);

    // 10:00–12:00 every 60 (3 trips) but block 11:00 first -> nothing created
    Trip::forceCreate(['bus_id' => $fx['bus']->id, 'route_id' => $fx['back']->id, 'departure_time' => '11:10:00', 'arrival_time' => '11:30:00',
        'days_of_week' => EVERY_DAY, 'status' => 'Active', 'is_active' => true]);
    $repeat(['first' => '10:00', 'until' => '12:00'])
        ->assertStatus(422)
        ->assertJsonPath('errors.departure_time.0', fn ($m) => str_contains($m, 'Nothing was created') && str_contains($m, '11:00'));
    expect(Trip::count())->toBe(5);
});

test('return form suggests the reverse route leaving after a layover', function () {
    $fx = tripFixture();
    $this->actingAs($fx['staff'], 'staff')->postJson(route('backend.trips.store'), tripPayload($fx, ['days_of_week' => MON_FRI]))->assertOk();
    $trip = Trip::firstOrFail();

    $html = $this->actingAs($fx['staff'], 'staff')
        ->get(route('backend.trips.form', ['id' => 0, 'bus_id' => $fx['bus']->id, 'copy_of' => $trip->id, 'mode' => 'return']))
        ->assertOk()
        ->assertSee('Add return trip')
        ->assertSee('Perinthalmanna → Mannarkkad Stand · DIRECT')
        ->getContent();

    expect($html)->toContain('value="08:00"')   // 07:45 + 15 min layover
        ->and($html)->toContain('value="09:15"') // + 1 h 15 m
        ->and($html)->toContain('data-duration="75"');

    $this->actingAs($fx['staff'], 'staff')
        ->get(route('backend.trips.form', ['id' => 0, 'bus_id' => $fx['bus']->id, 'copy_of' => $trip->id, 'mode' => 'duplicate']))
        ->assertOk()->assertSee('Duplicate trip')->assertSee('Mannarkkad Stand → Perinthalmanna · DIRECT');
});

test('the bus list shows how many trips each bus has', function () {
    $fx = tripFixture();
    $this->actingAs($fx['staff'], 'staff')->postJson(route('backend.trips.store'), tripPayload($fx))->assertOk();
    $this->actingAs($fx['staff'], 'staff')->postJson(route('backend.trips.store'), tripPayload($fx, ['departure_time' => '09:00', 'arrival_time' => '10:15']))->assertOk();
    $idle = Bus::forceCreate(['operator_id' => $fx['bus']->operator_id, 'bus_name' => 'Idle', 'bus_number' => 'KL-07-AB-9999', 'bus_number_code' => 'KL07AB9999', 'total_seats' => 40, 'is_active' => true]);

    $rows = collect($this->actingAs($fx['staff'], 'staff')->getJson(route('backend.buses.datatable'))->assertOk()->json('data'))->keyBy('id');

    expect($rows[$fx['bus']->id]['trips_count'])->toBe(2)
        ->and($rows[$idle->id]['trips_count'])->toBe(0);

    $this->actingAs($fx['staff'], 'staff')->get('/backend/buses')->assertOk()->assertSee('Buses &amp; Trips', false)->assertDontSee('&amp;amp;', false);
});
