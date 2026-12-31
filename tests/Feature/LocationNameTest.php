<?php

use App\Models\City;
use App\Models\District;
use App\Models\Role;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $staff = Staff::create(['name' => 'Admin', 'email' => 'names@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);
    $this->actingAs($staff, 'staff');

    $state           = State::create(['name' => 'Kerala', 'code' => 'KL']);
    $this->district  = District::create(['name' => 'Palakkad', 'code' => 'PKD', 'state_id' => $state->id]);
    $this->district2 = District::create(['name' => 'Thrissur', 'code' => 'TSR', 'state_id' => $state->id]);
    $this->city      = City::create(['name' => 'Mannarkkad', 'code' => 'MNK', 'district_id' => $this->district->id]);
    $this->city2     = City::create(['name' => 'Agali', 'code' => 'AGL', 'district_id' => $this->district->id]);
});

test('a station name is used once per city and parent stop', function () {
    $hub  = Station::create(['name' => 'Bus Stand', 'city_id' => $this->city->id]);
    $gate = Station::create(['name' => 'East Gate', 'city_id' => $this->city->id, 'parent_id' => $hub->id]);
    $west = Station::create(['name' => 'West Gate', 'city_id' => $this->city->id, 'parent_id' => $hub->id]);
    $save = fn (string $name, City $city) => $this->postJson('/backend/stations', ['name' => $name, 'city_id' => $city->id]);

    $save('Bus Stand', $this->city)->assertJsonValidationErrors('name');
    $save('Bus Stand', $this->city2)->assertOk();
    $save('East Gate', $this->city)->assertOk(); // the other one is inside the Bus Stand

    $rename = fn (Station $s, string $name) => $this->putJson("/backend/stations/{$s->id}", ['name' => $name, 'city_id' => $this->city->id]);
    $rename($west, 'East Gate')->assertJsonValidationErrors('name');
    $rename($west, 'Bus Stand')->assertOk();
    $gate->delete();
    $rename($west, 'East Gate')->assertJsonValidationErrors('name'); // the index counts removed stops too
});

test('a station that is already a duplicate can still be edited', function () {
    Station::create(['name' => 'Pavaratty', 'city_id' => $this->city->id]);
    $copy = Station::create(['name' => 'Pavaratty', 'city_id' => $this->city->id]);

    $this->putJson("/backend/stations/{$copy->id}", ['name' => 'Pavaratty', 'local_name' => 'New', 'city_id' => $this->city->id])->assertOk();
    expect($copy->fresh()->local_name)->toBe('New');
});

test('a city name is used once per district', function () {
    $save = fn (string $code, District $district) => $this->postJson('/backend/cities', ['name' => 'Mannarkkad', 'code' => $code, 'district_id' => $district->id]);

    $save('AAA', $this->district)->assertJsonValidationErrors('name');
    $save('BBB', $this->district2)->assertOk();
    $this->putJson("/backend/cities/{$this->city2->id}", ['name' => 'Mannarkkad', 'code' => 'AGL', 'district_id' => $this->district->id])->assertJsonValidationErrors('name');
    $this->putJson("/backend/cities/{$this->city->id}", ['name' => 'Mannarkkad', 'code' => 'NEW', 'district_id' => $this->district->id])->assertOk();
});

test('the station form saves, shows and changes the coordinates', function () {
    $this->postJson('/backend/stations', ['name' => 'Bus Stand', 'city_id' => $this->city->id, 'lat' => '10.9916', 'long' => '76.4616'])->assertOk();
    $station = Station::firstOrFail();
    expect([(float) $station->lat, (float) $station->long])->toBe([10.9916, 76.4616]);

    $this->get("/backend/stations/form/{$station->id}")->assertOk()->assertSee('name="lat"', false)->assertSee('name="long"', false)->assertSee('10.9916')->assertSee('76.4616');
    $row = $this->getJson('/backend/stations/datatable?draw=1&start=0&length=10')->assertOk()->json('data.0');
    expect([(float) $row['lat'], (float) $row['long']])->toBe([10.9916, 76.4616]);

    $edit = fn (?string $lat, ?string $long) => $this->putJson("/backend/stations/{$station->id}", ['name' => 'Bus Stand', 'city_id' => $this->city->id, 'lat' => $lat, 'long' => $long]);
    $edit('910', '76.5')->assertJsonValidationErrors('lat');
    $edit('11.5', '76.5')->assertOk();
    expect((float) $station->fresh()->lat)->toBe(11.5);
    $edit(null, null)->assertOk(); // emptied fields clear them
    expect($station->fresh()->lat)->toBeNull();
});
