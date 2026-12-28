<?php

use App\Models\Bus;
use App\Models\City;
use App\Models\Depot;
use App\Models\DepotSchedule;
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
use App\Services\BusService;
use App\Services\DepotService;
use App\Services\OperatorService;
use App\Services\TripDayService;
use App\Services\TripService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

// 2026-12-28 is a Monday.
beforeEach(fn () => $this->travelTo(now()->setDate(2026, 12, 28)->setTime(9, 0)));

const ALL_DAYS = [1, 1, 1, 1, 1, 1, 1];

function person(string $phone): User
{
    return User::create(['name' => 'Asha', 'phone' => $phone, 'pin' => Hash::make('1234'), 'is_active' => true]);
}

/** Palakkad - Mannarkkad - Kozhikode (100 km), depots at Mannarkkad and Palakkad, one private operator. */
function depotFixture(): array
{
    $ksrtc    = Operator::create(['name' => 'KSRTC', 'type' => 'Government']);
    $private  = Operator::create(['name' => 'Swift Travels']);
    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    [$pkd, $mkd, $kkd] = array_map(fn ($n) => Station::forceCreate(['city_id' => $city->id, 'name' => $n, 'is_active' => true]), ['Palakkad', 'Mannarkkad', 'Kozhikode']);

    $route = function (array $stops) {
        $r = TransitRoute::create(['origin_id' => $stops[0][0]->id, 'destination_id' => end($stops)[0]->id, 'path_signature' => 'VIA_' . count($stops), 'distance' => end($stops)[1]]);
        foreach ($stops as $i => [$s, $km]) {
            RouteNode::create(['route_id' => $r->id, 'station_id' => $s->id, 'stop_sequence' => $i + 1, 'distance_from_origin' => $km]);
        }

        return $r;
    };
    $depot = fn ($name, $station) => Depot::create(['operator_id' => $ksrtc->id, 'station_id' => $station->id, 'name' => $name]);
    $mine  = $depot('Mannarkkad', $mkd);
    $other = $depot('Palakkad', $pkd);
    $staff = fn (Depot $d, $phone) => tap(person($phone), fn ($u) => $u->forceFill(['depot_id' => $d->id])->save());
    $bus   = fn ($o, $n) => Bus::create(['operator_id' => $o->id, 'bus_name' => $o->name, 'bus_number' => $n, 'bus_number_code' => $n, 'total_seats' => 40]);

    return [
        'ksrtc' => $ksrtc, 'private' => $private, 'mine' => $mine, 'other' => $other,
        'asha' => $staff($mine, '9876500011'), 'biju' => $staff($other, '9876500012'),
        'through' => $route([[$pkd, 0], [$mkd, 40], [$kkd, 100]]), 'away' => $route([[$pkd, 0], [$kkd, 90]]),
        'bus' => $bus($ksrtc, 'KL15A1234'), 'privateBus' => $bus($private, 'KL51A0001'), 'station' => $mkd, 'city' => $city,
    ];
}

function asDepot($test, User $user, string $method, string $path, array $data = [])
{
    app('auth')->forgetGuards();

    return $test->withToken($user->createToken('fleet_app', ['fleet'])->plainTextToken)->json($method, "/api/v1/fleet/{$path}", $data);
}

/** @param array<array{0: string, 1: string, 2?: int, 3?: TransitRoute}> $trips from, to, id, route */
function scheduleForm(array $fx, array $over = [], array $trips = [['10:00', '12:00']]): array
{
    return array_merge([
        'service_type' => 'Fast Passenger', 'plan' => 'week', 'days_of_week' => ALL_DAYS,
        'trips' => array_map(fn ($t) => ['id' => $t[2] ?? null, 'route_id' => ($t[3] ?? $fx['through'])->id, 'departure_time' => $t[0], 'arrival_time' => $t[1]], $trips),
    ], $over);
}

function depotTrip(Depot $depot, TransitRoute $route, string $from, string $to, array $over = []): Trip
{
    return Trip::create(array_merge(['depot_id' => $depot->id, 'route_id' => $route->id, 'service_type' => 'Ordinary', 'departure_time' => "{$from}:00", 'arrival_time' => "{$to}:00", 'days_of_week' => ALL_DAYS, 'status' => 'Active'], $over));
}

function addSchedule($test, User $user, array $form): array
{
    return asDepot($test, $user, 'POST', 'depot/schedules', $form)->assertCreated()->json('data');
}

