<?php

use App\Models\Bus;
use App\Models\City;
use App\Models\CrewMember;
use App\Models\District;
use App\Models\Operator;
use App\Models\Role;
use App\Models\RouteNode;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\TripSubstitution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const FLEET_DAILY = [1, 1, 1, 1, 1, 1, 1];

beforeEach(function () {
    $this->travelTo(now()->setTime(9, 0)); // fixed clock: trips below are at 08:30, 10:00...
});

function fleetOwner(string $phone, ?Operator $operator): User
{
    $user = User::create(['name' => 'Owner', 'phone' => $phone, 'pin' => Hash::make('1234'), 'is_active' => true]);
    $user->forceFill(['operator_id' => $operator?->id])->save();

    return $user;
}

function fleetBus(Operator $operator, string $code): Bus
{
    return Bus::create(['operator_id' => $operator->id, 'bus_name' => 'Swift', 'bus_number' => $code, 'bus_number_code' => $code, 'total_seats' => 40]);
}

/** Two operators with an owner each, a route with stops, and a spare bus for the first. */
function fleetFixture(): array
{
    $mine   = Operator::create(['name' => 'Swift Travels']);
    $theirs = Operator::create(['name' => 'Other Travels']);

    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $a = Station::forceCreate(['city_id' => $city->id, 'name' => 'Mannarkkad Stand', 'is_active' => true]);
    $b = Station::forceCreate(['city_id' => $city->id, 'name' => 'Perinthalmanna', 'is_active' => true]);
    $route = TransitRoute::create(['origin_id' => $a->id, 'destination_id' => $b->id, 'path_signature' => 'DIRECT', 'distance' => 30]);
    RouteNode::create(['route_id' => $route->id, 'station_id' => $a->id, 'stop_sequence' => 1, 'distance_from_origin' => 0]);
    RouteNode::create(['route_id' => $route->id, 'station_id' => $b->id, 'stop_sequence' => 2, 'distance_from_origin' => 30]);

    return [
        'owner' => fleetOwner('9876500001', $mine), 'other' => fleetOwner('9876500002', $theirs),
        'mine' => $mine, 'theirs' => $theirs, 'route' => $route,
        'bus' => fleetBus($mine, 'KL07AB1234'), 'spare' => fleetBus($mine, 'KL07AB5678'), 'foreign' => fleetBus($theirs, 'KL09ZZ9999'),
    ];
}

/** Request as this user with a real fleet token (each call starts with a clean auth guard). */
function asFleet($test, User $user, string $method, string $path, array $data = [])
{
    app('auth')->forgetGuards();
    $token = $user->createToken('fleet_app', ['fleet'])->plainTextToken;

    return $test->withToken($token)->json($method, "/api/v1/fleet/{$path}", $data);
}

function fleetTrip(Bus $bus, TransitRoute $route, string $from, string $to, array $over = []): Trip
{
    return Trip::create(array_merge(['bus_id' => $bus->id, 'route_id' => $route->id, 'departure_time' => "{$from}:00", 'arrival_time' => "{$to}:00", 'days_of_week' => FLEET_DAILY, 'status' => 'Active'], $over));
}

// ---------------------------------------------------------------- login

test('fleet login gives a fleet token and leaves the passenger app signed in', function () {
    $fx = fleetFixture();
    $login = ['phone' => '9876500001', 'pin' => '1234'];

    $user = $this->postJson('/api/v1/user/login', $login)->assertOk()->json('data.token');
    $this->postJson('/api/v1/fleet/login', $login)->assertOk()
        ->assertJsonPath('data.operator.name', 'Swift Travels')->assertJsonMissingPath('data.user.pin');
    $fleet = $this->postJson('/api/v1/fleet/login', $login)->assertOk()->json('data.token');

    // one token per app
    expect($fx['owner']->tokens()->pluck('name')->sort()->values()->all())->toBe(['fleet_app', 'user_app']);

    $this->withToken($user)->getJson('/api/v1/user/me')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($fleet)->getJson('/api/v1/fleet/me')->assertOk();
    $this->withToken($fleet)->postJson('/api/v1/fleet/logout')->assertOk();
    expect($fx['owner']->tokens()->pluck('name')->all())->toBe(['user_app']);
});

test('wrong pins lock the account across both apps', function () {
    fleetFixture();
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/fleet/login', ['phone' => '9876500001', 'pin' => '0000'])->assertUnauthorized();
    }
    $this->postJson('/api/v1/user/login', ['phone' => '9876500001', 'pin' => '1234'])->assertUnauthorized();
});

