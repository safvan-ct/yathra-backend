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

    foreach (['buses' => 2, 'crew' => 0, 'trips' => 0, 'day' => 0, 'substitutions' => 0] as $path => $count) {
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

test('buses and crew are searched on the server and paged without gaps', function () {
    $fx = fleetFixture();
    foreach (range(1, 22) as $i) {
        $code = sprintf('KL55CD10%02d', $i);
        Bus::create(['operator_id' => $fx['mine']->id, 'bus_name' => 'Rocket', 'bus_number' => sprintf('KL 55 CD 10%02d', $i), 'bus_number_code' => $code, 'total_seats' => 40]);
        CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Same Name', 'role' => $i % 2 ? 'Driver' : 'Cleaner']);
    }
    $get = fn (string $path) => asFleet($this, $fx['owner'], 'GET', $path)->assertOk();

    foreach (['buses' => 24, 'crew' => 22] as $path => $total) {
        $ids = collect(range(1, 3))->flatMap(fn ($page) => $get("{$path}?per_page=10&page={$page}")->assertJsonPath('pagination.total', $total)->json('data.*.id'));
        expect($ids->unique()->count())->toBe($total)->and($ids->count())->toBe($total);
    }

    foreach (['1022' => 1, 'kl55cd' => 22, 'KL 55 cd' => 22, 'kl-55-cd-1003' => 1, 'rock' => 22, '%%zz' => 0, 'KL09' => 0] as $search => $count) {
        $get('buses?per_page=10&search=' . urlencode($search))->assertJsonPath('pagination.total', $count);
    }
    $get('crew?search=cleaner')->assertJsonPath('pagination.total', 11);

    CrewMember::where('role', 'Driver')->first()->update(['is_active' => false]);
    $get('crew?driver=1')->assertJsonPath('pagination.total', 11);
    $get('crew?driver=1&is_active=1')->assertJsonPath('pagination.total', 10);
    expect($get('crew?driver=0&per_page=100')->json('data.*.role'))->toHaveCount(11)->not->toContain('Driver');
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

test('the day and the dashboard count only what really runs', function () {
    $fx = fleetFixture();
    CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Ravi', 'role' => 'Driver', 'bus_id' => $fx['bus']->id]);
    $notToday = FLEET_DAILY;
    $notToday[now()->dayOfWeek] = 0;

    fleetTrip($fx['bus'], $fx['route'], '07:00', '08:00');                                  // over at 09:00
    fleetTrip($fx['bus'], $fx['route'], '08:30', '09:30', ['status' => 'Delayed']);         // on the road
    fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00', ['days_of_week' => $notToday]);
    fleetTrip($fx['bus'], $fx['route'], '12:00', '13:00', ['status' => 'Cancelled']);       // stopped in the timetable
    fleetTrip($fx['spare'], $fx['route'], '14:00', '15:00');                                // no driver

    asFleet($this, $fx['owner'], 'GET', 'day')->assertOk()->assertJsonCount(3, 'data')
        ->assertJsonPath('data.1.bus.driver.name', 'Ravi')->assertJsonPath('data.1.status', 'Active')
        ->assertJsonPath('data.0.route.stops.1.name', 'Perinthalmanna');

    $tomorrow = today()->addDay()->toDateString();
    asFleet($this, $fx['owner'], 'GET', "day?date={$tomorrow}")->assertOk()->assertJsonCount(4, 'data');
    foreach (['nope', today()->subDay()->toDateString(), today()->addDays(31)->toDateString()] as $bad) {
        asFleet($this, $fx['owner'], 'GET', "day?date={$bad}")->assertStatus(422);
    }

    $home = fn () => asFleet($this, $fx['owner'], 'GET', 'dashboard')->assertOk();
    $home()->assertJsonPath('data.buses', 2)->assertJsonPath('data.trips_today', 3)->assertJsonPath('data.trips_left', 2)->assertJsonPath('data.running', 1)
        ->assertJsonPath('data.attention.0', ['type' => 'no_driver', 'count' => 1, 'name' => 'KL07AB5678']);

    // the warning stays after the last trip of the day
    $this->travelTo(now()->setTime(23, 0));
    $home()->assertJsonPath('data.trips_left', 0)->assertJsonPath('data.attention.0.type', 'no_driver');
});

// ---------------------------------------------------------------- one-day changes

test('a trip is late or cancelled on one date only', function () {
    $fx   = fleetFixture();
    $trip = fleetTrip($fx['bus'], $fx['route'], '08:30', '09:30');
    $day  = today()->toDateString();
    $put  = fn (array $body, ?User $user = null) => asFleet($this, $user ?? $fx['owner'], 'PUT', "trips/{$trip->id}/day-status", $body + ['date' => $day]);
    $undo = fn () => asFleet($this, $fx['owner'], 'DELETE', "trips/{$trip->id}/day-status?date={$day}");
    $row  = fn (string $query = '') => asFleet($this, $fx['owner'], 'GET', "day{$query}")->json('data.0');

    $put(['status' => 'Late'])->assertStatus(422)->assertJsonValidationErrors(['delay_minutes']);
    $put(['status' => 'Late', 'delay_minutes' => 0])->assertStatus(422);
    $put(['status' => 'Active'])->assertStatus(422);
    $put(['status' => 'Cancelled', 'date' => today()->subDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors(['date']);
    $put(['status' => 'Cancelled', 'reason' => '<b>x</b>'])->assertStatus(422);
    $put(['status' => 'Cancelled'], $fx['other'])->assertNotFound();
    $undo()->assertNotFound();

    $put(['status' => 'Late', 'delay_minutes' => 10])->assertOk();
    $put(['status' => 'Late', 'delay_minutes' => 45])->assertOk();
    expect($row())->toMatchArray(['status' => 'Late', 'delay_minutes' => 45])->and($trip->fresh()->status)->toBe('Active');
    expect($row('?date=' . today()->addDay()->toDateString()))->toMatchArray(['status' => 'Active', 'delay_minutes' => 0]);

    // 45 min late: still running at 10:00, over at 10:15
    $this->travelTo(now()->setTime(10, 0));
    asFleet($this, $fx['owner'], 'GET', 'dashboard')->assertJsonPath('data.running', 1);
    $put(['status' => 'Cancelled', 'reason' => 'Breakdown'])->assertOk();
    expect($row())->toMatchArray(['status' => 'Cancelled', 'delay_minutes' => 0, 'reason' => 'Breakdown']);
    asFleet($this, $fx['owner'], 'GET', 'dashboard')->assertJsonPath('data.trips_today', 0);
    $put(['status' => 'Late', 'delay_minutes' => 5])->assertStatus(422); // its timetable time is over now
});

test('a finished trip cannot be changed and a cancelled one cannot be late or replaced', function () {
    $fx    = fleetFixture();
    $day   = today()->toDateString();
    $over  = fleetTrip($fx['bus'], $fx['route'], '07:00', '08:00');
    $trip  = fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00');
    $clash = fleetTrip($fx['spare'], $fx['route'], '10:30', '11:30');
    $put   = fn (Trip $t, array $body) => asFleet($this, $fx['owner'], 'PUT', "trips/{$t->id}/day-status", $body + ['date' => $day]);
    $swap  = fn (Trip $t, Bus $b) => asFleet($this, $fx['owner'], 'POST', 'substitutions', ['trip_id' => $t->id, 'substitute_bus_id' => $b->id, 'date' => $day, 'reason' => 'Maintenance']);
    $undo  = fn (Trip $t) => asFleet($this, $fx['owner'], 'DELETE', "trips/{$t->id}/day-status?date={$day}");

    $put($over, ['status' => 'Cancelled'])->assertStatus(422)->assertJsonValidationErrors(['date']);

    $put($trip, ['status' => 'Cancelled'])->assertOk();
    $put($trip, ['status' => 'Late', 'delay_minutes' => 5])->assertStatus(422)->assertJsonValidationErrors(['status']);
    $swap($trip, $fx['spare'])->assertStatus(422)->assertJsonValidationErrors(['trip_id']);

    // the bus of a cancelled trip may replace another; then the trip cannot come back
    $id = $swap($clash, $fx['bus'])->assertCreated()->json('data.id');
    $undo($trip)->assertStatus(422)->assertJsonValidationErrors(['status']);
    asFleet($this, $fx['owner'], 'DELETE', "substitutions/{$id}")->assertOk();
    $undo($trip)->assertOk();
    expect(asFleet($this, $fx['owner'], 'GET', 'day')->json('data.1.status'))->toBe('Active');

    // cancelling a replaced trip frees the replacement bus
    $third = fleetBus($fx['mine'], 'KL07AB0003');
    $id = $swap($trip, $third)->assertCreated()->json('data.id');
    $put($trip, ['status' => 'Cancelled'])->assertOk();
    expect(TripSubstitution::find($id))->toBeNull();

    // a replacement cannot be removed while its usual bus is needed elsewhere, or after the trip
    $id = $swap($clash, $third)->assertCreated()->json('data.id');
    $undo($trip)->assertOk();
    $other = $swap($trip, $fx['spare'])->assertCreated()->json('data.id');
    asFleet($this, $fx['owner'], 'DELETE', "substitutions/{$id}")->assertStatus(422);
    $this->travelTo(now()->setTime(12, 0));
    asFleet($this, $fx['owner'], 'DELETE', "substitutions/{$other}")->assertStatus(422);
});

test('passengers see today\'s change without the private parts', function () {
    $fx = fleetFixture();
    CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Ravi Driver', 'phone' => '9000000001', 'role' => 'Driver', 'bus_id' => $fx['spare']->id]);
    $late  = fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00');
    $off   = fleetTrip($fx['bus'], $fx['route'], '12:00', '13:00');
    $plain = fleetTrip($fx['bus'], $fx['route'], '14:00', '15:00');
    $day   = today()->toDateString();

    asFleet($this, $fx['owner'], 'PUT', "trips/{$late->id}/day-status", ['date' => $day, 'status' => 'Late', 'delay_minutes' => 15, 'reason' => 'Secret reason'])->assertOk();
    asFleet($this, $fx['owner'], 'POST', 'substitutions', ['trip_id' => $late->id, 'substitute_bus_id' => $fx['spare']->id, 'date' => $day, 'reason' => 'Maintenance'])->assertCreated();
    asFleet($this, $fx['owner'], 'PUT', "trips/{$off->id}/day-status", ['date' => $day, 'status' => 'Cancelled'])->assertOk();
    app('auth')->forgetGuards();
    $this->flushHeaders();

    $res = $this->getJson("/api/v1/trips?bus_id={$fx['bus']->id}")->assertOk();
    expect($res->json('data.0.today'))->toBe(['status' => 'Late', 'delay_minutes' => 15, 'replacement_bus' => ['bus_name' => 'Swift', 'bus_number' => 'KL07AB5678', 'bus_color' => 'Blue']])
        ->and($res->json('data.1.today'))->toBe(['status' => 'Cancelled', 'delay_minutes' => 0, 'replacement_bus' => null])
        ->and($res->json('data.2.today'))->toBeNull();
    $one = $this->getJson("/api/v1/trips/{$late->id}")->assertOk()->assertJsonPath('data.today.delay_minutes', 15);
    foreach ([$res, $one] as $r) {
        expect($r->getContent())->not->toContain('Secret')->not->toContain('Maintenance')->not->toContain('Ravi')->not->toContain('9000000001');
    }

    // query rows of the search get the same
    $rows = app(App\Services\TripDayService::class)->apply(collect([(object) ['trip_id' => $off->id], (object) ['trip_id' => $plain->id]]));
    expect($rows[0]->today['status'])->toBe('Cancelled')->and($rows[1]->today)->toBeNull();

    // tomorrow is a normal day
    $this->travel(1)->days();
    $this->getJson("/api/v1/trips/{$late->id}")->assertJsonPath('data.today', null);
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

    asFleet($this, $fx['owner'], 'GET', 'day')->assertJsonPath('data.0.bus.id', $fx['spare']->id)->assertJsonPath('data.0.usual_bus.id', $fx['bus']->id);
    expect($trip->fresh()->bus_id)->toBe($fx['bus']->id);
    asFleet($this, $fx['owner'], 'GET', 'substitutions')->assertJsonCount(1, 'data');

    // next day is back to normal, and the past replacement is no longer listed
    $this->travel(1)->days();
    asFleet($this, $fx['owner'], 'GET', 'day')->assertJsonPath('data.0.bus.id', $fx['bus']->id)->assertJsonPath('data.0.usual_bus', null);
    asFleet($this, $fx['owner'], 'GET', 'substitutions')->assertJsonCount(0, 'data');
    $this->travel(-1)->days();

    asFleet($this, $fx['owner'], 'DELETE', "substitutions/{$id}")->assertOk();
    asFleet($this, $fx['owner'], 'GET', 'day')->assertJsonPath('data.0.bus.id', $fx['bus']->id);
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

// ---------------------------------------------------------------- papers, money, service log

test('only buses that are free at the time of a trip are offered as replacement', function () {
    $fx   = fleetFixture();
    $date = today()->addDays(2)->toDateString();
    $trip = fleetTrip($fx['bus'], $fx['route'], '08:00', '09:00');
    fleetTrip($fx['spare'], $fx['route'], '09:00', '10:00'); // starts when the trip ends: still free
    $busy = fleetBus($fx['mine'], 'KL07AB1111');
    $clash = fleetTrip($busy, $fx['route'], '08:30', '09:30');
    fleetBus($fx['mine'], 'KL07AB2222')->update(['is_active' => false]);
    $free = fn () => asFleet($this, $fx['owner'], 'GET', "buses?free_for_trip={$trip->id}&date={$date}")->assertOk()->json('data.*.id');

    expect($free())->toBe([$fx['spare']->id]);

    // Its own trip is cancelled that day, so the bus becomes free.
    asFleet($this, $fx['owner'], 'PUT', "trips/{$clash->id}/day-status", ['date' => $date, 'status' => 'Cancelled'])->assertOk();
    expect($free())->toEqualCanonicalizing([$fx['spare']->id, $busy->id]);

    // Every offered bus is accepted, and then is busy itself.
    asFleet($this, $fx['owner'], 'POST', 'substitutions', ['trip_id' => $trip->id, 'substitute_bus_id' => $busy->id, 'date' => $date, 'reason' => 'Maintenance'])->assertCreated();
    expect($free())->toBe([$fx['spare']->id]);

    asFleet($this, $fx['owner'], 'GET', "buses?free_for_trip={$trip->id}")->assertUnprocessable();
    asFleet($this, $fx['other'], 'GET', "buses?free_for_trip={$trip->id}&date={$date}")->assertUnprocessable();
});

test('papers warn 30 days before they end', function () {
    $fx     = fleetFixture();
    $driver = CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Ravi', 'role' => 'Driver', 'bus_id' => $fx['bus']->id]);
    $staff  = CrewMember::create(['operator_id' => $fx['mine']->id, 'name' => 'Suresh', 'role' => 'Cleaner']);
    $in     = fn (int $days) => today()->addDays($days)->toDateString();
    $add    = fn (array $data) => asFleet($this, $fx['owner'], 'POST', 'documents', $data);

    $id = $add(['bus_id' => $fx['bus']->id, 'type' => 'Insurance', 'number' => 'P-1', 'expires_on' => $in(31)])->assertCreated()
        ->assertJsonPath('data.state', 'valid')->assertJsonPath('data.days_left', 31)->assertJsonPath('data.owner', 'KL07AB1234')->json('data.id');
    $add(['bus_id' => $fx['bus']->id, 'type' => 'Insurance', 'expires_on' => $in(5)])->assertStatus(422)->assertJsonValidationErrors(['type']);
    $add(['crew_member_id' => $driver->id, 'type' => 'Licence', 'expires_on' => $in(0)])->assertCreated()->assertJsonPath('data.state', 'ending');

    $add(['bus_id' => $fx['bus']->id, 'type' => 'Licence', 'expires_on' => $in(5)])->assertStatus(422);
    $add(['crew_member_id' => $driver->id, 'type' => 'Permit', 'expires_on' => $in(5)])->assertStatus(422);
    $add(['crew_member_id' => $staff->id, 'type' => 'Licence', 'expires_on' => $in(5)])->assertStatus(422)->assertJsonValidationErrors(['crew_member_id']);
    $add(['bus_id' => $fx['foreign']->id, 'type' => 'Permit', 'expires_on' => $in(5)])->assertStatus(422)->assertJsonValidationErrors(['bus_id']);
    $add(['type' => 'Permit', 'expires_on' => $in(5)])->assertStatus(422);
    $add(['bus_id' => $fx['bus']->id, 'crew_member_id' => $driver->id, 'type' => 'Permit', 'expires_on' => $in(5)])->assertStatus(422);

    $topics = fn () => collect(asFleet($this, $fx['owner'], 'GET', 'dashboard')->json('data.attention'))->keyBy('type');
    expect($topics()->get('papers_ending'))->toMatchArray(['count' => 1, 'name' => 'Ravi licence'])->and($topics()->get('papers_expired'))->toBeNull();

    asFleet($this, $fx['owner'], 'PUT', "documents/{$id}", ['number' => 'P-2', 'expires_on' => $in(-1)])->assertOk()->assertJsonPath('data.state', 'expired');
    expect($topics()->get('papers_expired'))->toMatchArray(['count' => 1, 'name' => 'KL07AB1234 insurance']);
    asFleet($this, $fx['owner'], 'GET', 'documents')->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $id);

    foreach ([['PUT', ['expires_on' => $in(9)]], ['DELETE', []]] as [$method, $body]) {
        asFleet($this, $fx['other'], $method, "documents/{$id}", $body)->assertNotFound();
    }
    asFleet($this, $fx['other'], 'GET', 'documents')->assertJsonCount(0, 'data');

    // papers of a removed bus are hidden, and a removed paper can be added again
    asFleet($this, $fx['owner'], 'DELETE', "documents/{$id}")->assertOk();
    $add(['bus_id' => $fx['bus']->id, 'type' => 'Insurance', 'expires_on' => $in(-3)])->assertCreated();
    asFleet($this, $fx['owner'], 'DELETE', "buses/{$fx['bus']->id}")->assertOk();
    asFleet($this, $fx['owner'], 'GET', 'documents')->assertJsonCount(1, 'data');
    expect($topics()->get('papers_expired'))->toBeNull();
});

test('money adds up per month and per bus', function () {
    $this->travelTo(now()->setDate(2026, 6, 20));
    $fx   = fleetFixture();
    $add  = fn (array $body) => asFleet($this, $fx['owner'], 'POST', 'entries', $body);
    $item = fn (string $category, $amount) => ['category' => $category, 'amount' => $amount];

    $add(['bus_id' => $fx['bus']->id, 'date' => '2026-06-20', 'note' => 'Good day', 'items' => [$item('Collection', 5000.10), $item('Diesel', 2000.20), $item('Wages', 900)]])
        ->assertCreated()->assertJsonCount(3, 'data')->assertJsonPath('data.1.type', 'expense');
    $add(['bus_id' => null, 'date' => '2026-06-01', 'items' => [$item('Other', 100)]])->assertCreated();
    $add(['bus_id' => $fx['spare']->id, 'date' => '2026-05-31', 'items' => [$item('Collection', 700)]])->assertCreated();

    // all or none, and only sensible values
    $add(['bus_id' => $fx['bus']->id, 'date' => '2026-06-20', 'items' => [$item('Collection', 10), $item('Diesel', -5)]])->assertStatus(422);
    $add(['bus_id' => $fx['bus']->id, 'date' => '2026-06-20', 'items' => []])->assertStatus(422);
    $add(['bus_id' => $fx['bus']->id, 'date' => '2026-06-21', 'items' => [$item('Collection', 10)]])->assertStatus(422)->assertJsonValidationErrors(['date']);
    $add(['bus_id' => $fx['bus']->id, 'date' => '2026-06-20', 'items' => [$item('Service', 10)]])->assertStatus(422);
    $add(['bus_id' => $fx['foreign']->id, 'date' => '2026-06-20', 'items' => [$item('Collection', 10)]])->assertStatus(422)->assertJsonValidationErrors(['bus_id']);
    $add(['date' => '2026-06-20', 'items' => [$item('Collection', 10)]])->assertStatus(422); // no bus must be said

    $june = asFleet($this, $fx['owner'], 'GET', 'money')->assertOk()->assertJsonCount(4, 'data.entries');
    expect($june->json('data'))->toMatchArray(['month' => '2026-06', 'income' => 5000.1, 'expense' => 3000.2, 'profit' => 1999.9])
        ->and($june->json('data.buses.0'))->toMatchArray(['expense' => 2900.2, 'profit' => 2099.9])
        ->and($june->json('data.buses.0.bus.id'))->toBe($fx['bus']->id)
        ->and($june->json('data.buses.1.bus'))->toBeNull();
    asFleet($this, $fx['owner'], 'GET', 'money?month=2026-05')->assertJsonPath('data.income', 700)->assertJsonCount(1, 'data.entries');
    asFleet($this, $fx['owner'], 'GET', 'money?month=junk')->assertStatus(422);
    asFleet($this, $fx['other'], 'GET', 'money')->assertJsonPath('data.income', 0)->assertJsonCount(0, 'data.entries');
    asFleet($this, $fx['owner'], 'GET', 'dashboard')->assertJsonPath('data.collection', 5000.1)
        ->assertJsonPath('data.month', ['income' => 5000.1, 'expense' => 3000.2, 'profit' => 1999.9]);
    asFleet($this, $fx['other'], 'GET', 'dashboard')->assertJsonPath('data.month.income', 0);

    $diesel = $june->json('data.entries.1.id');
    $body   = ['bus_id' => $fx['bus']->id, 'date' => '2026-06-19', 'category' => 'Collection', 'amount' => 50];
    asFleet($this, $fx['other'], 'PUT', "entries/{$diesel}", $body)->assertNotFound();
    asFleet($this, $fx['other'], 'DELETE', "entries/{$diesel}")->assertNotFound();
    asFleet($this, $fx['owner'], 'PUT', "entries/{$diesel}", ['bus_id' => $fx['foreign']->id] + $body)->assertStatus(422);
    asFleet($this, $fx['owner'], 'PUT', "entries/{$diesel}", $body)->assertOk()->assertJsonPath('data.type', 'income')->assertJsonPath('data.date', '2026-06-19');

    // removing the bus keeps its money, and an old entry can still be corrected
    asFleet($this, $fx['owner'], 'DELETE', "buses/{$fx['bus']->id}")->assertOk();
    asFleet($this, $fx['owner'], 'GET', 'money')->assertJsonPath('data.income', 5050.1)->assertJsonPath('data.buses.0.bus.bus_number', 'KL07AB1234');
    asFleet($this, $fx['owner'], 'PUT', "entries/{$diesel}", ['amount' => 60] + $body)->assertOk();
    asFleet($this, $fx['owner'], 'DELETE', "entries/{$diesel}")->assertOk();
    asFleet($this, $fx['owner'], 'GET', 'money')->assertJsonPath('data.income', 5000.1);
});

test('the cost of a service is one expense in money', function () {
    $fx   = fleetFixture();
    $day  = today()->toDateString();
    $body = ['bus_id' => $fx['bus']->id, 'date' => $day, 'work' => 'Oil change', 'cost' => 3500, 'next_due_on' => today()->addDays(8)->toDateString()];
    $call = fn (string $method, string $path, array $data = []) => asFleet($this, $fx['owner'], $method, $path, $data);
    $money = fn () => $call('GET', "money?month=" . substr($day, 0, 7))->json('data');

    $id = $call('POST', 'services', $body)->assertCreated()->assertJsonPath('data.bus.bus_number', 'KL07AB1234')->json('data.id');
    $call('POST', 'services', ['bus_id' => $fx['foreign']->id] + $body)->assertStatus(422);
    $call('POST', 'services', ['next_due_on' => $day] + $body)->assertStatus(422);
    $call('POST', 'services', ['date' => today()->addDay()->toDateString()] + $body)->assertStatus(422);

    expect($money())->toMatchArray(['expense' => 3500])->and($money()['entries'][0])->toMatchArray(['category' => 'Service', 'note' => 'Oil change', 'from_service' => true]);
    $entry = $money()['entries'][0]['id'];
    $call('DELETE', "entries/{$entry}")->assertStatus(422);
    $call('PUT', "entries/{$entry}", ['bus_id' => $fx['bus']->id, 'date' => $day, 'category' => 'Other', 'amount' => 1])->assertStatus(422);

    $call('PUT', "services/{$id}", ['cost' => 4000] + $body)->assertOk()->assertJsonPath('data.cost', 4000);
    expect($money()['entries'])->toHaveCount(1)->and($money()['expense'])->toBe(4000);
    $call('PUT', "services/{$id}", ['cost' => 0] + $body)->assertOk();
    expect($money()['entries'])->toBe([]);
    $call('PUT', "services/{$id}", $body)->assertOk();
    expect($money()['entries'])->toHaveCount(1);

    asFleet($this, $fx['other'], 'PUT', "services/{$id}", $body)->assertNotFound();
    asFleet($this, $fx['other'], 'DELETE', "services/{$id}")->assertNotFound();
    asFleet($this, $fx['other'], 'GET', 'services')->assertJsonCount(0, 'data');

    // due from 7 days before; a later service without a next date keeps it, one with a next date replaces it
    $due = fn () => collect($call('GET', 'dashboard')->json('data.attention'))->firstWhere('type', 'service_due');
    expect($due())->toBeNull();
    $this->travel(1)->days();
    expect($due())->toMatchArray(['count' => 1, 'name' => 'KL07AB1234']);
    $today = today()->toDateString();
    $call('POST', 'services', ['bus_id' => $fx['bus']->id, 'date' => $today, 'work' => 'Puncture'])->assertCreated()->assertJsonPath('data.cost', 0);
    expect($due())->not->toBeNull();
    $call('POST', 'services', ['date' => $today, 'next_due_on' => today()->addDays(90)->toDateString()] + $body)->assertCreated();
    expect($due())->toBeNull();

    $call('GET', "services?bus_id={$fx['spare']->id}")->assertJsonCount(0, 'data');
    $call('GET', 'services')->assertJsonCount(3, 'data')->assertJsonPath('data.2.id', $id);
    $call('DELETE', "services/{$id}")->assertOk();
    $call('GET', 'services')->assertJsonCount(2, 'data');
});

test('the bus page brings everything of one bus', function () {
    $fx = fleetFixture();
    fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00');
    fleetTrip($fx['spare'], $fx['route'], '12:00', '13:00');
    foreach ([$fx['bus'], $fx['spare']] as $bus) {
        asFleet($this, $fx['owner'], 'POST', 'documents', ['bus_id' => $bus->id, 'type' => 'Permit', 'expires_on' => '2030-01-01'])->assertCreated();
        asFleet($this, $fx['owner'], 'POST', 'services', ['bus_id' => $bus->id, 'date' => today()->toDateString(), 'work' => 'Wash', 'cost' => 100])->assertCreated();
        asFleet($this, $fx['owner'], 'POST', 'entries', ['bus_id' => $bus->id, 'date' => today()->toDateString(), 'items' => [['category' => 'Collection', 'amount' => 350]]])->assertCreated();
    }

    asFleet($this, $fx['owner'], 'GET', "buses/{$fx['bus']->id}")->assertOk()
        ->assertJsonPath('data.bus.bus_number', 'KL07AB1234')->assertJsonCount(1, 'data.trips')->assertJsonCount(1, 'data.documents')->assertJsonCount(1, 'data.services')
        ->assertJsonPath('data.month', ['income' => 350, 'expense' => 100, 'profit' => 250]);
    asFleet($this, $fx['other'], 'GET', "buses/{$fx['bus']->id}")->assertNotFound();
});

test('yesterday\'s missing collection is mentioned once money is in use', function () {
    $fx = fleetFixture();
    fleetTrip($fx['bus'], $fx['route'], '10:00', '11:00');
    fleetTrip($fx['spare'], $fx['route'], '12:00', '13:00');
    $add  = fn (Bus $bus, int $daysAgo) => asFleet($this, $fx['owner'], 'POST', 'entries', ['bus_id' => $bus->id, 'date' => today()->subDays($daysAgo)->toDateString(), 'items' => [['category' => 'Collection', 'amount' => 10]]])->assertCreated();
    $item = fn () => collect(asFleet($this, $fx['owner'], 'GET', 'dashboard')->json('data.attention'))->firstWhere('type', 'collection_missing');

    $add($fx['bus'], 0);
    expect($item())->toBeNull();
    $add($fx['bus'], 1);
    expect($item())->toMatchArray(['count' => 1, 'name' => 'KL07AB5678']);
    $add($fx['spare'], 1);
    expect($item())->toBeNull();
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
