<?php

use App\Models\City;
use App\Models\District;
use App\Models\Role;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $staff = Staff::create(['name' => 'Admin', 'email' => 'import@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id);
    $this->actingAs($staff, 'staff');

    $this->state    = State::create(['name' => 'Kerala', 'code' => 'KL']);
    $this->district = District::create(['name' => 'Palakkad', 'code' => 'PKD', 'state_id' => $this->state->id]);
    $this->city     = City::create(['name' => 'Mannarkkad', 'code' => 'MNK', 'district_id' => $this->district->id]);
});

/** Uploads a CSV and returns the rows the preview page would post back. */
function previewRows($test, string $type, string $csv): array
{
    $response = $test->post("/backend/{$type}/import", ['file' => UploadedFile::fake()->createWithContent('rows.csv', $csv)])->assertOk();

    return [$response->viewData('valid'), $response->viewData('invalid')];
}

test('each location type can be previewed and saved', function (string $type, string $model, Closure $csv, array $saved) {
    [$valid, $invalid] = previewRows($this, $type, $csv($this));
    expect($valid)->toHaveCount(1)->and($invalid)->toBeEmpty();

    $this->post("/backend/{$type}/import-commit", ['data' => json_encode($valid)])
        ->assertRedirect("/backend/{$type}")->assertSessionHas('success');

    $this->assertDatabaseHas((new $model)->getTable(), $saved);
})->with([
    'states'    => ['states', State::class, fn ($t) => "name,local_name,code\nGoa,,ga", ['name' => 'Goa', 'local_name' => 'Goa', 'code' => 'GA']],
    'districts' => ['districts', District::class, fn ($t) => "name,local_name,code,state_id\nKollam,,KLM,{$t->state->id}", ['name' => 'Kollam', 'code' => 'KLM']],
    'cities'    => ['cities', City::class, fn ($t) => "name,local_name,code,district_id\nAttappadi,,,{$t->district->id}", ['name' => 'Attappadi', 'code' => null]],
    'stations'  => ['stations', Station::class, fn ($t) => "name,local_name,city_id,latitude,longitude\nBus Stand,,{$t->city->id},10.5,76.25", ['name' => 'Bus Stand', 'lat' => 10.5, 'long' => 76.25]],
]);

test('the preview lists bad rows', function () {
    [$valid, $invalid] = previewRows($this, 'districts', "name,local_name,code,state_id\nGood,,AAA,{$this->state->id}\nSame code,,aaa,{$this->state->id}\nTaken,,PKD,{$this->state->id}\nNo state,,BBB,999\n<b>x</b>,,CCC,{$this->state->id}");

    expect($valid)->toHaveCount(1)->and($invalid)->toHaveCount(4);
});

test('rows changed in the browser are refused and nothing is saved', function (array $change) {
    $good = ['name' => 'Good', 'local_name' => 'Good', 'city_id' => $this->city->id, 'latitude' => null, 'longitude' => null];

    $this->post('/backend/stations/import-commit', ['data' => json_encode([$good, [...$good, ...$change]])])
        ->assertRedirect('/backend/stations')->assertSessionHas('error');

    expect(Station::count())->toBe(0);
})->with([
    'script in the name' => [['name' => '<script>alert(1)</script>']],
    'unknown city'       => [['city_id' => 999]],
    'array as a name'    => [['name' => ['x']]],
    'latitude too big'   => [['latitude' => 500]],
]);

test('extra columns are ignored', function () {
    $this->post('/backend/stations/import-commit', ['data' => json_encode([['name' => 'Stand', 'city_id' => $this->city->id, 'id' => 777, 'type' => 'Hub', 'is_active' => false]])])
        ->assertSessionHas('success');

    $station = Station::firstOrFail();
    expect($station->id)->not->toBe(777)->and($station->type)->toBe('Stop')->and((bool) $station->is_active)->toBeTrue();
});

