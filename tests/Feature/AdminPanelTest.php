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
    ['/backend/buses', 'Buses'],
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
