<?php

use App\Models\ActivityLog;
use App\Models\Bus;
use App\Models\City;
use App\Models\Depot;
use App\Models\District;
use App\Models\Operator;
use App\Models\Role;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\TripSubstitution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function tcbBus(Operator $op, string $name, string $number, bool $active = true): Bus
{
    return Bus::forceCreate(['operator_id' => $op->id, 'bus_name' => $name, 'bus_number' => $number,
        'bus_number_code' => str_replace(' ', '', $number), 'total_seats' => 40, 'is_active' => $active]);
}

function tcbTrip(Bus $bus, TransitRoute $route, string $from, string $to, array $over = []): Trip
{
    return Trip::forceCreate(array_merge(['bus_id' => $bus->id, 'route_id' => $route->id, 'departure_time' => "{$from}:00", 'arrival_time' => "{$to}:00",
        'days_of_week' => [1, 1, 1, 1, 1, 1, 1], 'status' => 'Active', 'is_active' => true], $over));
}

/** Rosario (3 trips) and Mercy (one trip at 12:00) of one private operator, a bus of another operator, a Government bus. */
function tcbFixture(): array
{
    $op    = Operator::forceCreate(['name' => 'Rosario Travels', 'type' => 'Private', 'phone' => '0491000001', 'is_active' => true]);
    $other = Operator::forceCreate(['name' => 'Other Co', 'type' => 'Private', 'phone' => '0491000002', 'is_active' => true]);
    $gov   = Operator::forceCreate(['name' => 'KSRTC', 'type' => 'Government', 'phone' => '0471000000', 'is_active' => true]);

    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $a = Station::forceCreate(['city_id' => $city->id, 'name' => 'Thiruvizhamkunnu', 'is_active' => true]);
    $b = Station::forceCreate(['city_id' => $city->id, 'name' => 'Mannarkkad', 'is_active' => true]);
    $route = TransitRoute::forceCreate(['origin_id' => $a->id, 'destination_id' => $b->id, 'path_signature' => 'DIRECT', 'distance' => 20, 'is_active' => true]);

    $rosario = tcbBus($op, 'Rosario', 'KL 50 A 2001');
    $mercy   = tcbBus($op, 'Mercy', 'KL 50 A 2002');
    $third   = tcbBus($op, 'Third', 'KL 50 A 2003');
    $off     = tcbBus($op, 'Parked', 'KL 50 A 2004', false);
    $foreign = tcbBus($other, 'Foreign', 'KL 07 AB 1001');
    $govBus  = tcbBus($gov, 'Fast', 'KL 15 A 1001');

    $early = tcbTrip($rosario, $route, '06:20', '07:05');
    $mid   = tcbTrip($rosario, $route, '10:45', '11:30');
    $clash = tcbTrip($rosario, $route, '12:10', '12:40');
    tcbTrip($mercy, $route, '12:00', '13:00');

    return compact('op', 'other', 'gov', 'route', 'rosario', 'mercy', 'third', 'off', 'foreign', 'govBus', 'early', 'mid', 'clash');
}

