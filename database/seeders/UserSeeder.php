<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('auth.initial_admin.email');
        $password = config('auth.initial_admin.password');

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! is_string($password) || strlen($password) < 12) {
            throw new \InvalidArgumentException(
                'Set INITIAL_ADMIN_EMAIL and INITIAL_ADMIN_PASSWORD (12 or more characters).'
            );
        }

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        $role = Role::findByName('admin', 'web');
        DB::transaction(function () use ($email, $password, $role): void {
            $user = User::create([
                'first_name' => 'Admin',
                'last_name' => 'User',
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now(),
                'terms_accepted_at' => now(),
                'is_profile_selected' => true,
            ]);

            $user->assignRole($role);
        });
    }
}