test('a passenger token, a guest and an unlinked account cannot use fleet data', function () {
    $fx = fleetFixture();
    $this->getJson('/api/v1/fleet/buses')->assertUnauthorized();

    $token = $fx['owner']->createToken('user_app', ['user'])->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/fleet/buses')->assertForbidden();
    $this->withToken($token)->getJson('/api/v1/fleet/me')->assertForbidden();

    $new = fleetOwner('9876500003', null);
    asFleet($this, $new, 'GET', 'me')->assertOk()->assertJsonPath('data.operator', null);
    asFleet($this, $new, 'GET', 'buses')->assertForbidden();

    $fx['mine']->update(['is_active' => false]);
    asFleet($this, $fx['owner'], 'GET', 'buses')->assertForbidden();
});

test('a fleet token cannot use staff endpoints', function () {
    $fx = fleetFixture();
    $token = $fx['owner']->createToken('fleet_app', ['fleet'])->plainTextToken;
    $this->withToken($token)->deleteJson("/api/v1/buses/{$fx['foreign']->id}")->assertForbidden();
});

test('registration keeps an optional name and refuses HTML and operator_id', function () {
    $fx = fleetFixture();
    $data = ['name' => 'Asha', 'phone' => '9876500009', 'pin' => '1234', 'confirm_pin' => '1234', 'operator_id' => $fx['mine']->id];
    $this->postJson('/api/v1/user/register', ['name' => '<b>x</b>'] + $data)->assertStatus(422);
    $this->postJson('/api/v1/user/register', $data)->assertCreated();

    $user = User::where('phone', '9876500009')->first();
    expect($user->name)->toBe('Asha')->and($user->operator_id)->toBeNull();
});

// ---------------------------------------------------------------- ownership

test('another operator\'s records are not listed and answer 404', function () {
    $fx = fleetFixture();
    $trip   = fleetTrip($fx['foreign'], $fx['route'], '10:00', '11:00');
    $member = CrewMember::create(['operator_id' => $fx['theirs']->id, 'name' => 'Ravi', 'role' => 'Driver']);
    $spare  = fleetBus($fx['theirs'], 'KL09ZZ8888');
    $swap   = TripSubstitution::create(['trip_id' => $trip->id, 'substitute_bus_id' => $spare->id, 'date' => today()->toDateString(), 'reason' => 'Maintenance']);

    foreach (['buses' => 2, 'crew' => 0, 'trips' => 0, 'today' => 0, 'substitutions' => 0] as $path => $count) {
        asFleet($this, $fx['owner'], 'GET', $path . '?operator_id=' . $fx['theirs']->id)->assertOk()->assertJsonCount($count, 'data');
    }

    asFleet($this, $fx['owner'], 'PUT', "buses/{$fx['foreign']->id}", ['bus_name' => 'Mine'])->assertNotFound();
    asFleet($this, $fx['owner'], 'DELETE', "buses/{$fx['foreign']->id}")->assertNotFound();
    asFleet($this, $fx['owner'], 'PUT', "buses/{$fx['foreign']->id}/crew", ['driver_id' => null, 'staff_id' => null])->assertNotFound();
    asFleet($this, $fx['owner'], 'PUT', "trips/{$trip->id}", ['status' => 'Cancelled'])->assertNotFound();
    asFleet($this, $fx['owner'], 'DELETE', "trips/{$trip->id}")->assertNotFound();
    asFleet($this, $fx['owner'], 'PUT', "crew/{$member->id}", ['name' => 'X'])->assertNotFound();
    asFleet($this, $fx['owner'], 'DELETE', "crew/{$member->id}")->assertNotFound();
    asFleet($this, $fx['owner'], 'DELETE', "substitutions/{$swap->id}")->assertNotFound();

    // and cannot be pulled in through a body field
    asFleet($this, $fx['owner'], 'PUT', "buses/{$fx['bus']->id}/crew", ['driver_id' => $member->id, 'staff_id' => null])->assertStatus(422);
    asFleet($this, $fx['owner'], 'POST', 'trips', ['bus_id' => $fx['foreign']->id, 'route_id' => $fx['route']->id, 'departure_time' => '12:00', 'arrival_time' => '13:00', 'days_of_week' => FLEET_DAILY])
        ->assertStatus(422)->assertJsonValidationErrors(['bus_id']);
    asFleet($this, $fx['owner'], 'POST', 'substitutions', ['trip_id' => $trip->id, 'substitute_bus_id' => $fx['bus']->id, 'date' => today()->toDateString(), 'reason' => 'Maintenance'])
        ->assertStatus(422)->assertJsonValidationErrors(['trip_id']);
});

