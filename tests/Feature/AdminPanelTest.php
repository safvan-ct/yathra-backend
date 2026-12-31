<?php

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Staff;
use App\Models\Suggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function panelStaff(string $role, string $email): Staff
{
    $staff = Staff::create(['name' => ucfirst($role) . ' Person', 'email' => $email, 'password' => Hash::make('secret123'), 'is_active' => true]);
    $staff->roles()->attach(Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)])->id);

    return $staff;
}

beforeEach(fn () => Cache::flush());

test('dashboard shows work to do, network, activity and health for admins', function () {
    $admin = panelStaff('admin', 'admin@yathra.test');

    $this->actingAs($admin, 'staff')->get('/backend/dashboard')
        ->assertOk()
        ->assertSee('y-page-head', false)
        ->assertSee('Work to do')
        ->assertSee('Transit network')
        ->assertSee('Recent activity')
        ->assertSee('System health')
        ->assertSee('Admin Person');
});

test('dashboard hides the health card from staff without admin or developer role', function () {
    $staff = panelStaff('operator', 'ops@yathra.test');

    $this->actingAs($staff, 'staff')->get('/backend/dashboard')
        ->assertOk()
        ->assertSee('Work to do')
        ->assertDontSee('API and database, last 24 hours')
        ->assertDontSee(route('backend.monitoring.index'), false);
});

test('dashboard counts pending suggestions and lists recent changes', function () {
    $admin = panelStaff('admin', 'admin@yathra.test');
    $user  = User::create(['phone' => '9876543210', 'pin' => Hash::make('1234'), 'is_active' => true]);

    Suggestion::forceCreate([
        'user_id' => $user->id, 'suggestable_type' => 'App\\Models\\Station', 'proposed_for' => 'Stop',
        'proposed_data' => ['name' => 'Test stop'], 'status' => 'Pending', 'type' => 'new_entry',
    ]);

    $log = ActivityLog::latest('id')->first(); // Staff/User creation is audited
    expect($log)->not->toBeNull();

    $this->actingAs($admin, 'staff')->get('/backend/dashboard')
        ->assertOk()
        ->assertSee('Suggestions waiting for review')
        ->assertSee(route('backend.activity-logs.show', $log->id), false);

    // detail view renders the before/after table
    $this->actingAs($admin, 'staff')->get(route('backend.activity-logs.show', $log->id))
        ->assertOk()
        ->assertSee('What changed')
        ->assertSee('y-diff', false);
});

test('every admin list page renders with the shared page head and active menu item', function (string $path, string $title) {
    $admin = panelStaff('admin', 'admin@yathra.test');

    $html = $this->actingAs($admin, 'staff')->get($path)->assertOk()->getContent();

    expect($html)->toContain('y-page-head')
        ->and($html)->toContain($title)
        ->and($html)->toMatch('/pc-item[^"]*active/');
})->with([
    ['/backend/states', 'States'],
    ['/backend/districts', 'Districts'],
    ['/backend/cities', 'Cities'],
    ['/backend/stations', 'Stations'],
    ['/backend/transit-routes', 'Routes'],
    ['/backend/operators', 'Operators'],
    ['/backend/operators/create', 'New operator'],
    ['/backend/depots/create', 'New depot'],
    ['/backend/depots', 'Depots'],
    ['/backend/buses', 'Buses'],
    ['/backend/customers', 'Customers'],
    ['/backend/removed', 'Removed buses'],
    ['/backend/staffs', 'Staff'],
    ['/backend/roles', 'Roles'],
    ['/backend/permissions', 'Permissions'],
    ['/backend/activity-logs', 'Activity'],
    ['/backend/suggestions', 'Suggestion'],
    ['/backend/monitoring', 'System Health'],
]);

test('login page has no pre-filled credentials', function () {
    $this->get('/backend/login')
        ->assertOk()
        ->assertDontSee('dev@1234')
        ->assertDontSee('value="dev@yathra.com"', false);
});

