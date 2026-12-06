<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUserApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_list_users(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        User::factory()->count(2)->create()->each->assignRole('user');

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data', 'meta' => ['total']]);
    }

    public function test_normal_user_cannot_list_users(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_admin_can_suspend_and_activate_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('user');

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/users/'.$target->uuid.'/suspend')
            ->assertOk()
            ->assertJsonPath('data.status', AccountStatus::Suspended->value);

        $this->postJson('/api/v1/admin/users/'.$target->uuid.'/activate')
            ->assertOk()
            ->assertJsonPath('data.status', AccountStatus::Active->value);
    }

    public function test_admin_can_reset_user_password(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('user');

        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/users/'.$target->uuid.'/reset-password')
            ->assertOk()
            ->assertJsonStructure(['data' => ['user', 'temporary_password']]);

        $this->postJson('/api/v1/admin/users/'.$target->uuid.'/reset-password', [
            'password' => 'NewSecurePass1!',
        ])
            ->assertOk()
            ->assertJsonPath('data.temporary_password', null);

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check(
            'NewSecurePass1!',
            $target->fresh()->password,
        ));
    }

    public function test_super_admin_can_view_roles(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        Sanctum::actingAs($superAdmin);

        $this->getJson('/api/v1/admin/roles')
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