test('depot staff sign in with their depot and only depot endpoints open', function () {
    $fx = depotFixture();
    $this->postJson('/api/v1/fleet/login', ['phone' => '9876500011', 'pin' => '1234'])->assertOk()
        ->assertJsonPath('data.depot.name', 'Mannarkkad')->assertJsonPath('data.depot.station.name', 'Mannarkkad')->assertJsonPath('data.operator.name', 'KSRTC');

    foreach (['dashboard', 'day', 'buses', "buses/{$fx['bus']->id}", 'crew', 'trips', 'substitutions', 'documents', 'services', 'money'] as $path) {
        asDepot($this, $fx['asha'], 'GET', $path)->assertForbidden();
    }
    asDepot($this, $fx['asha'], 'POST', 'buses', ['bus_number' => 'KL01A1111'])->assertForbidden();
    asDepot($this, $fx['asha'], 'GET', 'depot/day')->assertOk();

    // an owner, someone not linked, a passenger token, a switched-off depot
    $owner = tap(person('9876500013'), fn ($u) => $u->forceFill(['operator_id' => $fx['private']->id])->save());
    asDepot($this, $owner, 'GET', 'depot/day')->assertForbidden();
    asDepot($this, person('9876500014'), 'GET', 'depot/schedules')->assertForbidden();
    app('auth')->forgetGuards();
    $this->withToken($fx['asha']->createToken('user_app', ['user'])->plainTextToken)->getJson('/api/v1/fleet/depot/day')->assertForbidden();
    $fx['mine']->update(['is_active' => false]);
    asDepot($this, $fx['asha'], 'GET', 'depot/day')->assertForbidden();
    asDepot($this, $fx['asha'], 'GET', 'me')->assertOk()->assertJsonPath('data.depot', null)->assertJsonPath('data.operator', null);
});

test('the day lists government trips passing the station and every trip of the depot', function () {
    $fx    = depotFixture();
    $own   = depotTrip($fx['mine'], $fx['through'], '10:00', '12:00');
    $far   = depotTrip($fx['mine'], $fx['away'], '11:30', '13:00');                       // own, does not pass
    $theirs = depotTrip($fx['other'], $fx['through'], '10:05', '11:45');                  // passes
    depotTrip($fx['other'], $fx['away'], '10:00', '12:00');                               // does not pass
    $fixed = Trip::create(['bus_id' => $fx['bus']->id, 'route_id' => $fx['through']->id, 'departure_time' => '09:30:00', 'arrival_time' => '11:10:00', 'days_of_week' => ALL_DAYS, 'status' => 'Active']);
    Trip::create(['bus_id' => $fx['privateBus']->id, 'route_id' => $fx['through']->id, 'departure_time' => '09:30:00', 'arrival_time' => '11:10:00', 'days_of_week' => ALL_DAYS, 'status' => 'Active']);

    $rows = collect(asDepot($this, $fx['asha'], 'GET', 'depot/day')->assertOk()->json('data.trips'));
    // by time at Mannarkkad: 09:30 + 40% of 100 min = 10:10, 10:45, 10:48, then its own departure
    expect($rows->pluck('id')->all())->toBe([$fixed->id, $theirs->id, $own->id, $far->id])
        ->and($rows->pluck('station_time')->all())->toBe(['10:10:00', '10:45:00', '10:48:00', null])
        ->and($rows->pluck('can_edit')->all())->toBe([false, false, true, true])
        ->and($rows[1]['depot']['name'])->toBe('Palakkad')->and($rows[1]['bus'])->toBeNull()
        ->and($rows[0]['bus']['bus_number'])->toBe('KL15A1234');

    // a stop inside the station counts too
    $platform = Station::forceCreate(['city_id' => $fx['city']->id, 'parent_id' => $fx['station']->id, 'name' => 'Platform 2', 'is_active' => true]);
    RouteNode::where('station_id', $fx['station']->id)->update(['station_id' => $platform->id]);
    asDepot($this, $fx['asha'], 'GET', 'depot/day')->assertJsonCount(4, 'data.trips');
});

test('weekly, seasonal and picked-date trips run on the right dates', function () {
    $fx   = depotFixture();
    $on   = fn (string $date) => collect(asDepot($this, $fx['asha'], 'GET', "depot/day?date={$date}")->assertOk()->json('data.trips'))->pluck('departure_time')->map(fn ($t) => substr($t, 0, 5))->all();
    $add  = fn (array $over, string $from = '10:00') => asDepot($this, $fx['asha'], 'POST', 'depot/schedules', scheduleForm($fx, $over, [[$from, '12:00']]));

    $add(['days_of_week' => [0, 1, 1, 1, 1, 1, 0], 'off_dates' => ['2026-12-30']])->assertCreated()->assertJsonPath('data.plan', 'week')->assertJsonPath('data.off_dates', ['2026-12-30']);
    $add(['plan' => 'season', 'season' => 'Sabarimala', 'starts_on' => '2026-12-29', 'ends_on' => '2027-01-02'], '10:10')->assertCreated()->assertJsonPath('data.plan', 'season');
    $add(['plan' => 'dates', 'dates' => ['2027-01-03', '2026-12-31']], '10:20')->assertCreated()
        ->assertJsonPath('data.plan', 'dates')->assertJsonPath('data.starts_on', null)->assertJsonPath('data.dates', ['2026-12-31', '2027-01-03']);

    expect($on('2026-12-28'))->toBe(['10:00'])                    // Monday, before the season
        ->and($on('2026-12-29'))->toBe(['10:00', '10:10'])        // first day of the season
        ->and($on('2026-12-30'))->toBe(['10:10'])                 // day off
        ->and($on('2026-12-31'))->toBe(['10:00', '10:10', '10:20'])
        ->and($on('2027-01-01'))->toBe(['10:00', '10:10'])        // between two picked dates
        ->and($on('2027-01-02'))->toBe(['10:10'])                 // Saturday, last day of the season
        ->and($on('2027-01-03'))->toBe(['10:20']);

    // timetable filters and search
    $list = fn (string $q) => asDepot($this, $fx['asha'], 'GET', "depot/schedules?{$q}")->assertOk()->json('pagination.total');
    expect([$list(''), $list('plan=week'), $list('plan=season'), $list('plan=dates'), $list('search=sabari'), $list('search=kozhi'), $list('search=nothing')])->toBe([3, 1, 1, 1, 1, 3, 0]);
    asDepot($this, $fx['asha'], 'GET', 'depot/schedules?plan=junk')->assertStatus(422);
});

