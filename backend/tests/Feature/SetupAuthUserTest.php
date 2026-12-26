<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SetupAuthUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_setup_creates_admin_and_locks_setup(): void
    {
        $this->seed(RbacSeeder::class);

        $payload = [
            'business' => [
                'name' => 'Royal Logistics',
                'phone' => '09123456789',
                'email' => 'info@royal.test',
                'address' => 'Yangon',
                'currency_code' => 'MMK',
                'timezone' => 'Asia/Yangon',
            ],
            'admin' => [
                'name' => 'Owner Admin',
                'email' => 'admin@royal.test',
                'username' => 'owner',
                'phone' => '09999999999',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ],
            'branch' => [
                'name' => 'Main Branch',
                'code' => 'HQ',
                'address' => 'Main Office',
            ],
        ];

        $response = $this->postJson('/api/v1/setup/initial', $payload);
        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.admin.email', 'admin@royal.test')
            ->assertJsonPath('data.business_setting.business_name', 'Royal Logistics');

        $this->assertDatabaseHas('users', ['email' => 'admin@royal.test', 'status' => 'active']);
        $this->assertDatabaseHas('business_settings', ['business_name' => 'Royal Logistics']);
        $this->assertNotNull(BusinessSetting::query()->first()->setup_completed_at);

        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $this->assertDatabaseHas('user_roles', ['role_id' => $adminRole->id]);

        $second = $this->postJson('/api/v1/setup/initial', $payload);
        $second->assertStatus(422);
    }

    public function test_login_me_logout_and_user_management_flow(): void
    {
        $this->seed(RbacSeeder::class);

        $setup = $this->postJson('/api/v1/setup/initial', [
            'business' => ['name' => 'Royal Logistics'],
            'admin' => [
                'name' => 'Owner Admin',
                'email' => 'admin@royal.test',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ],
            'branch' => ['name' => 'Main', 'code' => 'HQ'],
        ])->assertCreated();

        $token = $setup->json('data.token');

        $me = $this->withToken($token)->getJson('/api/v1/auth/me');
        $me->assertOk()->assertJsonPath('data.email', 'admin@royal.test');

        $create = $this->withToken($token)->postJson('/api/v1/users', [
            'name' => 'Staff One',
            'email' => 'staff@royal.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'status' => 'active',
            'role_ids' => [Role::where('name', 'delivery_staff')->value('id')],
        ]);
        $create->assertCreated()->assertJsonPath('data.email', 'staff@royal.test');
        $userId = $create->json('data.id');

        $list = $this->withToken($token)->getJson('/api/v1/users?search=staff');
        $list->assertOk()->assertJsonPath('success', true);

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => 'staff@royal.test',
            'password' => 'Password123!',
            'device_name' => 'test',
        ]);
        $login->assertOk()->assertJsonPath('data.user.email', 'staff@royal.test');

        // Permission enforcement: delivery staff must not access user management.
        $staff = User::where('email', 'staff@royal.test')->firstOrFail();
        Sanctum::actingAs($staff);
        $forbidden = $this->postJson('/api/v1/users', [
            'name' => 'X', 'email' => 'x@royal.test', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'
        ]);
        $forbidden->assertStatus(403);

        // Admin can deactivate user; inactive user cannot login.
        Sanctum::actingAs(User::where('email', 'admin@royal.test')->firstOrFail());
        $deactivate = $this->deleteJson('/api/v1/users/'.$userId);
        $deactivate->assertOk()->assertJsonPath('data.status', 'inactive');

        $inactiveLogin = $this->postJson('/api/v1/auth/login', [
            'login' => 'staff@royal.test',
            'password' => 'Password123!',
        ]);
        $inactiveLogin->assertStatus(422);

        $logout = $this->postJson('/api/v1/auth/logout');
        $logout->assertOk()->assertJsonPath('success', true);
    }
}
