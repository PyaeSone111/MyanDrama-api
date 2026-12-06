<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_user_can_register_and_receive_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Maung Maung',
            'username' => 'maungmaung',
            'email' => 'maung@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'locale' => 'my',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'maung@example.com')
            ->assertJsonStructure(['data' => ['token', 'user' => ['uuid', 'roles']]]);

        $this->assertDatabaseHas('users', [
            'email' => 'maung@example.com',
            'username' => 'maungmaung',
        ]);
    }

    public function test_user_can_login(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'Password123!',
        ]);
        $user->assignRole('user');

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'login@example.com',
            'password' => 'Password123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'login@example.com');
    }

    public function test_suspended_user_cannot_login(): void
    {
        $user = User::factory()->suspended()->create([
            'email' => 'suspended@example.com',
            'password' => 'Password123!',
        ]);
        $user->assignRole('user');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'suspended@example.com',
            'password' => 'Password123!',
        ])->assertStatus(422);
    }

    public function test_authenticated_user_can_view_me(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.uuid', $user->uuid);
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->create([
            'password' => 'Password123!',
        ]);
        $user->assignRole('user');

        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'Password123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();
    }

    public function test_normal_user_cannot_access_admin_login_area_as_admin(): void
    {
        $user = User::factory()->create([
            'email' => 'normal@example.com',
            'password' => 'Password123!',
        ]);
        $user->assignRole('user');

        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'normal@example.com',
            'password' => 'Password123!',
        ])->assertStatus(422);
    }
}