test('unreadable data is refused', function (mixed $data) {
    $this->post('/backend/stations/import-commit', ['data' => $data])
        ->assertRedirect('/backend/stations')->assertSessionHas('error');
})->with(['not json' => ['{oops'], 'a number' => ['5'], 'an array' => [['x']], 'rows of text' => ['["a","b"]'], 'missing' => [null]]);

test('importing the same file twice saves nothing the second time', function () {
    $csv  = "name,local_name,city_id,latitude,longitude\nBus Stand,,{$this->city->id},,";
    $data = ['data' => json_encode(previewRows($this, 'stations', $csv)[0])];
    $this->post('/backend/stations/import-commit', $data)->assertSessionHas('success');

    $this->post('/backend/stations/import-commit', $data)->assertSessionHas('error'); // the same preview sent again
    [$valid, $invalid] = previewRows($this, 'stations', $csv);

    expect($valid)->toBeEmpty()->and($invalid[0]['errors'])->toBe(['This name is already saved.'])->and(Station::count())->toBe(1);
});

test('a name is refused twice in one place, and allowed in another', function (string $type, Closure $csv, int $good) {
    [$valid, $invalid] = previewRows($this, $type, $csv($this));

    expect($valid)->toHaveCount($good)->and($invalid)->toHaveCount(1)
        ->and($invalid[0]['errors'])->toBe(['This name is already used by another row in the file.']);
})->with([
    'states'    => ['states', fn () => "name,local_name,code\nGoa,,GA\ngoa,,GB", 1],
    'districts' => ['districts', fn ($t) => "name,local_name,code,state_id\nKollam,,KLM,{$t->state->id}\nKollam ,,KL2,{$t->state->id}", 1],
    'cities'    => ['cities', fn ($t) => "name,local_name,code,district_id\nAgali,,,{$t->district->id}\nAGALI,,,{$t->district->id}", 1],
    'stations'  => ['stations', function ($t) {
        $other = City::create(['name' => 'Agali', 'district_id' => $t->district->id]);

        return "name,local_name,city_id\nBus Stand,,{$t->city->id}\nBus Stand,,{$other->id}\nbus stand,,{$t->city->id}";
    }, 2],
]);

test('a removed station can be imported again', function () {
    Station::create(['name' => 'Bus Stand', 'city_id' => $this->city->id])->delete();

    expect(previewRows($this, 'stations', "name,local_name,city_id\nBus Stand,,{$this->city->id}")[0])->toHaveCount(1);
});

test('a CSV UTF-8 file from Excel is read', function () {
    [$valid, $invalid] = previewRows($this, 'stations', "\xEF\xBB\xBFname,local_name,city_id\r\nBus Stand,ബസ് സ്റ്റാൻഡ്,{$this->city->id}\r\n");

    expect($invalid)->toBeEmpty()->and($valid[0])->toMatchArray(['name' => 'Bus Stand', 'local_name' => 'ബസ് സ്റ്റാൻഡ്']);
});

test('a stop inside another station does not block the same name in the city', function () {
    $hub = Station::create(['name' => 'Bus Stand', 'city_id' => $this->city->id]);
    Station::forceCreate(['name' => 'East Gate', 'city_id' => $this->city->id, 'parent_id' => $hub->id]);

    [$valid, $invalid] = previewRows($this, 'stations', "name,local_name,city_id\nEast Gate,,{$this->city->id}\nBus Stand,,{$this->city->id}");

    expect($valid)->toHaveCount(1)->and($valid[0]['name'])->toBe('East Gate')
        ->and($invalid)->toHaveCount(1)->and($invalid[0]['errors'])->toBe(['This name is already saved.']);
});

test('the same city name is fine in another district', function () {
    $other = District::create(['name' => 'Thrissur', 'code' => 'TSR', 'state_id' => $this->state->id]);

    expect(previewRows($this, 'cities', "name,local_name,code,district_id\nMannarkkad,,,{$other->id}")[0])->toHaveCount(1)
        ->and(previewRows($this, 'cities', "name,local_name,code,district_id\nMannarkkad,,,{$this->district->id}")[0])->toBeEmpty();
});
