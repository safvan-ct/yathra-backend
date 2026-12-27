<?php

use App\Models\Bus;
use App\Models\City;
use App\Models\District;
use App\Models\Operator;
use App\Models\Role;
use App\Models\RouteNode;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use App\Models\Suggestion;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/** Places, an active private operator with one bus, a route A→B with two stops, a user and an admin. */
function suggFixture(): array
{
    $state = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $a = Station::forceCreate(['city_id' => $city->id, 'name' => 'Mannarkkad Stand', 'is_active' => true]);
    $b = Station::forceCreate(['city_id' => $city->id, 'name' => 'Perinthalmanna', 'is_active' => true]);
    $c = Station::forceCreate(['city_id' => $city->id, 'name' => 'Ariyoor', 'is_active' => true]);

    $operator = Operator::forceCreate(['name' => 'Private Buses', 'type' => 'Private', 'is_active' => true]);
    $bus = Bus::forceCreate(['operator_id' => $operator->id, 'bus_name' => 'Swift', 'bus_number' => 'KL 07 AB 1234', 'bus_number_code' => 'KL07AB1234', 'total_seats' => 52, 'is_active' => true]);

    $route = TransitRoute::forceCreate(['origin_id' => $a->id, 'destination_id' => $b->id, 'path_signature' => 'DIRECT', 'distance' => 30, 'is_active' => true]);
    $nodeA = RouteNode::create(['route_id' => $route->id, 'station_id' => $a->id, 'stop_sequence' => 1, 'distance_from_origin' => 0, 'is_active' => true]);
    RouteNode::create(['route_id' => $route->id, 'station_id' => $b->id, 'stop_sequence' => 2, 'distance_from_origin' => 30, 'is_active' => true]);

    $user = User::create(['name' => 'Asha Menon', 'phone' => '9876543210', 'pin' => Hash::make('1234'), 'is_active' => true, 'trust_score' => 0, 'trust_level' => 'low']);
    $staff = Staff::create(['name' => 'Reviewer', 'email' => 'review@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);

    return compact('state', 'district', 'city', 'a', 'b', 'c', 'operator', 'bus', 'route', 'nodeA', 'user', 'staff');
}

function suggest(User $user, string $type, array $data, array $extra = [])
{
    Sanctum::actingAs($user, ['user']);

    return test()->postJson('/api/v1/suggestions', array_merge(['suggestable_type' => $type, 'proposed_data' => $data], $extra));
}

function review(Staff $staff, Suggestion $suggestion, string $status)
{
    return test()->actingAs($staff, 'staff')->postJson(route('backend.suggestions.review', $suggestion->id), ['status' => $status]);
}

function stationData(array $fx, array $over = []): array
{
    return array_merge(['state_id' => $fx['state']->id, 'district_id' => $fx['district']->id, 'city_id' => $fx['city']->id, 'name' => 'Kumaramputhur', 'type' => 'Stop'], $over);
}

// ---------------------------------------------------------------- what a user may send

test('a suggestion is always a new entry and hidden fields are dropped', function () {
    $fx = suggFixture();

    suggest($fx['user'], 'station', stationData($fx, ['name' => '  kumaramputhur  ', 'is_active' => false, 'parent_id' => $fx['a']->id]), [
        'type' => 'verification', 'suggestable_id' => $fx['a']->id,
    ])->assertCreated();

    $s = Suggestion::sole();
    expect($s->type->value)->toBe('new_entry')
        ->and($s->suggestable_id)->toBeNull()
        ->and($s->proposed_data)->not->toHaveKeys(['is_active', 'parent_id'])
        ->and($s->proposed_data['name'])->toBe('Kumaramputhur')
        ->and($s->proposed_data['city_id'])->toBe($fx['city']->id);
});

test('missing or array fields are a 422, never a 500', function (string $type, array $data) {
    $fx = suggFixture();

    suggest($fx['user'], $type, $data)->assertStatus(422)->assertJsonPath('status', false);
})->with([
    'trip without bus' => ['trip', ['route_id' => 1, 'departure_time' => '06:30', 'arrival_time' => '07:30', 'days_of_week' => [1, 1, 1, 1, 1, 1, 1]]],
    'stop without city' => ['station', ['state_id' => 1, 'district_id' => 1, 'name' => 'X Stop', 'type' => 'Stop']],
    'route without path' => ['route', ['origin_id' => 1, 'destination_id' => 2, 'distance' => 10]],
    'route stop no stop' => ['stop', ['route_id' => 1, 'before_node_id' => 1, 'distance_from_origin' => 5]],
    'bus name as array' => ['bus', ['bus_name' => ['x'], 'bus_number' => 'KL 10 AB 1111', 'bus_color' => 'Blue', 'bus_category' => 'Ordinary', 'operator_type' => 'Private']],
    'stop name as array' => ['station', ['state_id' => 1, 'district_id' => 1, 'city_id' => 1, 'name' => ['a'], 'type' => 'Stop']],
    'bad time' => ['trip', ['bus_id' => 1, 'route_id' => 1, 'departure_time' => '99:99', 'arrival_time' => '07:30', 'days_of_week' => [1, 1, 1, 1, 1, 1, 1]]],
    'bad day value' => ['trip', ['bus_id' => 1, 'route_id' => 1, 'departure_time' => '06:30', 'arrival_time' => '07:30', 'days_of_week' => [1, 1, 1, 1, 1, 1, 5]]],
    'unknown type' => ['user', ['name' => 'x']],
]);

test('a route must start and end at different stops with a positive distance', function () {
    $fx = suggFixture();

    suggest($fx['user'], 'route', ['origin_id' => $fx['a']->id, 'destination_id' => $fx['a']->id, 'path_signature' => 'via x', 'distance' => 10])
        ->assertStatus(422)->assertJsonValidationErrors(['proposed_data.destination_id']);

    suggest($fx['user'], 'route', ['origin_id' => $fx['a']->id, 'destination_id' => $fx['c']->id, 'path_signature' => 'via x', 'distance' => -4])
        ->assertStatus(422)->assertJsonValidationErrors(['proposed_data.distance']);
});

test('a route stop must name a stop on the same route', function () {
    $fx = suggFixture();
    $other = TransitRoute::forceCreate(['origin_id' => $fx['b']->id, 'destination_id' => $fx['a']->id, 'path_signature' => 'DIRECT', 'distance' => 30, 'is_active' => true]);
    $node = RouteNode::create(['route_id' => $other->id, 'station_id' => $fx['b']->id, 'stop_sequence' => 1, 'distance_from_origin' => 0, 'is_active' => true]);

    suggest($fx['user'], 'stop', ['route_id' => $fx['route']->id, 'before_node_id' => $node->id, 'station_id' => $fx['c']->id, 'distance_from_origin' => 10])
        ->assertStatus(422)->assertJsonValidationErrors(['proposed_data.before_node_id']);
});

test('names with HTML are refused (no stored XSS)', function () {
    $fx = suggFixture();

    suggest($fx['user'], 'station', stationData($fx, ['name' => 'X<img src=x onerror=alert(1)>']))
        ->assertStatus(422)->assertJsonValidationErrors(['proposed_data.name']);
    suggest($fx['user'], 'station', stationData($fx, ['local_name' => '<script>alert(1)</script>']))
        ->assertStatus(422)->assertJsonValidationErrors(['proposed_data.local_name']);
    suggest($fx['user'], 'bus', ['bus_name' => '<b>Swift</b>', 'bus_number' => 'KL 08 CD 4321', 'bus_color' => 'Blue', 'bus_category' => 'Ordinary', 'operator_type' => 'Private'])
        ->assertStatus(422)->assertJsonValidationErrors(['proposed_data.bus_name']);
    suggest($fx['user'], 'station', stationData($fx, ['name' => "St. Mary's (Old) & Co"]))->assertStatus(201);
});

test('a bus number written differently is still a duplicate', function () {
    $fx = suggFixture();

    suggest($fx['user'], 'bus', ['bus_name' => 'Copy', 'bus_number' => 'kl07ab1234', 'bus_color' => 'Blue', 'bus_category' => 'Ordinary', 'operator_type' => 'Private'])
        ->assertStatus(422)->assertJsonValidationErrors(['proposed_data.bus_number']);
});

test('a pending suggestion blocks a copy but a rejected one does not', function () {
    $fx = suggFixture();

    suggest($fx['user'], 'station', stationData($fx))->assertCreated();
    suggest($fx['user'], 'station', stationData($fx))->assertStatus(422);

    review($fx['staff'], Suggestion::sole(), 'Rejected')->assertOk();

    suggest($fx['user'], 'station', stationData($fx))->assertCreated();
});

// ---------------------------------------------------------------- review, points, trust

test('approving pays 10 points and 10 trust once', function () {
    $fx = suggFixture();
    suggest($fx['user'], 'station', stationData($fx))->assertCreated();
    $s = Suggestion::sole();

    review($fx['staff'], $s, 'Approved')->assertOk();
    review($fx['staff'], $s, 'Approved')->assertStatus(400);

    $station = Station::where('name', 'Kumaramputhur')->sole();
    expect($station->code)->toBeNull()
        ->and((bool) $station->is_active)->toBeTrue()
        ->and($fx['user']->fresh()->trust_score)->toBe(10)
        ->and((int) DB::table('user_rewards')->where('user_id', $fx['user']->id)->sum('points'))->toBe(10)
        ->and($s->fresh()->admin_id)->toBe($fx['staff']->id);
});

test('rejecting costs 5 trust and never goes below zero', function () {
    $fx = suggFixture();
    suggest($fx['user'], 'station', stationData($fx))->assertCreated();
    review($fx['staff'], Suggestion::sole(), 'Rejected')->assertOk();
    expect($fx['user']->fresh()->trust_score)->toBe(0);

    $fx['user']->update(['trust_score' => 20]);
    suggest($fx['user'], 'station', stationData($fx, ['name' => 'Thachampara']))->assertCreated();
    review($fx['staff'], Suggestion::latest('id')->first(), 'Rejected')->assertOk();
    expect($fx['user']->fresh()->trust_score)->toBe(15);
});

test('an approved bus keeps its category and joins the active operator', function () {
    $fx = suggFixture();
    suggest($fx['user'], 'bus', ['bus_name' => 'Rajahamsam', 'bus_number' => 'kl 10 cd 5678', 'bus_color' => 'Red', 'bus_category' => 'Seater', 'operator_type' => 'Private'])
        ->assertCreated();

    review($fx['staff'], Suggestion::sole(), 'Approved')->assertOk();

    $bus = Bus::where('bus_number_code', 'KL10CD5678')->sole();
    expect($bus->category)->toBe('Seater')
        ->and($bus->bus_number)->toBe('KL 10 CD 5678')
        ->and($bus->operator_id)->toBe($fx['operator']->id);
});

test('an approved route stop is inserted in order', function () {
    $fx = suggFixture();
    suggest($fx['user'], 'stop', ['route_id' => $fx['route']->id, 'before_node_id' => $fx['nodeA']->id, 'station_id' => $fx['c']->id, 'distance_from_origin' => 10])
        ->assertCreated();

    review($fx['staff'], Suggestion::sole(), 'Approved')->assertOk();

    $order = RouteNode::where('route_id', $fx['route']->id)->orderBy('stop_sequence')->get(['station_id', 'stop_sequence', 'distance_from_origin']);
    expect($order->pluck('station_id')->all())->toBe([$fx['a']->id, $fx['c']->id, $fx['b']->id])
        ->and($order->pluck('stop_sequence')->all())->toBe([1, 2, 3]);
});

test('a route stop that no longer fits is refused on approval', function () {
    $fx = suggFixture();
    suggest($fx['user'], 'stop', ['route_id' => $fx['route']->id, 'before_node_id' => $fx['nodeA']->id, 'station_id' => $fx['c']->id, 'distance_from_origin' => 10])
        ->assertCreated();

    // the route got shorter after the suggestion was sent
    RouteNode::where('route_id', $fx['route']->id)->where('stop_sequence', 2)->update(['distance_from_origin' => 8]);

    review($fx['staff'], Suggestion::sole(), 'Approved')->assertStatus(400);
    expect(RouteNode::where('route_id', $fx['route']->id)->count())->toBe(2)
        ->and(DB::table('user_rewards')->count())->toBe(0);
});

test('an approved trip is created', function () {
    $fx = suggFixture();
    suggest($fx['user'], 'trip', ['bus_id' => $fx['bus']->id, 'route_id' => $fx['route']->id, 'departure_time' => '06:30', 'arrival_time' => '07:30', 'days_of_week' => [0, 1, 1, 1, 1, 1, 0]])
        ->assertCreated();

    review($fx['staff'], Suggestion::sole(), 'Approved')->assertOk();

    expect(Trip::where('bus_id', $fx['bus']->id)->where('route_id', $fx['route']->id)->count())->toBe(1);
});

// ---------------------------------------------------------------- leaderboards

test('leaderboards never show phone numbers and cap the list', function (string $url) {
    $fx = suggFixture();
    foreach (range(1, 60) as $i) {
        User::create(['name' => "Rider $i Kumar", 'phone' => '90000'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'pin' => 'x', 'is_active' => true, 'trust_score' => $i]);
    }

    Sanctum::actingAs($fx['user'], ['user']);
    $res = $this->getJson($url.'?limit=100000')->assertOk();

    expect($res->json('data.top'))->toHaveCount(50)
        ->and($res->getContent())->not->toContain('phone')
        ->and($res->getContent())->not->toContain('90000')
        ->and($res->json('data.top.0'))->toHaveKeys(['rank', 'name', 'score', 'is_me'])
        ->and(collect($res->json('data.top'))->push($res->json('data.me'))->filter()->firstWhere('is_me', true)['name'] ?? null)->toBe('Asha M.');
})->with(['/api/v1/rewards/leaderboard', '/api/v1/trust/leaderboard']);

// ---------------------------------------------------------------- Suggestion Hub queue (large lists)

/** A pending suggestion row straight in the table, $minutesAgo old. */
function queued(User $user, string $for, array $data, int $minutesAgo = 0, string $status = 'Pending'): Suggestion
{
    $s = Suggestion::create([
        'user_id' => $user->id, 'suggestable_type' => Bus::class, 'suggestable_id' => null, 'type' => 'new_entry',
        'proposed_for' => $for, 'proposed_data' => $data, 'status' => $status,
    ]);
    $s->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();

    return $s;
}

function hubList(Staff $staff, array $query = [])
{
    return test()->actingAs($staff, 'staff')->getJson(route('backend.suggestions.list', $query));
}

test('the queue counts every status and filters by type and search', function () {
    $fx = suggFixture();
    $other = User::create(['name' => 'Ravi Kumar', 'phone' => '9000000001', 'pin' => Hash::make('1234'), 'is_active' => true]);

    $bus = queued($fx['user'], 'Bus', ['bus_name' => 'Swift Star', 'bus_number' => 'KL 11 J 1520'], 30);
    queued($fx['user'], 'Stop', ['name' => 'Kumaramputhur'], 20);
    queued($other, 'Bus', ['bus_name' => 'Rajadhani', 'bus_number' => 'KL 10 A 1'], 10);
    queued($other, 'Stop', ['name' => 'Ariyoor'], 5, 'Rejected');
    queued($other, 'Route', ['origin_name' => 'A', 'destination_name' => 'B'], 5, 'Flagged');

    hubList($fx['staff'])->assertOk()
        ->assertJsonPath('counts', ['Pending' => 3, 'Approved' => 0, 'Rejected' => 1, 'Flagged' => 1])
        ->assertJsonPath('total', 3)
        ->assertJsonPath('next_cursor', null);

    hubList($fx['staff'], ['type' => 'Bus'])->assertJsonPath('total', 2)->assertJsonPath('counts.Rejected', 0);
    hubList($fx['staff'], ['search' => 'ravi'])->assertJsonPath('counts.Pending', 1)->assertJsonPath('counts.Rejected', 1);
    hubList($fx['staff'], ['search' => 'kl 11 j'])->assertJsonPath('total', 1)->assertSee('Swift Star', false);
    hubList($fx['staff'], ['search' => '#' . $bus->id])->assertJsonPath('total', 1);
    hubList($fx['staff'], ['search' => '%'])->assertJsonPath('total', 0); // wildcards are literal
    hubList($fx['staff'], ['type' => 'Nope'])->assertStatus(422);

    // Pending is oldest first by default, newest first on request.
    $html = hubList($fx['staff'])->json('html');
    expect(strpos($html, 'Swift Star'))->toBeLessThan(strpos($html, 'Rajadhani'));
    $html = hubList($fx['staff'], ['sort' => 'newest'])->json('html');
    expect(strpos($html, 'Rajadhani'))->toBeLessThan(strpos($html, 'Swift Star'));
});

test('the queue pages with a cursor and never repeats a row', function () {
    $fx = suggFixture();
    foreach (range(1, 65) as $i) {
        queued($fx['user'], 'Stop', ['name' => "Stop {$i}"], 100 - $i);
    }

    $seen = [];
    $cursor = null;
    $pages = 0;
    do {
        $res = hubList($fx['staff'], array_filter(['cursor' => $cursor]))->assertOk();
        preg_match_all('/data-id="(\d+)"/', $res->json('html'), $m);
        $seen = array_merge($seen, $m[1]);
        $cursor = $res->json('next_cursor');
        $pages++;
    } while ($cursor && $pages < 10);

    expect($pages)->toBe(3)
        ->and($seen)->toHaveCount(65)
        ->and(array_unique($seen))->toHaveCount(65);
});

test('a review says which suggestion comes next', function () {
    $fx = suggFixture();
    $first = queued($fx['user'], 'Stop', ['name' => 'One'], 30);
    $second = queued($fx['user'], 'Stop', ['name' => 'Two'], 20);
    queued($fx['user'], 'Bus', ['bus_name' => 'Three'], 10);

    test()->actingAs($fx['staff'], 'staff')
        ->postJson(route('backend.suggestions.review', $first->id), ['status' => 'Rejected', 'queue' => ['status' => 'Pending', 'type' => 'Stop']])
        ->assertOk()
        ->assertJsonPath('next_id', $second->id);

    test()->actingAs($fx['staff'], 'staff')
        ->postJson(route('backend.suggestions.review', $second->id), ['status' => 'Rejected', 'queue' => ['type' => 'Stop']])
        ->assertOk()
        ->assertJsonPath('next_id', null);
});

test('bulk review rejects or flags many, skips processed ones, and never approves', function () {
    $fx = suggFixture();
    $fx['user']->update(['trust_score' => 50]);
    $a = queued($fx['user'], 'Stop', ['name' => 'One'], 3);
    $b = queued($fx['user'], 'Stop', ['name' => 'Two'], 2);
    $c = queued($fx['user'], 'Stop', ['name' => 'Three'], 1);
    $done = queued($fx['user'], 'Stop', ['name' => 'Old'], 9, 'Approved');

    $as = test()->actingAs($fx['staff'], 'staff');

    $as->postJson(route('backend.suggestions.bulk-review'), ['ids' => [$a->id, $b->id], 'status' => 'Approved'])
        ->assertStatus(422);
    $as->postJson(route('backend.suggestions.bulk-review'), ['ids' => range(1, 101), 'status' => 'Rejected'])
        ->assertStatus(422);

    $as->postJson(route('backend.suggestions.bulk-review'), ['ids' => [$a->id, $b->id, $c->id, $done->id, 999999], 'status' => 'Rejected', 'review_note' => 'Not real'])
        ->assertOk()
        ->assertJsonPath('done', 3)
        ->assertJsonCount(2, 'skipped');

    expect(Suggestion::where('status', 'Rejected')->count())->toBe(3)
        ->and($done->fresh()->status->value)->toBe('Approved')
        ->and($a->fresh()->review_note)->toBe('Not real')
        ->and($fx['user']->fresh()->trust_score)->toBe(35); // 3 × −5
});

test('the hub page and a missing suggestion render', function () {
    $fx = suggFixture();
    test()->actingAs($fx['staff'], 'staff')->get(route('backend.suggestions.index'))->assertOk()->assertSee('sgList', false);
    test()->actingAs($fx['staff'], 'staff')->get(route('backend.suggestions.show', 999999))->assertNotFound();

    $s = queued($fx['user'], 'Bus', ['bus_name' => 'Swift', 'bus_number' => 'KL 07 AB 1234', 'bus_color' => 'Blue'], 1);
    test()->actingAs($fx['staff'], 'staff')->get(route('backend.suggestions.show', $s->id))
        ->assertOk()
        ->assertSee('data-review="Approved"', false)
        ->assertDontSee('ui-avatars.com', false);
});

// ---------------------------------------------------------------- detail card after a decision

test('an approved suggestion links to what it created and stops warning about duplicates', function () {
    $fx = suggFixture();
    suggest($fx['user'], 'bus', ['bus_name' => 'Rajahamsam', 'bus_number' => 'kl 10 cd 5678', 'bus_color' => 'Red', 'bus_category' => 'Seater', 'operator_type' => 'Private'])
        ->assertCreated();
    $s = Suggestion::sole();

    // Before: an existing bus with a similar name shows as a possible duplicate.
    Bus::forceCreate(['operator_id' => $fx['operator']->id, 'bus_name' => 'Rajahamsam Express', 'bus_number' => 'KL 01 A 1', 'bus_number_code' => 'KL01A1', 'total_seats' => 40, 'is_active' => true]);
    test()->actingAs($fx['staff'], 'staff')->get(route('backend.suggestions.show', $s->id))
        ->assertOk()->assertSee('Possible duplicates');

    review($fx['staff'], $s, 'Approved')->assertOk();

    $bus = Bus::where('bus_number_code', 'KL10CD5678')->sole();
    expect($s->fresh()->suggestable_id)->toBe($bus->id);

    test()->actingAs($fx['staff'], 'staff')->get(route('backend.suggestions.show', $s->id))
        ->assertOk()
        ->assertSee('by Reviewer', false)
        ->assertSee('Created: Bus Rajahamsam', false)
        ->assertSee(route('backend.trips.index', ['bus_id' => $bus->id]), false)
        ->assertDontSee('Possible duplicates')
        ->assertDontSee('9876543210')
        ->assertSee('******3210');
});

test('revealing a phone number is logged', function () {
    $fx = suggFixture();
    $s = queued($fx['user'], 'Stop', ['name' => 'One'], 1);

    test()->actingAs($fx['staff'], 'staff')->getJson(route('backend.suggestions.phone', $s->id))
        ->assertOk()->assertJsonPath('phone', '9876543210');
    test()->actingAs($fx['staff'], 'staff')->getJson(route('backend.suggestions.phone', 999999))->assertNotFound();

    expect(\App\Models\ActivityLog::where('action', 'viewed_phone')->where('model_id', $s->id)->count())->toBe(1);
});
