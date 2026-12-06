<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $superAdmin = User::query()->updateOrCreate(
            ['email' => 'superadmin@myandrama.local'],
            [
                'name' => 'Super Admin',
                'username' => 'superadmin',
                'password' => 'Password123!',
                'locale' => 'en',
                'status' => AccountStatus::Active,
                'email_verified_at' => now(),
            ],
        );
        $superAdmin->syncRoles(['super_admin']);

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@myandrama.local'],
            [
                'name' => 'Admin',
                'username' => 'admin',
                'password' => 'Password123!',
                'locale' => 'en',
                'status' => AccountStatus::Active,
                'email_verified_at' => now(),
            ],
        );
        $admin->syncRoles(['admin']);

        $user = User::query()->updateOrCreate(
            ['email' => 'user@myandrama.local'],
            [
                'name' => 'Demo User',
                'username' => 'demouser',
                'password' => 'Password123!',
                'locale' => 'my',
                'status' => AccountStatus::Active,
                'email_verified_at' => now(),
            ],
        );
        $user->syncRoles(['user']);
    }
}