test('stations load without a search term (panel datatable and public API)', function () {
    $admin = panelStaff('admin', 'admin@yathra.test');

    $this->actingAs($admin, 'staff')
        ->getJson(route('backend.stations.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
        ->assertOk()
        ->assertJsonStructure(['data', 'recordsTotal']);

    $this->getJson('/api/v1/stations')->assertOk()->assertJsonPath('status', true);
});

function routeStations(): array
{
    $state    = \App\Models\State::forceCreate(['name' => 'Kerala', 'code' => 'KL']);
    $district = \App\Models\District::forceCreate(['state_id' => $state->id, 'name' => 'Ernakulam', 'code' => 'EKM']);
    $city     = \App\Models\City::forceCreate(['district_id' => $district->id, 'name' => 'Kochi', 'code' => 'KCH']);

    return [
        \App\Models\Station::forceCreate(['city_id' => $city->id, 'name' => 'Vyttila Hub', 'is_active' => true]),
        \App\Models\Station::forceCreate(['city_id' => $city->id, 'name' => 'Aluva Stand', 'is_active' => true]),
    ];
}

test('route editor is a full page: create, save, edit', function () {
    $admin = panelStaff('admin', 'admin@yathra.test');
    [$a, $b] = routeStations();

    $this->actingAs($admin, 'staff')->get(route('backend.transit-routes.create'))
        ->assertOk()
        ->assertSee('Add route')
        ->assertSee('Create route')
        ->assertSee('y-form-actions', false);

    $payload = [
        'origin_id' => $a->id, 'destination_id' => $b->id, 'variant' => 'DIRECT', 'distance' => 18.5,
        'nodes' => [
            ['station_id' => $a->id, 'stop_sequence' => 1, 'distance_from_origin' => 0, 'is_active' => 1],
            ['station_id' => $b->id, 'stop_sequence' => 2, 'distance_from_origin' => 18.5, 'is_active' => 1],
        ],
    ];

    $this->actingAs($admin, 'staff')->postJson(route('backend.transit-routes.store'), $payload)
        ->assertOk()
        ->assertJsonPath('redirect', route('backend.transit-routes.index'));

    $route = \App\Models\TransitRoute::firstOrFail();

    $this->actingAs($admin, 'staff')->get(route('backend.transit-routes.edit', $route->id))
        ->assertOk()
        ->assertSee('Edit route: Vyttila Hub → Aluva Stand')
        ->assertSee('Aluva Stand (Kochi)')
        ->assertSee('Save changes');

    $this->actingAs($admin, 'staff')->get(route('backend.transit-routes.index'))
        ->assertSee(route('backend.transit-routes.create'), false);

    $this->actingAs($admin, 'staff')->get('/backend/transit-routes/999999/edit')->assertNotFound();
});

test('route editor can import stops from another route', function () {
    $admin = panelStaff('admin', 'admin@yathra.test');
    [$a, $b] = routeStations();

    $route = app(\App\Services\TransitRouteService::class)->create([
        'origin_id' => $a->id, 'destination_id' => $b->id, 'variant' => 'DIRECT', 'distance' => 18.5,
        'nodes' => [
            ['station_id' => $a->id, 'stop_sequence' => 1, 'distance_from_origin' => 0, 'is_active' => 1],
            ['station_id' => $b->id, 'stop_sequence' => 2, 'distance_from_origin' => 18.5, 'is_active' => 1],
        ],
    ]);

    // search finds it by origin name (and can exclude the route being edited)
    $this->actingAs($admin, 'staff')->getJson(route('backend.transit-routes.search', ['q' => 'Vytt']))
        ->assertOk()
        ->assertJsonPath('0.value', $route->id)
        ->assertJsonPath('0.label', 'Vyttila Hub → Aluva Stand · DIRECT · 2 stops');
    $this->actingAs($admin, 'staff')->getJson(route('backend.transit-routes.search', ['q' => 'Vytt', 'exclude' => $route->id]))
        ->assertOk()->assertJsonCount(0);

    // its stops come back in order with labels and distances
    $this->actingAs($admin, 'staff')->getJson(route('backend.transit-routes.stops', $route->id))
        ->assertOk()
        ->assertJsonPath('stops.0.label', 'Vyttila Hub (Kochi)')
        ->assertJsonPath('stops.1.station_id', $b->id)
        ->assertJsonPath('stops.1.distance', 18.5);

    $this->actingAs($admin, 'staff')->get(route('backend.transit-routes.create'))->assertSee('Import stops');
    $this->actingAs($admin, 'staff')->getJson('/backend/transit-routes/999999/stops')->assertNotFound();
});

test('staff, roles and permissions are for admin and developer only', function (string $role, int $status) {
    $staff = panelStaff($role, "{$role}@yathra.test");

    foreach (['/backend/staffs', '/backend/staffs/datatable', '/backend/roles', '/backend/permissions'] as $path) {
        $this->actingAs($staff, 'staff')->get($path)->assertStatus($status);
    }

    // Without admin or developer, they can't create an admin account for themselves either.
    if ($status === 403) {
        $this->actingAs($staff, 'staff')->postJson('/backend/staffs', [
            'name' => 'Sneaky', 'email' => 'sneaky@yathra.test', 'password' => 'secret123',
            'roles' => [Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin'])->id],
        ])->assertForbidden();
        expect(Staff::where('email', 'sneaky@yathra.test')->exists())->toBeFalse();
    }
})->with([
    'admin'     => ['admin', 200],
    'developer' => ['developer', 200],
    'staff'     => ['staff', 403],
]);

test('activity logs are for admin and developer only', function (string $role, int $status) {
    $staff = panelStaff($role, "{$role}@yathra.test");

    $this->actingAs($staff, 'staff')->get('/backend/activity-logs')->assertStatus($status);
})->with([
    'admin'     => ['admin', 200],
    'developer' => ['developer', 200],
    'staff'     => ['staff', 403],
]);

test('transit data and the suggestion hub need an active role', function () {
    $staff  = panelStaff('staff', 'staff@yathra.test');
    $noRole = Staff::create(['name' => 'No Role', 'email' => 'none@yathra.test', 'password' => Hash::make('secret123'), 'is_active' => true]);

    foreach (['/backend/stations', '/backend/transit-routes', '/backend/buses', '/backend/suggestions'] as $path) {
        $this->actingAs($staff, 'staff')->get($path)->assertOk();
        $this->actingAs($noRole, 'staff')->get($path)->assertForbidden();
    }

    // Dashboard and profile stay open to any staff login.
    $this->actingAs($noRole, 'staff')->get('/backend/dashboard')->assertOk();
    $this->actingAs($noRole, 'staff')->get('/backend/profile')->assertOk();
});

test('the sidebar only shows pages the staff member can open', function () {
    $html = $this->actingAs(panelStaff('staff', 'staff@yathra.test'), 'staff')->get('/backend/dashboard')->assertOk()->getContent();

    expect($html)->toContain(route('backend.stations.index'))
        ->and($html)->not->toContain(route('backend.staffs.index'))
        ->and($html)->not->toContain(route('backend.activity-logs.index'))
        ->and($html)->not->toContain('>Administration<');

    $admin = $this->actingAs(panelStaff('admin', 'admin@yathra.test'), 'staff')->get('/backend/dashboard')->getContent();
    expect($admin)->toContain(route('backend.staffs.index'))->and($admin)->toContain(route('backend.activity-logs.index'));
});

test('dashboard and system health open again from the cache', function () {
    config(['cache.default' => 'database']); // the array cache keeps objects as they are, the real one does not
    $admin = panelStaff('admin', 'admin@yathra.test');
    $user  = User::create(['phone' => '9876543210', 'pin' => Hash::make('1234'), 'is_active' => true]);
    Suggestion::forceCreate([
        'user_id' => $user->id, 'suggestable_type' => 'App\\Models\\Station', 'proposed_for' => 'Stop',
        'proposed_data' => ['name' => 'Test stop'], 'status' => 'Pending', 'type' => 'new_entry',
    ]);
    App\Models\SecurityEvent::forceCreate(['type' => 'failed_login', 'ip_address' => '10.0.0.1', 'created_at' => now()]);

    foreach (['/backend/dashboard', route('backend.monitoring.index')] as $page) {
        $this->actingAs($admin, 'staff')->get($page)->assertOk();
        $this->actingAs($admin, 'staff')->get($page)->assertOk(); // from the cache
    }
});