// ---------------------------------------------------------------- buses and crew

test('an owner adds, edits, removes and re-adds a bus', function () {
    $fx = fleetFixture();
    $data = ['bus_name' => 'Rocket', 'bus_number' => 'kl 10 cd 4321', 'category' => 'Ordinary', 'total_seats' => 48, 'operator_id' => $fx['theirs']->id];

    $id = asFleet($this, $fx['owner'], 'POST', 'buses', $data)->assertCreated()
        ->assertJsonPath('data.bus_number', 'KL 10 CD 4321')->json('data.id');
    expect(Bus::find($id)->operator_id)->toBe($fx['mine']->id);

    asFleet($this, $fx['owner'], 'PUT', "buses/{$id}", ['total_seats' => 50, 'operator_id' => $fx['theirs']->id])->assertOk()->assertJsonPath('data.total_seats', 50);
    expect(Bus::find($id)->operator_id)->toBe($fx['mine']->id);

    asFleet($this, $fx['owner'], 'POST', 'buses', ['bus_number' => 'KL10CD4321'] + $data)->assertStatus(422)->assertJsonValidationErrors(['bus_number']);
    asFleet($this, $fx['owner'], 'PUT', "buses/{$id}", ['bus_number' => 'KL09ZZ9999'])->assertStatus(422)->assertJsonValidationErrors(['bus_number']);

    $trip   = fleetTrip(Bus::find($id), $fx['route'], '10:00', '11:00');
    $driver = CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Ravi', 'role' => 'Driver', 'bus_id' => $id]);
    asFleet($this, $fx['owner'], 'DELETE', "buses/{$id}")->assertOk();
    expect(Bus::find($id))->toBeNull()->and(Trip::find($trip->id))->toBeNull()->and($driver->fresh()->bus_id)->toBeNull();

    // a removed bus stays taken for others, and comes back for its owner
    asFleet($this, $fx['other'], 'POST', 'buses', $data)->assertStatus(422);
    asFleet($this, $fx['owner'], 'POST', 'buses', ['bus_name' => 'Rocket 2'] + $data)->assertCreated()
        ->assertJsonPath('data.id', $id)->assertJsonPath('data.bus_name', 'Rocket 2')->assertJsonPath('data.trips_count', 0);
});

test('crew are managed and assigned to one bus at a time', function () {
    $fx = fleetFixture();
    $add = fn (string $name, string $role) => asFleet($this, $fx['owner'], 'POST', 'crew', ['name' => $name, 'role' => $role, 'phone' => '9000000001'])->assertCreated()->json('data.id');
    $driver = $add('Ravi', 'Driver');
    $second = $add('Mohan', 'Driver');
    $staff  = $add('Suresh', 'Cleaner');

    asFleet($this, $fx['owner'], 'POST', 'crew', ['name' => 'X', 'role' => 'Pilot'])->assertStatus(422);

    $assign = fn (Bus $bus, $d, $s) => asFleet($this, $fx['owner'], 'PUT', "buses/{$bus->id}/crew", ['driver_id' => $d, 'staff_id' => $s]);
    $assign($fx['bus'], $driver, $staff)->assertOk()->assertJsonPath('data.driver.name', 'Ravi')->assertJsonPath('data.staff.name', 'Suresh');
    $assign($fx['bus'], $staff, null)->assertStatus(422)->assertJsonValidationErrors(['driver_id']);

    // replaced driver is freed; moving someone empties their old place
    $assign($fx['bus'], $second, $staff)->assertOk()->assertJsonPath('data.driver.name', 'Mohan');
    expect(CrewMember::find($driver)->bus_id)->toBeNull();
    $assign($fx['spare'], $second, null)->assertOk();
    expect(CrewMember::find($second)->bus_id)->toBe($fx['spare']->id)->and(CrewMember::where('bus_id', $fx['bus']->id)->pluck('id')->all())->toBe([$staff]);

    // off duty or a new kind of role frees the bus
    asFleet($this, $fx['owner'], 'PUT', "crew/{$second}", ['is_active' => false])->assertOk()->assertJsonPath('data.bus_id', null);
    asFleet($this, $fx['owner'], 'PUT', "crew/{$staff}", ['role' => 'Conductor'])->assertOk()->assertJsonPath('data.bus_id', $fx['bus']->id);
    asFleet($this, $fx['owner'], 'PUT', "crew/{$staff}", ['role' => 'Driver'])->assertOk()->assertJsonPath('data.bus_id', null);
    $assign($fx['bus'], $second, null)->assertStatus(422);

    asFleet($this, $fx['owner'], 'DELETE', "crew/{$driver}")->assertOk();
    asFleet($this, $fx['owner'], 'GET', 'crew')->assertJsonCount(2, 'data');
});

