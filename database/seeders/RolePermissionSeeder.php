<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'users.restore',
            'users.suspend',
            'roles.view',
            'roles.manage',
            'subscriptions.view',
            'subscriptions.manage',
            'series.view',
            'series.manage',
            'episodes.view',
            'episodes.manage',
            'categories.manage',
            'banners.manage',
            'comments.moderate',
            'reports.view',
            'notifications.manage',
            'settings.manage',
            'audit.view',
            'analytics.view',
            'bunny.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        $superAdmin = Role::findOrCreate('super_admin');
        $admin = Role::findOrCreate('admin');
        $user = Role::findOrCreate('user');

        $superAdmin->syncPermissions(Permission::all());

        $admin->syncPermissions([
            'users.view',
            'users.create',
            'users.update',
            'users.suspend',
            'roles.view',
            'subscriptions.view',
            'subscriptions.manage',
            'series.view',
            'series.manage',
            'episodes.view',
            'episodes.manage',
            'categories.manage',
            'banners.manage',
            'comments.moderate',
            'reports.view',
            'audit.view',
            'analytics.view',
            'bunny.manage',
        ]);

        $user->syncPermissions([]);
    }
}
