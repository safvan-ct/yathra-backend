<?php
namespace Database\Seeders;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PermissionSeeder::class,
            RolePermissionSeeder::class,
        ]);

        // These passwords are in the code: never create the accounts on a real server.
        if (app()->isLocal()) {
            User::create(['name' => 'Safvan CT', 'phone' => '7560838394', 'pin' => '1234']);
            $dev = Staff::create(['name' => 'dev', 'email' => 'dev@yathra.com', 'password' => 'dev@1234']);
            // Without a role the account cannot use role-protected pages (e.g. System Health).
            $dev->roles()->attach(\App\Models\Role::where('name', 'developer')->value('id'));
        }

        $this->call([
            StateSeeder::class,
            DistrictSeeder::class,
            CitySeeder::class,
            StationSeeder::class,
            TransitRouteSeeder::class,
            OperatorSeeder::class,
            BusSeeder::class,
            TripSeeder::class,
        ]);
    }
}