// ---------------------------------------------------------------- trips, today, dashboard

test('an owner manages trips with the shared timetable rules', function () {
    $fx = fleetFixture();
    $data = ['bus_id' => $fx['bus']->id, 'route_id' => $fx['route']->id, 'departure_time' => '06:30', 'arrival_time' => '07:45', 'days_of_week' => FLEET_DAILY];

    $id = asFleet($this, $fx['owner'], 'POST', 'trips', $data)->assertCreated()
        ->assertJsonPath('data.route.origin.name', 'Mannarkkad Stand')->json('data.id');

    asFleet($this, $fx['owner'], 'POST', 'trips', ['departure_time' => '07:00', 'arrival_time' => '08:00'] + $data)->assertStatus(422);
    asFleet($this, $fx['owner'], 'POST', 'trips', ['departure_time' => '23:00', 'arrival_time' => '01:00'] + $data)->assertStatus(422)->assertJsonValidationErrors(['arrival_time']);
    asFleet($this, $fx['owner'], 'POST', 'trips', ['departure_time' => '12:00', 'arrival_time' => '13:00', 'days_of_week' => [0, 0, 0, 0, 0, 0, 0]] + $data)->assertStatus(422)->assertJsonValidationErrors(['days_of_week']);

    asFleet($this, $fx['owner'], 'PUT', "trips/{$id}", ['status' => 'Delayed', 'arrival_time' => '08:00'])->assertOk()
        ->assertJsonPath('data.status', 'Delayed')->assertJsonPath('data.arrival_time', '08:00:00');
    asFleet($this, $fx['owner'], 'GET', "trips?bus_id={$fx['spare']->id}")->assertJsonCount(0, 'data');
    asFleet($this, $fx['owner'], 'GET', "trips?bus_id={$fx['bus']->id}")->assertJsonCount(1, 'data');
    asFleet($this, $fx['owner'], 'DELETE', "trips/{$id}")->assertOk();
    asFleet($this, $fx['owner'], 'GET', 'trips')->assertJsonCount(0, 'data');
});

test('today and the dashboard count only what really runs', function () {
    $fx = fleetFixture();
    CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Ravi', 'role' => 'Driver', 'bus_id' => $fx['bus']->id]);
    CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Idle', 'role' => 'Driver']);
    $notToday = FLEET_DAILY;
    $notToday[now()->dayOfWeek] = 0;

    fleetTrip($fx['bus'], $fx['route'], '08:30', '09:30');                                  // on the road at 09:00
    fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00', ['days_of_week' => $notToday]);
    fleetTrip($fx['bus'], $fx['route'], '12:00', '13:00', ['status' => 'Cancelled']);
    fleetTrip($fx['spare'], $fx['route'], '14:00', '15:00');                                // no driver

    asFleet($this, $fx['owner'], 'GET', 'today')->assertOk()->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.bus.driver.name', 'Ravi')
        ->assertJsonPath('data.0.route.stops.1.name', 'Perinthalmanna');

    $res = asFleet($this, $fx['owner'], 'GET', 'dashboard')->assertOk()
        ->assertJsonPath('data.buses', 2)->assertJsonPath('data.trips_today', 2)->assertJsonPath('data.crew_on_duty', 1);
    expect(array_column($res->json('data.alerts'), 'type'))->toBe(['no_driver', 'cancelled', 'on_trip']);
});

// ---------------------------------------------------------------- substitutions

