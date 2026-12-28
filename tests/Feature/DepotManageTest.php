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
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function dmStaff(?string $role, string $email): Staff
{
    $staff = Staff::create(['name' => ucfirst($role ?? 'none') . ' Person', 'email' => $email, 'password' => Hash::make('secret123'), 'is_active' => true]);
    if ($role) {
        $staff->roles()->attach(Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)])->id);
    }

    return $staff;
}

function dmBus(Operator $op, string $name, string $number, ?Depot $depot = null): Bus
{
    return Bus::forceCreate(['operator_id' => $op->id, 'depot_id' => $depot?->id, 'bus_name' => $name, 'bus_number' => $number,
        'bus_number_code' => str_replace(' ', '', $number), 'total_seats' => 40, 'is_active' => true]);
}

/** KSRTC with two depots and three buses, a private operator with one bus and an owner, a free account. */
function dmFixture(): array
{
    $ksrtc   = Operator::forceCreate(['name' => 'KSRTC', 'type' => 'Government', 'phone' => '0471000000', 'is_active' => true]);
    $private = Operator::forceCreate(['name' => 'Owned Co', 'type' => 'Private', 'phone' => '0491000001', 'is_active' => true]);
    $state    = State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = District::forceCreate(['state_id' => $state->id, 'name' => 'Palakkad', 'code' => 'PKD']);
    $city     = City::forceCreate(['district_id' => $district->id, 'name' => 'Mannarkkad', 'code' => 'MKD']);
    $station  = Station::forceCreate(['city_id' => $city->id, 'name' => 'MKD Stand', 'is_active' => true]);

    $mine  = Depot::create(['operator_id' => $ksrtc->id, 'station_id' => $station->id, 'name' => 'Mannarkkad']);
    $other = Depot::create(['operator_id' => $ksrtc->id, 'station_id' => $station->id, 'name' => 'Agali']);

    $home    = dmBus($ksrtc, 'Fast 1', 'KL 15 A 1001', $mine);
    $loose   = dmBus($ksrtc, 'Fast 2', 'KL 15 A 1002');
    $theirs  = dmBus($ksrtc, 'Fast 3', 'KL 15 A 1003', $other);
    $foreign = dmBus($private, 'Rosario', 'KL 07 AB 2001');

    $owner = User::create(['name' => 'Owner', 'phone' => '9000000002', 'pin' => Hash::make('2222'), 'is_active' => true]);
    $owner->forceFill(['operator_id' => $private->id])->save();
    $worker = User::create(['name' => 'Asha', 'phone' => '9000000003', 'pin' => Hash::make('3333'), 'is_active' => true]);
    $worker->forceFill(['depot_id' => $mine->id])->save();
    $free = User::create(['name' => 'Free', 'phone' => '9000000004', 'pin' => Hash::make('4444'), 'is_active' => true]);

    return compact('ksrtc', 'private', 'station', 'mine', 'other', 'home', 'loose', 'theirs', 'foreign', 'owner', 'worker', 'free');
}

test('the depot page renders with its tabs, and the list links to it', function () {
    $fx = dmFixture();
    $this->actingAs(dmStaff('staff', 'desk@yathra.test'), 'staff');

    $this->get("/backend/depots/{$fx['mine']->id}")->assertOk()
        ->assertSee('Mannarkkad')->assertSee('Staff logins')->assertSee('Home buses')
        ->assertSee('Asha')->assertDontSee('9000000003') // phone masked
        ->assertDontSee('Create a login'); // staff role cannot hand out logins
    $this->get('/backend/depots/999')->assertNotFound();

    $rows = $this->getJson("/backend/depots/{$fx['mine']->id}/buses?draw=1&start=0&length=10")->assertOk()->json('data');
    expect($rows)->toHaveCount(1)->and($rows[0]['bus'])->toContain('Fast 1');

    $list = $this->getJson('/backend/depots/datatable?draw=1&start=0&length=10')->assertOk()->json('data');
    expect(collect($list)->firstWhere('id', $fx['mine']->id)['buses_count'])->toBe(1)
        ->and(collect($list)->firstWhere('id', $fx['mine']->id)['name'])->toContain("/backend/depots/{$fx['mine']->id}");
});