function tcbLogin($test): void
{
    $staff = Staff::create(['name' => 'Desk', 'email' => 'desk@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'staff'], ['display_name' => 'Staff'])->id);
    $test->actingAs($staff, 'staff');
}

test('picked trips move to another bus of the same operator; clashing ones stay', function () {
    $fx = tcbFixture();
    tcbLogin($this);
    $byNew   = TripSubstitution::create(['trip_id' => $fx['early']->id, 'substitute_bus_id' => $fx['mercy']->id, 'date' => today()->addDay()->toDateString(), 'reason' => 'Maintenance']);
    $byThird = TripSubstitution::create(['trip_id' => $fx['early']->id, 'substitute_bus_id' => $fx['third']->id, 'date' => today()->addDays(2)->toDateString(), 'reason' => 'Maintenance']);

    $res = $this->postJson('/backend/trips/change-bus', ['bus_id' => $fx['rosario']->id, 'to_bus_id' => $fx['mercy']->id,
        'trip_ids' => [$fx['early']->id, $fx['mid']->id, $fx['clash']->id]])->assertOk();

    expect($res->json('moved'))->toHaveCount(2)
        ->and($res->json('skipped'))->toHaveCount(1)
        ->and($res->json('skipped.0'))->toContain('12:10 Thiruvizhamkunnu → Mannarkkad')->toContain('overlaps')
        ->and($res->json('message'))->toBe('Moved 2 trips to Mercy.');
    expect($fx['early']->fresh()->bus_id)->toBe($fx['mercy']->id)
        ->and($fx['mid']->fresh()->bus_id)->toBe($fx['mercy']->id)
        ->and($fx['clash']->fresh()->bus_id)->toBe($fx['rosario']->id);
    expect(TripSubstitution::find($byNew->id))->toBeNull()->and(TripSubstitution::find($byThird->id))->not->toBeNull();

    $log = ActivityLog::where('model_type', Trip::class)->where('model_id', $fx['early']->id)->where('action', 'updated')->latest('id')->first();
    expect($log)->not->toBeNull()->and(json_encode($log->changes))->toContain('bus_id');

    // Only the clashing trip left → nothing moves → 422 with the reason.
    $this->postJson('/backend/trips/change-bus', ['bus_id' => $fx['rosario']->id, 'to_bus_id' => $fx['mercy']->id, 'trip_ids' => [$fx['clash']->id]])
        ->assertStatus(422)->assertJsonCount(1, 'skipped');
});

test('change bus is refused across operators, for Government, the same bus and a switched-off bus', function () {
    $fx = tcbFixture();
    tcbLogin($this);
    $send = fn ($from, $to) => $this->postJson('/backend/trips/change-bus', ['bus_id' => $from->id, 'to_bus_id' => $to->id, 'trip_ids' => [$fx['early']->id]]);

    $send($fx['rosario'], $fx['foreign'])->assertStatus(422)->assertJsonValidationErrors(['to_bus_id']);
    $send($fx['rosario'], $fx['rosario'])->assertStatus(422)->assertJsonValidationErrors(['to_bus_id']);
    $send($fx['rosario'], $fx['off'])->assertStatus(422)->assertJsonValidationErrors(['to_bus_id']);
    $send($fx['rosario'], $fx['govBus'])->assertStatus(422)->assertJsonValidationErrors(['to_bus_id']);
    $govTrip = tcbTrip($fx['govBus'], $fx['route'], '09:00', '10:00');
    $other   = tcbBus($fx['gov'], 'Fast 2', 'KL 15 A 1002');
    $this->postJson('/backend/trips/change-bus', ['bus_id' => $fx['govBus']->id, 'to_bus_id' => $other->id, 'trip_ids' => [$govTrip->id]])->assertStatus(422);
    expect($fx['early']->fresh()->bus_id)->toBe($fx['rosario']->id)->and($govTrip->fresh()->bus_id)->toBe($fx['govBus']->id);
});

test('trips of another bus and depot trips are not touched', function () {
    $fx = tcbFixture();
    tcbLogin($this);
    $mercyTrip = Trip::where('bus_id', $fx['mercy']->id)->first();
    $depot = Depot::create(['operator_id' => $fx['gov']->id, 'station_id' => Station::first()->id, 'name' => 'MKD']);
    $fx['mid']->forceFill(['depot_id' => $depot->id])->save(); // as if it belonged to a depot

    $res = $this->postJson('/backend/trips/change-bus', ['bus_id' => $fx['rosario']->id, 'to_bus_id' => $fx['third']->id,
        'trip_ids' => [$mercyTrip->id, $fx['mid']->id, $fx['early']->id]])->assertOk();
    expect($res->json('moved'))->toHaveCount(1)->and($res->json('skipped.0'))->toContain('depot schedule');
    expect($mercyTrip->fresh()->bus_id)->toBe($fx['mercy']->id)->and($fx['mid']->fresh()->bus_id)->toBe($fx['rosario']->id);
});

test('the bus list and the timetable button follow the operator', function () {
    $fx = tcbFixture();
    tcbLogin($this);

    $this->getJson("/backend/trips/bus/{$fx['rosario']->id}/other-buses")->assertOk()->assertJsonCount(2)
        ->assertJsonFragment(['value' => $fx['mercy']->id, 'label' => 'KL 50 A 2002 · Mercy — 1 trip'])
        ->assertJsonMissing(['value' => $fx['off']->id])->assertJsonMissing(['value' => $fx['foreign']->id]);
    $this->getJson("/backend/trips/bus/{$fx['govBus']->id}/other-buses")->assertOk()->assertExactJson([]);
    $this->getJson('/backend/trips/bus/999/other-buses')->assertNotFound();

    $this->get("/backend/trips?bus_id={$fx['rosario']->id}")->assertOk()->assertSee('Change bus…')->assertSee('trip-change-bus', false);
    tcbTrip($fx['govBus'], $fx['route'], '09:00', '10:00');
    $this->get("/backend/trips?bus_id={$fx['govBus']->id}")->assertOk()->assertDontSee('Change bus')->assertDontSee('trip-change-bus', false);
});