test('a replacement bus runs one trip on one date', function () {
    $fx   = fleetFixture();
    $trip = fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00');
    $data = ['trip_id' => $trip->id, 'substitute_bus_id' => $fx['spare']->id, 'date' => today()->toDateString(), 'reason' => 'Mechanical Breakdown'];
    $post = fn (array $over = []) => asFleet($this, $fx['owner'], 'POST', 'substitutions', array_merge($data, $over));

    $post(['substitute_bus_id' => $fx['bus']->id])->assertStatus(422)->assertJsonValidationErrors(['substitute_bus_id']);
    $post(['substitute_bus_id' => $fx['foreign']->id])->assertStatus(422)->assertJsonValidationErrors(['substitute_bus_id']);
    $post(['date' => today()->subDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors(['date']);
    $post(['reason' => 'Because'])->assertStatus(422);

    $id = $post()->assertCreated()->assertJsonPath('data.substitute_bus.id', $fx['spare']->id)->json('data.id');
    $post()->assertStatus(422)->assertJsonValidationErrors(['trip_id']);

    asFleet($this, $fx['owner'], 'GET', 'today')->assertJsonPath('data.0.bus.id', $fx['spare']->id)->assertJsonPath('data.0.usual_bus.id', $fx['bus']->id);
    expect($trip->fresh()->bus_id)->toBe($fx['bus']->id);
    asFleet($this, $fx['owner'], 'GET', 'substitutions')->assertJsonCount(1, 'data');

    // next day is back to normal, and the past replacement is no longer listed
    $this->travel(1)->days();
    asFleet($this, $fx['owner'], 'GET', 'today')->assertJsonPath('data.0.bus.id', $fx['bus']->id)->assertJsonPath('data.0.usual_bus', null);
    asFleet($this, $fx['owner'], 'GET', 'substitutions')->assertJsonCount(0, 'data');
    $this->travel(-1)->days();

    asFleet($this, $fx['owner'], 'DELETE', "substitutions/{$id}")->assertOk();
    asFleet($this, $fx['owner'], 'GET', 'today')->assertJsonPath('data.0.bus.id', $fx['bus']->id);
});

test('a busy replacement bus is refused, counting other replacements', function () {
    $fx    = fleetFixture();
    $third = fleetBus($fx['mine'], 'KL07AB0003');
    $trip  = fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00');
    $clash = fleetTrip($fx['spare'], $fx['route'], '10:30', '11:30');
    $post  = fn (Trip $t, Bus $b, ?string $date = null) => asFleet($this, $fx['owner'], 'POST', 'substitutions', ['trip_id' => $t->id, 'substitute_bus_id' => $b->id, 'date' => $date ?? today()->toDateString(), 'reason' => 'Maintenance']);

    $post($trip, $fx['spare'])->assertStatus(422)->assertJsonValidationErrors(['substitute_bus_id']);
    $post($clash, $third)->assertCreated();              // the spare's own trip is now run by the third bus
    $post($trip, $third)->assertStatus(422);             // so the third bus is busy
    $post($trip, $fx['spare'])->assertCreated();         // and the spare is free

    $over = fleetTrip($fx['bus'], $fx['route'], '07:00', '08:00');
    $post($over, $third)->assertStatus(422)->assertJsonValidationErrors(['date']);
    $post($over, $third, today()->addDay()->toDateString())->assertCreated();

    // removing the replacement bus drops its coming replacements
    asFleet($this, $fx['owner'], 'DELETE', "buses/{$third->id}")->assertOk();
    expect(TripSubstitution::where('substitute_bus_id', $third->id)->count())->toBe(0);
});

// ---------------------------------------------------------------- admin panel link

test('an admin links and unlinks the owner of an operator', function () {
    $fx    = fleetFixture();
    $staff = Staff::create(['name' => 'Admin', 'email' => 'a@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::create(['name' => 'admin'])->id);
    $new  = fleetOwner('9876500003', null);
    $save = fn (array $over) => $this->actingAs($staff, 'staff')->putJson(route('backend.operators.update', $fx['mine']->id), array_merge(['name' => 'Swift Travels', 'type' => 'Private', 'phone' => '9'], $over));

    $save(['owner_phone' => '9999999999'])->assertStatus(422)->assertJsonValidationErrors(['owner_phone']);
    $save(['owner_phone' => '9876500002'])->assertStatus(422)->assertJsonValidationErrors(['owner_phone']); // owns another operator
    $save(['type' => 'Government', 'owner_phone' => '9876500003'])->assertStatus(422);
    $save(['name' => 'Private', 'owner_phone' => '9876500003'])->assertStatus(422);
    expect($fx['mine']->fresh()->name)->toBe('Swift Travels'); // refused saves change nothing

    $save([])->assertOk(); // field not sent: link untouched
    expect($fx['owner']->fresh()->operator_id)->toBe($fx['mine']->id);

    $fx['owner']->createToken('fleet_app', ['fleet']);
    $fx['owner']->createToken('user_app', ['user']);
    $save(['owner_phone' => '+91 98765 00003'])->assertOk();
    expect($new->fresh()->operator_id)->toBe($fx['mine']->id)
        ->and($fx['owner']->fresh()->operator_id)->toBeNull()
        ->and($fx['owner']->tokens()->pluck('name')->all())->toBe(['user_app']);

    $this->actingAs($staff, 'staff')->get(route('backend.operators.form', $fx['mine']->id))->assertOk()->assertSee('9876500003');
    $this->actingAs($staff, 'staff')->get(route('backend.operators.form'))->assertOk();

    $save(['owner_phone' => ''])->assertOk();
    expect($new->fresh()->operator_id)->toBeNull();
});
