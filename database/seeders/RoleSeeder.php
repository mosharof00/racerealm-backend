<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Web Roles (Inertia / Session Based)
        |--------------------------------------------------------------------------
        */

        Role::firstOrCreate([
            'name' => 'super-admin',
            'guard_name' => 'web',
        ]);

        Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);

        /*
        |--------------------------------------------------------------------------
        | API Roles (Flutter / Token Based)
        |--------------------------------------------------------------------------
        */

        Role::firstOrCreate([
            'name' => 'organizer',
            'guard_name' => 'api',
        ]);

        Role::firstOrCreate([
            'name' => 'participant',
            'guard_name' => 'api',
        ]);
    }

}