test('buses are added, moved between depots and taken out, only within the operator', function () {
    $fx = dmFixture();
    $this->actingAs(dmStaff('staff', 'desk@yathra.test'), 'staff');
    $mine = $fx['mine']->id;

    $res = $this->postJson("/backend/depots/{$mine}/buses", ['bus_ids' => [$fx['loose']->id, $fx['theirs']->id, $fx['foreign']->id, $fx['home']->id]])->assertOk();
    expect($res->json('moved'))->toHaveCount(2)
        ->and($res->json('skipped'))->toHaveCount(2)
        ->and(implode(' ', $res->json('skipped')))->toContain('belongs to Owned Co')->toContain('already here');
    expect($fx['loose']->fresh()->depot_id)->toBe($mine)
        ->and($fx['theirs']->fresh()->depot_id)->toBe($mine)
        ->and($fx['foreign']->fresh()->depot_id)->toBeNull();

    // Only foreign buses: nothing added → 422.
    $this->postJson("/backend/depots/{$mine}/buses", ['bus_ids' => [$fx['foreign']->id]])->assertStatus(422);

    // Picker: this operator's buses not in this depot.
    $this->getJson("/backend/depots/bus-candidates?operator_id={$fx['ksrtc']->id}&depot_id={$fx['other']->id}")->assertOk()
        ->assertJsonCount(3)->assertJsonFragment(['label' => 'KL 15 A 1001 · Fast 1 — now at Mannarkkad']);

    $this->patchJson("/backend/depots/{$mine}/buses/{$fx['home']->id}/move", ['depot_id' => $fx['other']->id])->assertOk();
    expect($fx['home']->fresh()->depot_id)->toBe($fx['other']->id);
    $this->patchJson("/backend/depots/{$mine}/buses/{$fx['home']->id}/move", ['depot_id' => $fx['other']->id])->assertNotFound(); // not here any more

    $this->deleteJson("/backend/depots/{$mine}/buses/{$fx['loose']->id}")->assertOk();
    expect($fx['loose']->fresh()->depot_id)->toBeNull()->and($fx['loose']->fresh()->operator_id)->toBe($fx['ksrtc']->id);
    $this->deleteJson("/backend/depots/{$mine}/buses/{$fx['foreign']->id}")->assertStatus(422);

    // The bus history says which depot it moved to.
    expect(ActivityLog::where('model_type', Bus::class)->where('model_id', $fx['home']->id)->where('action', 'updated')->exists())->toBeTrue();
});

test('moving a bus to another operator clears its home depot', function () {
    $fx = dmFixture();
    app(\App\Services\BusService::class)->update($fx['home']->id, ['operator_id' => $fx['private']->id]);
    expect($fx['home']->fresh()->depot_id)->toBeNull();

    app(\App\Services\BusService::class)->update($fx['theirs']->id, ['operator_id' => $fx['ksrtc']->id, 'bus_name' => 'Renamed']);
    expect($fx['theirs']->fresh()->depot_id)->toBe($fx['other']->id); // same operator keeps it
});

test('admins create, link, reset and remove depot staff logins; the PIN is shown once', function () {
    $fx = dmFixture();
    $this->actingAs(dmStaff('admin', 'admin@yathra.test'), 'staff');
    $mine = $fx['mine']->id;

    $res = $this->postJson("/backend/depots/{$mine}/staff", ['staff_name' => 'Ravi', 'staff_phone' => '98470 12345'])->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
    $pin  = $res->json('pin');
    $ravi = User::where('phone', '9847012345')->firstOrFail();
    expect($pin)->toMatch('/^\d{6}$/')->and(Hash::check($pin, $ravi->pin))->toBeTrue()
        ->and($ravi->depot_id)->toBe($mine)->and($fx['worker']->fresh()->depot_id)->toBe($mine); // others kept
    $this->postJson('/api/v1/fleet/login', ['phone' => '9847012345', 'pin' => $pin])->assertOk();

    // Taken number, bus owner, staff of another depot → refused.
    $this->postJson("/backend/depots/{$mine}/staff", ['staff_name' => 'Dup', 'staff_phone' => '9000000004'])->assertStatus(422);
    $this->postJson("/backend/depots/{$mine}/staff/link", ['staff_phone' => '9000000002'])->assertStatus(422);
    $fx['free']->forceFill(['depot_id' => $fx['other']->id])->save();
    $this->postJson("/backend/depots/{$mine}/staff/link", ['staff_phone' => '9000000004'])->assertStatus(422);
    $fx['free']->forceFill(['depot_id' => null])->save();

    $this->postJson("/backend/depots/{$mine}/staff/link", ['staff_phone' => '9000000004'])->assertOk();
    expect($fx['free']->fresh()->depot_id)->toBe($mine);

    $new = $this->postJson("/backend/depots/{$mine}/staff/{$ravi->id}/reset-pin")->assertOk()->json('pin');
    expect(Hash::check($new, $ravi->fresh()->pin))->toBeTrue()->and($ravi->tokens()->count())->toBe(0);
    $this->postJson("/backend/depots/{$fx['other']->id}/staff/{$ravi->id}/reset-pin")->assertStatus(422); // not their depot

    $fx['worker']->createToken('fleet_app', ['fleet']);
    $this->deleteJson("/backend/depots/{$mine}/staff/{$fx['worker']->id}")->assertOk();
    expect($fx['worker']->fresh()->depot_id)->toBeNull()->and($fx['worker']->tokens()->count())->toBe(0)
        ->and($ravi->fresh()->depot_id)->toBe($mine);

    $actions = ActivityLog::where('model_type', Depot::class)->where('model_id', $mine)->pluck('action')->all();
    expect($actions)->toContain('depot_staff_created', 'depot_staff_linked', 'depot_staff_removed');
    expect(ActivityLog::all()->toJson())->not->toContain($pin)->not->toContain($new);
});