test('the schedule form refuses plans that never run and copies of a trip', function () {
    $fx  = depotFixture();
    $bad = fn (array $over, string $field, array $trips = [['10:00', '12:00']]) => asDepot($this, $fx['asha'], 'POST', 'depot/schedules', scheduleForm($fx, $over, $trips))->assertStatus(422)->assertJsonValidationErrors([$field]);

    $bad(['days_of_week' => [0, 0, 0, 0, 0, 0, 0]], 'days_of_week');
    $bad(['service_type' => 'Rocket'], 'service_type');
    $bad(['trips' => []], 'trips');
    $bad([], 'trips.0.arrival_time', [['10:00', '09:00']]);
    $bad([], 'trips', [['10:00', '12:00'], ['11:50', '13:00']]);          // the bus is still on the road
    $bad(['trips' => [['route_id' => 999, 'departure_time' => '10:00', 'arrival_time' => '11:00']]], 'trips.0.route_id');
    $bad(['bus_id' => $fx['privateBus']->id], 'bus_id');
    $bad(['plan' => 'season', 'starts_on' => '2026-12-28', 'ends_on' => '2026-12-31'], 'season');
    $bad(['plan' => 'season', 'season' => 'X', 'starts_on' => '2026-12-31', 'ends_on' => '2026-12-29'], 'ends_on');
    $bad(['plan' => 'season', 'season' => 'X', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-20'], 'ends_on');
    $bad(['plan' => 'season', 'season' => 'X', 'starts_on' => '2026-12-28', 'ends_on' => '2026-12-29', 'days_of_week' => [1, 0, 0, 0, 0, 0, 0]], 'days_of_week');
    $bad(['plan' => 'dates', 'dates' => []], 'dates');
    $bad(['plan' => 'dates', 'dates' => ['2026-12-01']], 'dates');
    expect(DepotSchedule::count())->toBe(0)->and(Trip::count())->toBe(0); // nothing half saved

    $weekdays = ['days_of_week' => [0, 1, 1, 1, 1, 1, 0]];
    $first    = addSchedule($this, $fx['asha'], scheduleForm($fx, $weekdays));
    $bad([], 'trips');                                                    // the same trip on shared weekdays
    addSchedule($this, $fx['asha'], scheduleForm($fx, ['days_of_week' => [1, 0, 0, 0, 0, 0, 0]])); // Sundays only
    $bad(['plan' => 'dates', 'dates' => ['2026-12-29']], 'trips');        // a Tuesday
    $bad(['name' => $first['name']], 'name', [['15:00', '16:00']]);

    // edit: not its own copy; changing the plan clears the old one
    $edit = fn (array $over) => asDepot($this, $fx['asha'], 'PUT', "depot/schedules/{$first['id']}", scheduleForm($fx, $over, [['10:00', '12:00', $first['trips'][0]['id']]]))->assertOk();
    $edit(['plan' => 'dates', 'dates' => ['2026-12-29']])->assertJsonPath('data.days_of_week', [0, 0, 0, 0, 0, 0, 0]);
    expect(Trip::with('specialDates')->find($first['trips'][0]['id'])->plan())->toBe('dates');
    $edit($weekdays + ['status' => 'Cancelled'])->assertJsonPath('data.plan', 'week')->assertJsonPath('data.dates', [])->assertJsonPath('data.status', 'Cancelled');
    expect(Trip::with('specialDates')->find($first['trips'][0]['id']))->plan()->toBe('week')->status->toBe('Cancelled');
    asDepot($this, $fx['asha'], 'GET', 'depot/day')->assertJsonCount(0, 'data.trips'); // stopped
});

test('ten trips up and down are drafted, saved and edited together', function () {
    $fx    = depotFixture();
    $draft = fn (array $q) => asDepot($this, $fx['asha'], 'GET', 'depot/schedules/draft?' . http_build_query($q + ['route_id' => $fx['through']->id, 'first' => '06:00', 'length' => 60, 'wait' => 10, 'count' => 10]));

    $draft([])->assertStatus(422)->assertJsonValidationErrors(['route_id']); // no route back yet
    $draft(['count' => 1])->assertOk()->assertJsonCount(1, 'data');
    $back = TransitRoute::create(['origin_id' => $fx['through']->destination_id, 'destination_id' => $fx['through']->origin_id, 'path_signature' => 'BACK', 'distance' => 100]);
    $rows = $draft([])->assertOk()->json('data');
    expect($rows)->toHaveCount(10)
        ->and($rows[0])->toMatchArray(['route_id' => $fx['through']->id, 'origin' => 'Palakkad', 'destination' => 'Kozhikode', 'departure_time' => '06:00', 'arrival_time' => '07:00'])
        ->and($rows[9])->toMatchArray(['route_id' => $back->id, 'origin' => 'Kozhikode', 'departure_time' => '16:30', 'arrival_time' => '17:30']);
    $draft(['count' => 40])->assertStatus(422)->assertJsonValidationErrors(['count']); // past midnight

    $made = addSchedule($this, $fx['asha'], ['trips' => array_reverse($rows)] + scheduleForm($fx));
    expect($made['name'])->toBe('Palakkad – Kozhikode')->and($made['trips'])->toHaveCount(10)->and($made['trips'][0]['departure_time'])->toBe('06:00');
    expect(Trip::where('schedule_id', $made['id'])->where('depot_id', $fx['mine']->id)->where('service_type', 'Fast Passenger')->count())->toBe(10);

    // move every trip 70 minutes (each takes the time of the next), drop the last, add one, set a usual bus
    $later = collect($made['trips'])->take(9)->map(fn ($t, $i) => ['departure_time' => $rows[$i + 1]['departure_time'], 'arrival_time' => $rows[$i + 1]['arrival_time']] + $t);
    $trips = $later->push(['route_id' => $back->id, 'departure_time' => '18:00', 'arrival_time' => '19:00'])->all();
    $saved = asDepot($this, $fx['asha'], 'PUT', "depot/schedules/{$made['id']}", ['trips' => $trips, 'bus_id' => $fx['bus']->id, 'name' => 'PKD 1'] + scheduleForm($fx))->assertOk()->json('data');
    expect($saved['name'])->toBe('PKD 1')->and($saved['bus']['bus_number'])->toBe('KL15A1234')->and($saved['trips'])->toHaveCount(10)
        ->and($saved['trips'][0])->toMatchArray(['id' => $made['trips'][0]['id'], 'departure_time' => '07:10'])
        ->and(Trip::where('bus_id', $fx['bus']->id)->count())->toBe(10)->and(Trip::onlyTrashed()->count())->toBe(1);

    // someone else's schedule, a trip of another schedule, one trip by itself
    asDepot($this, $fx['biju'], 'PUT', "depot/schedules/{$made['id']}", scheduleForm($fx))->assertNotFound();
    asDepot($this, $fx['biju'], 'DELETE', "depot/schedules/{$made['id']}")->assertNotFound();
    asDepot($this, $fx['biju'], 'POST', 'depot/schedules', scheduleForm($fx, [], [['20:00', '21:00', $saved['trips'][0]['id']]]))->assertStatus(422);
    expect(fn () => app(TripService::class)->update($saved['trips'][0]['id'], ['departure_time' => '05:00']))->toThrow(ValidationException::class);
    expect(fn () => app(TripService::class)->delete($saved['trips'][0]['id']))->toThrow(ValidationException::class);
    expect(fn () => app(BusService::class)->delete($fx['bus']->id))->toThrow(ValidationException::class);

    asDepot($this, $fx['asha'], 'DELETE', "depot/schedules/{$made['id']}")->assertOk();
    expect(Trip::count())->toBe(0)->and(DepotSchedule::count())->toBe(0);
});

test('late, cancelled and undo work for own trips only', function () {
    $fx     = depotFixture();
    $own    = depotTrip($fx['mine'], $fx['through'], '10:00', '12:00');
    $theirs = depotTrip($fx['other'], $fx['through'], '10:05', '11:45');
    $late   = ['date' => '2026-12-28', 'status' => 'Late', 'delay_minutes' => 10];

    asDepot($this, $fx['asha'], 'PUT', "depot/trips/{$own->id}/day-status", $late)->assertOk();
    asDepot($this, $fx['biju'], 'PUT', "depot/trips/{$theirs->id}/day-status", ['date' => '2026-12-28', 'status' => 'Cancelled', 'reason' => 'Breakdown'])->assertOk();

    $rows = collect(asDepot($this, $fx['asha'], 'GET', 'depot/day')->json('data.trips'))->keyBy('id');
    expect($rows[$own->id])->toMatchArray(['status' => 'Late', 'delay_minutes' => 10, 'changed_by' => 'Asha'])
        ->and($rows[$theirs->id])->toMatchArray(['status' => 'Cancelled', 'reason' => null, 'changed_by' => null]); // the reason stays in its depot

    foreach ([['PUT', 'day-status', $late], ['DELETE', 'day-status', []]] as [$method, $path, $body]) {
        asDepot($this, $fx['asha'], $method, "depot/trips/{$theirs->id}/{$path}", $body)->assertNotFound();
    }

    asDepot($this, $fx['asha'], 'DELETE', "depot/trips/{$own->id}/day-status?date=2026-12-28")->assertOk();
    asDepot($this, $fx['asha'], 'PUT', "depot/trips/{$own->id}/day-status", ['status' => 'Cancelled'] + $late)->assertOk();
    asDepot($this, $fx['asha'], 'DELETE', "depot/trips/{$own->id}/day-status")->assertOk(); // a cancelled trip without a bus comes back

    $over = depotTrip($fx['mine'], $fx['through'], '07:00', '08:00');
    asDepot($this, $fx['asha'], 'PUT', "depot/trips/{$over->id}/day-status", $late)->assertStatus(422);
});

test('one bus covers a schedule for the day, and can change from a trip on', function () {
    $fx    = depotFixture(); // 09:00 now
    $times = [['06:00', '08:00'], ['08:30', '10:30'], ['11:00', '12:00'], ['13:00', '14:00'], ['15:00', '16:00']];
    $mine  = addSchedule($this, $fx['asha'], scheduleForm($fx, [], $times));
    $clash = addSchedule($this, $fx['biju'], scheduleForm($fx, [], [['11:30', '12:30']]));
    $ids   = array_column($mine['trips'], 'id');
    $set   = fn (User $u, array $s, array $bus) => asDepot($this, $u, 'PUT', "depot/schedules/{$s['id']}/bus", $bus + ['date' => '2026-12-28']);
    $buses = fn (string $date = '2026-12-28') => collect(asDepot($this, $fx['asha'], 'GET', "depot/day?date={$date}")->json('data.trips'))->where('schedule_id', $mine['id'])->map(fn ($t) => $t['bus']['bus_number'] ?? null)->values()->all();
    $a     = 'KL15A1234';

    asDepot($this, $fx['asha'], 'GET', 'depot/buses?search=kl15')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $fx['bus']->id);
    asDepot($this, $fx['asha'], 'GET', 'depot/buses')->assertJsonCount(1, 'data'); // never private buses

    $set($fx['asha'], $mine, ['bus_id' => $fx['bus']->id])->assertOk()->assertJsonPath('data.trips', 4)->assertJsonPath('message', 'Bus saved for 4 trips');
    expect($buses())->toBe([null, $a, $a, $a, $a])->and($buses('2026-12-29'))->toBe([null, null, null, null, null]); // the first is over
    $set($fx['biju'], $clash, ['bus_id' => $fx['bus']->id])->assertStatus(422)->assertJsonValidationErrors(['substitute_bus_id']);
    $set($fx['biju'], $mine, ['bus_id' => $fx['bus']->id])->assertNotFound();

    // breakdown: from the 13:00 trip on, with a typed number
    $set($fx['asha'], $mine, ['bus_number' => 'kl 51 a 0001'])->assertStatus(422)->assertJsonValidationErrors(['bus_number']); // private
    $set($fx['asha'], $mine, ['bus_number' => 'KL 15 B 4321', 'from_trip_id' => $clash['trips'][0]['id']])->assertStatus(422);
    expect($buses())->toBe([null, $a, $a, $a, $a]); // a refused change keeps the earlier bus
    $set($fx['asha'], $mine, ['bus_number' => 'kl 15 b 4321', 'from_trip_id' => $ids[3]])->assertOk()->assertJsonPath('data.trips', 2);
    $b = 'KL 15 B 4321';
    expect($buses())->toBe([null, $a, $a, $b, $b])->and(Bus::where('bus_number_code', 'KL15B4321')->first()->operator_id)->toBe($fx['ksrtc']->id);
    expect(Bus::where('bus_number_code', 'KL15B4321')->first()->depot_id)->toBe($fx['mine']->id); // a typed new bus is a home bus of this depot

    // passengers: the service with its bus number, not "replacement"
    $trip = $this->getJson("/api/v1/trips/{$ids[3]}")->assertOk();
    expect($trip->json('data.bus'))->toMatchArray(['bus_name' => 'KSRTC Fast Passenger', 'bus_number' => $b, 'bus_color' => null])->and($trip->json('data.today'))->toBeNull();

    // the next day offers the bus it had last
    expect(asDepot($this, $fx['asha'], 'GET', 'depot/day?date=2026-12-29')->json('data.schedules'))->toHaveCount(1)->{0}->toMatchArray(['name' => 'Palakkad – Kozhikode', 'usual_bus' => null])->{0}->last_bus->bus_number->toBe($b);

    asDepot($this, $fx['asha'], 'DELETE', "depot/schedules/{$mine['id']}/bus")->assertOk()->assertJsonPath('data.trips', 4);
    asDepot($this, $fx['asha'], 'DELETE', "depot/schedules/{$mine['id']}/bus")->assertNotFound();
    expect($buses())->toBe([null, null, null, null, null]);
    $this->getJson("/api/v1/trips/{$ids[3]}")->assertJsonPath('data.bus.bus_number', '')->assertJsonPath('data.bus.operator.name', 'KSRTC');

    // the whole day cancelled (the trip on the road stays), a cancelled trip gets no bus, undone
    $cancel = "depot/schedules/{$mine['id']}/cancel";
    asDepot($this, $fx['biju'], 'PUT', $cancel)->assertNotFound();
    asDepot($this, $fx['asha'], 'PUT', $cancel, ['date' => '2026-12-28', 'reason' => 'Hartal'])->assertOk()->assertJsonPath('data.trips', 3);
    asDepot($this, $fx['asha'], 'PUT', $cancel)->assertStatus(422);
    $set($fx['asha'], $mine, ['bus_id' => $fx['bus']->id])->assertOk()->assertJsonPath('data.trips', 1);
    asDepot($this, $fx['asha'], 'DELETE', $cancel)->assertOk()->assertJsonPath('data.trips', 3);
    asDepot($this, $fx['asha'], 'DELETE', $cancel)->assertNotFound();

    // removing the schedule frees the bus of the coming days
    $set($fx['asha'], $mine, ['bus_id' => $fx['bus']->id])->assertOk();
    asDepot($this, $fx['asha'], 'DELETE', "depot/schedules/{$mine['id']}")->assertOk();
    expect(TripSubstitution::count())->toBe(0);
});

test('a usual bus runs by itself and can be swapped for a day', function () {
    $fx    = depotFixture();
    $s     = addSchedule($this, $fx['asha'], scheduleForm($fx, ['bus_id' => $fx['bus']->id], [['10:00', '11:00'], ['12:00', '13:00']]));
    $spare = Bus::create(['operator_id' => $fx['ksrtc']->id, 'bus_name' => 'KSRTC', 'bus_number' => 'KL15B1', 'bus_number_code' => 'KL15B1', 'total_seats' => 40]);
    $set   = fn (array $bus) => asDepot($this, $fx['asha'], 'PUT', "depot/schedules/{$s['id']}/bus", $bus + ['date' => '2026-12-28'])->assertOk();
    $buses = fn () => array_column(array_column(asDepot($this, $fx['asha'], 'GET', 'depot/day')->json('data.trips'), 'bus'), 'bus_number');

    expect($buses())->toBe(['KL15A1234', 'KL15A1234']);
    $set(['bus_id' => $spare->id]);
    expect($buses())->toBe(['KL15B1', 'KL15B1']);
    $set(['bus_id' => $fx['bus']->id, 'from_trip_id' => $s['trips'][1]['id']]); // back to the usual one after repair
    expect($buses())->toBe(['KL15B1', 'KL15A1234'])->and(TripSubstitution::count())->toBe(1);
});

test('passengers get the plan: running today, season and coming dates', function () {
    $fx     = depotFixture();
    $season = depotTrip($fx['mine'], $fx['through'], '10:00', '12:00', ['starts_on' => '2026-12-29', 'ends_on' => '2027-01-20', 'season' => 'Sabarimala']);
    $over   = depotTrip($fx['mine'], $fx['through'], '10:30', '12:30', ['starts_on' => '2026-11-15', 'ends_on' => '2026-12-27', 'season' => 'Mandala']);
    $picked = depotTrip($fx['mine'], $fx['away'], '11:00', '13:00', ['days_of_week' => [0, 0, 0, 0, 0, 0, 0], 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-14']);
    $picked->specialDates()->createMany([['date' => '2026-12-20', 'runs' => true], ['date' => '2026-12-28', 'runs' => true], ['date' => '2027-01-14', 'runs' => true]]);

    $rows = collect($this->getJson('/api/v1/trips')->assertOk()->json('data'))->keyBy('id');
    expect($rows->has($over->id))->toBeFalse()
        ->and($rows[$season->id])->toMatchArray(['is_running_today' => 0, 'season' => 'Sabarimala', 'starts_on' => '2026-12-29', 'ends_on' => '2027-01-20', 'only_on' => null])
        ->and($rows[$picked->id])->toMatchArray(['is_running_today' => 1, 'only_on' => ['2026-12-28', '2027-01-14']]);

    // the same for rows of the search queries (they need MySQL, so the row is made by hand)
    $row = (object) ['trip_id' => $picked->id, 'bus_id' => null, 'bus_name' => null, 'depot_operator' => 'KSRTC', 'service_type' => 'Super Fast', 'days_of_week' => '[0,0,0,0,0,0,0]', 'starts_on' => '2026-12-20', 'ends_on' => '2027-01-14'];
    app(TripDayService::class)->apply([$row]);
    expect($row->bus_name)->toBe('KSRTC Super Fast')->and($row->bus_number)->toBe('')->and($row->is_running_today)->toBe(1);

    app('auth')->forgetGuards();
    $today = $this->withToken($fx['asha']->createToken('user_app', ['user'])->plainTextToken)->getJson('/api/v1/trips/today')->assertOk()->json('data');
    expect(collect($today)->pluck('id')->all())->toBe([$picked->id]);
});

test('an admin links staff to a depot, and removing someone signs them out', function () {
    $fx      = depotFixture();
    $depots  = app(DepotService::class);
    $refused = function (callable $fn) {
        expect($fn)->toThrow(ValidationException::class);
    };
    $new = person('9876500020');

    $depots->setStaff($fx['mine'], ['+91 98765 00020', '9876500011']);
    expect($new->fresh()->depot_id)->toBe($fx['mine']->id);
    asDepot($this, $new->fresh(), 'GET', 'depot/day')->assertOk();

    $depots->setStaff($fx['mine'], ['9876500011']);
    expect($new->fresh()->depot_id)->toBeNull()->and($new->tokens()->count())->toBe(0);

    $owner = tap(person('9876500021'), fn ($u) => $u->forceFill(['operator_id' => $fx['private']->id])->save());
    $refused(fn () => $depots->setStaff($fx['mine'], ['9876500011', $owner->phone])); // owns buses
    $refused(fn () => $depots->setStaff($fx['mine'], ['9876500011', '9876500012']));  // other depot
    $refused(fn () => $depots->setStaff($fx['mine'], ['9876500011', '9000000000']));  // no account
    expect($fx['asha']->fresh()->depot_id)->toBe($fx['mine']->id);
    $refused(fn () => app(OperatorService::class)->setOwner($fx['private'], '9876500011')); // depot staff cannot own buses

    $refused(fn () => $depots->create(['operator_id' => $fx['private']->id, 'station_id' => $fx['station']->id, 'name' => 'X'])); // not Government
    $refused(fn () => $depots->create(['operator_id' => $fx['ksrtc']->id, 'station_id' => $fx['station']->id, 'name' => 'mannarkkad'])); // name taken
    $refused(fn () => $depots->delete($fx['mine']->id)); // still has staff
});

test('the admin panel manages depots and their timetables', function () {
    $fx    = depotFixture();
    $admin = Staff::create(['name' => 'Admin', 'email' => 'admin@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);
    $this->actingAs($admin, 'staff');
    $new   = person('9876500030');
    $depot = ['operator_id' => $fx['ksrtc']->id, 'station_id' => $fx['station']->id, 'name' => 'Agali', 'code' => 'AGL', 'staff_phones' => "98765 00030\n"];

    $this->get('/backend/depots/form')->assertOk()->assertSee('KSRTC')->assertDontSee('Swift Travels');
    $this->postJson('/backend/depots', ['staff_phones' => '9000000000'] + $depot)->assertStatus(422)->assertJsonValidationErrors(['staff_phones']);
    expect(Depot::where('name', 'Agali')->exists())->toBeFalse(); // nothing half saved
    $this->postJson('/backend/depots', $depot)->assertOk();
    $agali = Depot::firstWhere('name', 'Agali');
    expect($new->fresh()->depot_id)->toBe($agali->id);
    $this->get("/backend/depots/form/{$agali->id}")->assertOk()->assertSee('9876500030');
    $this->getJson('/backend/depots/datatable?draw=1&start=0&length=10')->assertOk()->assertJsonPath('recordsTotal', 3);
    $this->getJson('/backend/depots/search?q=ag')->assertJsonCount(1);
    $this->patchJson("/backend/depots/toggle-status/{$agali->id}")->assertOk();
    expect($agali->fresh()->is_active)->toBeFalse()->and($new->fresh()->depot_id)->toBe($agali->id); // still linked

    // a schedule with a season
    $mine = $fx['mine']->id;
    $form = ['depot_id' => $mine, 'name' => 'MKD 1', 'bus_id' => null] + scheduleForm($fx, ['plan' => 'season', 'season' => 'Sabarimala', 'starts_on' => '2026-12-29', 'ends_on' => '2027-01-20', 'off_dates' => ['2027-01-01']], [['10:00', '11:00'], ['12:00', '13:00']]);
    $this->get("/backend/schedules/create?depot_id={$mine}")->assertOk()->assertSee('Mannarkkad depot')->assertSee('KL15A1234')->assertDontSee('KL51A0001');
    $this->getJson("/backend/schedules/draft?route_id={$fx['through']->id}&first=06:00&length=60&wait=0&count=1")->assertOk()->assertJsonPath('0.arrival_time', '07:00');
    $this->postJson('/backend/schedules', ['trips' => []] + $form)->assertStatus(422);
    $this->postJson('/backend/schedules', $form)->assertOk()->assertJsonPath('message', 'Schedule added');
    $s = DepotSchedule::firstWhere('name', 'MKD 1');
    $this->get("/backend/schedules?depot_id={$mine}")->assertOk()->assertSee('MKD 1')->assertSee('2 trips')->assertSee('Sabarimala, 29 Dec – 20 Jan, not on 1 Jan')->assertSee('Bus set each day');
    $this->get("/backend/schedules/{$s->id}/edit")->assertOk()->assertSee('2027-01-01')->assertSee('Edit MKD 1');
    $this->getJson('/backend/trips/datatable?draw=1&start=0&length=10')->assertOk()->assertSee('Mannarkkad depot')->assertSee("schedules\\/{$s->id}\\/edit", false);
    $this->putJson("/backend/schedules/{$s->id}", ['bus_id' => $fx['privateBus']->id] + $form)->assertStatus(422)->assertJsonValidationErrors(['bus_id']);
    $this->putJson("/backend/schedules/{$s->id}", ['bus_id' => $fx['bus']->id] + $form)->assertOk();
    expect($s->fresh()->bus_id)->toBe($fx['bus']->id)->and($s->trips()->pluck('bus_id')->unique()->all())->toBe([$fx['bus']->id]);

    // the bus search of "Usual bus"
    $search = fn (string $q) => $this->get("/backend/buses/search?operator_id={$fx['ksrtc']->id}&q=" . urlencode($q))->assertOk();
    $search($fx['bus']->bus_number)->assertJsonCount(2)->assertJsonPath('1.value', $fx['bus']->id);
    $search($fx['privateBus']->bus_number)->assertJsonCount(1);
    $search('kl15a')->assertJsonPath('1.value', $fx['bus']->id); // half typed

    // the bus page only points to the schedule; private buses never see depots
    $trip = $s->trips()->first();
    $this->get("/backend/trips?bus_id={$fx['bus']->id}")->assertOk()->assertSee("schedules/{$s->id}/edit")->assertDontSee('id="moveModal"', false);
    $this->deleteJson("/backend/trips/{$trip->id}")->assertStatus(422);
    $this->get("/backend/trips/form?bus_id={$fx['privateBus']->id}")->assertOk()->assertSee('Delayed')->assertDontSee('depot_id', false);
    $this->get("/backend/trips?bus_id={$fx['privateBus']->id}")->assertOk()->assertDontSee('Move to a depot');

    // removed and restored: one trip brings its schedule back with it
    $this->deleteJson("/backend/schedules/{$s->id}")->assertOk();
    expect($s->fresh()->trashed())->toBeTrue()->and(Trip::count())->toBe(0);
    $this->getJson("/backend/removed/trips?draw=1&start=0&length=10&operator_id={$fx['ksrtc']->id}")->assertOk()->assertSee($fx['bus']->bus_number);
    $this->patchJson("/backend/removed/trips/{$trip->id}/restore")->assertOk();
    expect($s->fresh()->trashed())->toBeFalse()->and($s->trips()->count())->toBe(1);
});

test('the trips a government bus already has move into schedules of a depot', function () {
    $fx    = depotFixture();
    $admin = Staff::create(['name' => 'Admin', 'email' => 'admin@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);
    $this->actingAs($admin, 'staff');
    $old  = fn (string $from, string $to, array $over = []) => Trip::create(array_merge(['bus_id' => $fx['bus']->id, 'route_id' => $fx['through']->id, 'departure_time' => $from, 'arrival_time' => $to, 'days_of_week' => ALL_DAYS, 'status' => 'Active'], $over));
    $ids  = [$old('06:00:00', '08:00:00')->id, $old('09:00:00', '11:00:00')->id];
    $sun  = $old('15:00:00', '16:00:00', ['days_of_week' => [1, 0, 0, 0, 0, 0, 0]])->id;
    $move = ['bus_id' => $fx['bus']->id, 'depot_id' => $fx['mine']->id, 'name' => 'MKD 1', 'service_type' => 'Ordinary'];

    $this->get("/backend/trips?bus_id={$fx['bus']->id}")->assertOk()->assertSee('id="moveModal"', false);
    $this->postJson('/backend/schedules/from-bus', ['bus_id' => $fx['privateBus']->id] + $move)->assertStatus(422);
    $this->postJson('/backend/schedules/from-bus', $move)->assertOk();
    $this->postJson('/backend/schedules/from-bus', $move)->assertStatus(422); // nothing left to move

    [$one, $two] = DepotSchedule::orderBy('id')->get()->all();
    expect($one)->name->toBe('MKD 1')->bus_id->toBe($fx['bus']->id)->and($one->trips->pluck('id')->all())->toBe($ids)
        ->and($two->name)->toBe('MKD 1 2')->and($two->trips->pluck('id')->all())->toBe([$sun])->and($two->days_of_week)->toBe([1, 0, 0, 0, 0, 0, 0]);
    asDepot($this, $fx['asha'], 'GET', 'depot/schedules')->assertOk()->assertJsonPath('pagination.total', 2);
});
