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

/** Admin, operator with a fleet owner, one bus with two daily trips. */
function auditFixture(): array
{
    $admin = Staff::create(['name' => 'Asha Admin', 'email' => 'asha@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);

    $operator = Operator::forceCreate(['name' => 'Swift Travels', 'type' => 'Private', 'is_active' => true]);
    $owner    = User::create(['name' => 'Owner Ravi', 'phone' => '9876500011', 'pin' => Hash::make('1234'), 'is_active' => true]);
    $owner->forceFill(['operator_id' => $operator->id])->save();

    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $a     = Station::forceCreate(['city_id' => $city->id, 'name' => 'Mannarkkad Stand', 'is_active' => true]);
    $b     = Station::forceCreate(['city_id' => $city->id, 'name' => 'Perinthalmanna', 'is_active' => true]);
    $route = TransitRoute::forceCreate(['origin_id' => $a->id, 'destination_id' => $b->id, 'path_signature' => 'DIRECT', 'distance' => 30, 'is_active' => true]);

    $bus   = Bus::forceCreate(['operator_id' => $operator->id, 'bus_name' => 'Rosario', 'bus_number' => 'KL 07 AB 1234', 'bus_number_code' => 'KL07AB1234', 'total_seats' => 40, 'is_active' => true]);
    $trips = collect([['06:00', '07:00'], ['09:00', '10:00']])->map(fn ($t) => Trip::forceCreate([
        'bus_id' => $bus->id, 'route_id' => $route->id, 'departure_time' => "{$t[0]}:00", 'arrival_time' => "{$t[1]}:00",
        'days_of_week' => [1, 1, 1, 1, 1, 1, 1], 'status' => 'Active', 'is_active' => true,
    ]));

    return compact('admin', 'operator', 'owner', 'route', 'bus', 'trips');
}

function auditRows($test, array $params = []): \Illuminate\Support\Collection
{
    $query = http_build_query($params + ['draw' => 1, 'start' => 0, 'length' => 100, 'columns' => [['data' => 'when', 'name' => 'id']], 'order' => [['column' => 0, 'dir' => 'desc']]]);

    return collect($test->getJson('/backend/activity-logs/datatable?' . $query)->assertOk()->json('data'));
}

test('rows written outside a request are marked as server commands with names kept', function () {
    $fx  = auditFixture();
    $log = ActivityLog::where('model_type', Bus::class)->where('model_id', $fx['bus']->id)->where('action', 'created')->first();

    expect($log)
        ->source->toBe('console')
        ->actor_id->toBeNull()
        ->subject_label->toBe('Rosario · KL 07 AB 1234')
        ->request_id->not->toBeNull()
        ->and(ActivityLog::where('model_type', Trip::class)->where('action', 'created')->pluck('subject_label')->all())
        ->toBe(['06:00–07:00 · Rosario · KL 07 AB 1234', '09:00–10:00 · Rosario · KL 07 AB 1234'])
        ->and(ActivityLog::where('model_type', TransitRoute::class)->value('subject_label'))->toBe('Mannarkkad Stand → Perinthalmanna');
});

test('a panel change records who, from where, the request and the status change itself', function () {
    $fx = auditFixture();

    $this->actingAs($fx['admin'], 'staff')->patchJson(route('backend.buses.toggle-status', $fx['bus']->id))->assertOk();

    $log = ActivityLog::where('model_type', Bus::class)->where('action', 'updated')->latest('id')->first();
    expect($log)
        ->source->toBe('panel')
        ->actor_label->toBe('Asha Admin')
        ->subject_label->toBe('Rosario · KL 07 AB 1234')
        ->method->toBe('PATCH')
        ->route->toBe('backend/buses/toggle-status/{id}')
        ->and($log->changes)->toHaveKey('is_active'); // status changes are no longer hidden
});

test('removing a bus in Yathra Fleet groups the bus and its trips under one request', function () {
    $fx = auditFixture();
    $token = $fx['owner']->createToken('fleet_app', ['fleet'])->plainTextToken;

    $this->withToken($token)->deleteJson("/api/v1/fleet/buses/{$fx['bus']->id}")->assertOk();

    $busLog = ActivityLog::where('model_type', Bus::class)->where('action', 'deleted')->first();
    $group  = ActivityLog::where('request_id', $busLog->request_id)->where('action', 'deleted')->get();

    expect($busLog)->source->toBe('fleet')->actor_label->toBe('Owner Ravi')
        ->and($group->where('model_type', Trip::class))->toHaveCount(2);

    app('auth')->forgetGuards();
    $this->actingAs($fx['admin'], 'staff');
    expect(auditRows($this, ['request' => $busLog->request_id])->count())->toBe($group->count() + ActivityLog::where('request_id', $busLog->request_id)->where('action', '!=', 'deleted')->count());

    $this->get(route('backend.activity-logs.show', $busLog->id))->assertOk()
        ->assertSee('Owner Ravi')
        ->assertSee('Done in the same action')
        ->assertSee('06:00–07:00 · Rosario · KL 07 AB 1234')
        ->assertSee('Swift Travels (#' . $fx['operator']->id . ')') // operator_id shown by name
        ->assertSee('Yathra Fleet');
});

test('staff and fleet sign-ins are logged, passenger sign-ins are not', function () {
    $fx = auditFixture();
    $passenger = User::create(['name' => 'Passenger', 'phone' => '9876500099', 'pin' => Hash::make('4321'), 'is_active' => true]);

    $this->post('/backend/login', ['email' => 'asha@yathra.test', 'password' => 'secret123'])->assertRedirect();
    $this->post('/backend/logout')->assertRedirect();
    app('auth')->forgetGuards();

    $this->postJson('/api/v1/fleet/login', ['phone' => '9876500011', 'pin' => '1234'])->assertOk();
    $this->postJson('/api/v1/user/login', ['phone' => '9876500099', 'pin' => '4321'])->assertOk();

    $panel = ActivityLog::where('model_type', Staff::class)->whereIn('action', ['signed_in', 'signed_out'])->orderBy('id')->get();
    expect($panel->pluck('action')->all())->toBe(['signed_in', 'signed_out'])
        ->and($panel->pluck('source')->unique()->all())->toBe(['panel'])
        ->and($panel->first()->actor_label)->toBe('Asha Admin')
        ->and(ActivityLog::where('action', 'signed_in')->where('model_type', User::class)->where('model_id', $fx['owner']->id)->value('source'))->toBe('fleet')
        ->and(ActivityLog::where('action', 'signed_in')->where('model_id', $passenger->id)->where('model_type', User::class)->exists())->toBeFalse();
});

test('a deleted staff account keeps its name in the log', function () {
    $fx    = auditFixture();
    $other = Staff::create(['name' => 'Gone Person', 'email' => 'gone@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $other->delete();

    $this->actingAs($fx['admin'], 'staff');
    $row = auditRows($this, ['action' => 'deleted', 'type' => 'Staff'])->first();

    expect($row['record'])->toContain('Gone Person')->toContain('Staff #' . $other->id)
        ->and($row['who'])->toContain('Server command');
});

test('filters narrow the list: record history, person, source, dates, search', function () {
    $fx = auditFixture();
    $this->actingAs($fx['admin'], 'staff')->patchJson(route('backend.buses.toggle-status', $fx['bus']->id))->assertOk();
    ActivityLog::where('model_type', Trip::class)->update(['created_at' => now()->subDays(40)]);

    $history = auditRows($this, ['type' => 'Bus', 'record' => $fx['bus']->id]);
    expect($history)->toHaveCount(2) // created + updated
        ->and(auditRows($this, ['actor' => 'staff:' . $fx['admin']->id])->pluck('what')->implode(' '))->toContain('Updated')
        ->and(auditRows($this, ['source' => 'panel']))->toHaveCount(1)
        ->and(auditRows($this, ['type' => 'Trip', 'from' => now()->subDays(30)->toDateString()]))->toHaveCount(0)
        ->and(auditRows($this, ['type' => 'Trip']))->toHaveCount(2)
        ->and(auditRows($this, ['search' => ['value' => 'Perinthalmanna']])->count())->toBeGreaterThanOrEqual(2)
        ->and(auditRows($this, ['search' => ['value' => '#' . $fx['bus']->id], 'type' => 'Bus']))->toHaveCount(2);

    $this->getJson('/backend/activity-logs/datatable?actor=' . urlencode("1 OR 1=1"))->assertStatus(422);
});

test('only admin and developer roles can read the log', function () {
    auditFixture();
    $staff = Staff::create(['name' => 'Desk', 'email' => 'desk@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'staff'], ['display_name' => 'Staff'])->id);

    $this->actingAs($staff, 'staff')->get('/backend/activity-logs')->assertForbidden();
    $this->actingAs($staff, 'staff')->getJson('/backend/activity-logs/datatable')->assertForbidden();
    $this->actingAs($staff, 'staff')->get('/backend/activity-logs/' . ActivityLog::value('id'))->assertForbidden();
});

test('old rows are pruned after the retention period and older rows can be named later', function () {
    $fx = auditFixture();
    $old = ActivityLog::create(['action' => 'updated', 'model_type' => Bus::class, 'model_id' => $fx['bus']->id]);
    $old->forceFill(['created_at' => now()->subDays(400)])->save();
    $recent = ActivityLog::create(['action' => 'updated', 'model_type' => Bus::class, 'model_id' => $fx['bus']->id]);

    expect($recent->subject_label)->toBeNull();
    $this->artisan('activity-logs:backfill-labels')->assertSuccessful();
    expect($recent->fresh()->subject_label)->toBe('Rosario · KL 07 AB 1234');

    $this->artisan('model:prune', ['--model' => [ActivityLog::class]])->assertSuccessful();
    expect(ActivityLog::find($old->id))->toBeNull()->and(ActivityLog::find($recent->id))->not->toBeNull();
});