test('staff logins are for admins and developers only', function () {
    $fx = dmFixture();
    $this->actingAs(dmStaff('staff', 'desk@yathra.test'), 'staff');
    $mine = $fx['mine']->id;

    $this->postJson("/backend/depots/{$mine}/staff", ['staff_name' => 'X', 'staff_phone' => '9847012345'])->assertForbidden();
    $this->postJson("/backend/depots/{$mine}/staff/link", ['staff_phone' => '9000000004'])->assertForbidden();
    $this->postJson("/backend/depots/{$mine}/staff/{$fx['worker']->id}/reset-pin")->assertForbidden();
    $this->deleteJson("/backend/depots/{$mine}/staff/{$fx['worker']->id}")->assertForbidden();
    $this->postJson('/backend/depots/create', ['operator_id' => $fx['ksrtc']->id, 'station_id' => $fx['station']->id, 'name' => 'Palakkad',
        'staff' => [['mode' => 'link', 'phone' => '9000000004']]])->assertForbidden();
});

test('a new depot is made with staff and buses in one save, or not at all', function () {
    $fx = dmFixture();
    $this->actingAs(dmStaff('developer', 'dev@yathra.test'), 'staff');
    $this->get('/backend/depots/create')->assertOk()->assertSee('New depot')->assertSee('KSRTC')->assertDontSee('Owned Co');

    $form = ['operator_id' => $fx['ksrtc']->id, 'station_id' => $fx['station']->id, 'name' => 'Palakkad', 'code' => 'PKD',
        'staff'   => [['mode' => 'new', 'name' => 'Nisha', 'phone' => '9847000001'], ['mode' => 'link', 'phone' => '9000000004']],
        'bus_ids' => [$fx['loose']->id, $fx['foreign']->id]];

    // A bad row (bus owner) rolls back everything.
    $bad = $form;
    $bad['staff'][] = ['mode' => 'link', 'phone' => '9000000002'];
    $this->postJson('/backend/depots/create', $bad)->assertStatus(422);
    expect(Depot::where('name', 'Palakkad')->exists())->toBeFalse()->and(User::where('phone', '9847000001')->exists())->toBeFalse();

    $res = $this->postJson('/backend/depots/create', $form)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $depot = Depot::where('name', 'Palakkad')->firstOrFail();
    expect($res->json('redirect'))->toEndWith("/backend/depots/{$depot->id}")
        ->and($res->json('pins'))->toHaveCount(1)
        ->and($res->json('pins.0.phone'))->toBe('9847000001')
        ->and($res->json('skipped'))->toHaveCount(1);
    expect(User::where('depot_id', $depot->id)->pluck('phone')->sort()->values()->all())->toBe(['9000000004', '9847000001'])
        ->and($fx['loose']->fresh()->depot_id)->toBe($depot->id)
        ->and($fx['foreign']->fresh()->depot_id)->toBeNull();

    // A private operator cannot get a depot.
    $this->postJson('/backend/depots/create', ['operator_id' => $fx['private']->id, 'station_id' => $fx['station']->id, 'name' => 'Nope'])->assertStatus(422);
});

test('depot staff see their home buses first', function () {
    $fx = dmFixture();
    $token = $fx['worker']->createToken('fleet_app', ['fleet'])->plainTextToken;
    $headers = ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    dmBus($fx['ksrtc'], 'Aaa first by number', 'KL 01 A 0001'); // would sort first without the depot order

    $data = $this->getJson('/api/v1/fleet/depot/buses?per_page=10', $headers)->assertOk()->json('data');
    expect($data[0]['id'])->toBe($fx['home']->id)->and(count($data))->toBe(4);

    // Owners keep plain number order and cannot ask for a depot's order.
    $ksrtcOwner = User::create(['name' => 'Gov Owner', 'phone' => '9000000009', 'pin' => Hash::make('9999'), 'is_active' => true]);
    $ksrtcOwner->forceFill(['operator_id' => $fx['ksrtc']->id])->save();
    $owner = $ksrtcOwner->createToken('fleet_app', ['fleet'])->plainTextToken;
    $this->app['auth']->forgetGuards();
    $list = $this->getJson('/api/v1/fleet/buses?per_page=10&depot_first=' . $fx['mine']->id, ['Authorization' => "Bearer {$owner}", 'Accept' => 'application/json'])->assertOk()->json('data');
    expect($list[0]['bus_number'])->toBe('KL 01 A 0001');
});
