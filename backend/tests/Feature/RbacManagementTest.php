<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RbacManagementTest extends TestCase
{
    use RefreshDatabase;

    private function setupAdmin(): User
    {
        $this->seed(RbacSeeder::class);
        $this->postJson('/api/v1/setup/initial', [
            'business' => ['name' => 'Royal Logistics'],
            'admin' => [
                'name' => 'Owner Admin',
                'email' => 'admin@royal.test',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ],
        ])->assertCreated();

        return User::where('email', 'admin@royal.test')->firstOrFail();
    }

    public function test_admin_can_manage_roles_permissions_and_assignments(): void
    {
        $admin = $this->setupAdmin();
        Sanctum::actingAs($admin);

        // Create permission
        $perm = $this->postJson('/api/v1/permissions', [
            'module' => 'audit',
            'action' => 'export',
            'display_name' => 'Audit Export',
        ])->assertCreated()->json('data');
        $this->assertDatabaseHas('permissions', ['name' => 'audit.export']);

        // Create role with permissions
        $p1 = Permission::where('name', 'users.view')->value('id');
        $roleRes = $this->postJson('/api/v1/roles', [
            'name' => 'support',
            'display_name' => 'Support',
            'description' => 'Support role',
            'permission_ids' => [$p1, $perm['id']],
        ])->assertCreated();
        $roleId = $roleRes->json('data.id');
        $this->assertDatabaseHas('roles', ['name' => 'support', 'is_system_default' => false]);

        // Update role and sync permissions
        $this->putJson('/api/v1/roles/'.$roleId, [
            'display_name' => 'Support Team',
            'permission_ids' => [$p1],
        ])->assertOk()->assertJsonPath('data.display_name', 'Support Team');

        $this->putJson('/api/v1/roles/'.$roleId.'/permissions', [
            'permission_ids' => [$p1, $perm['id']],
        ])->assertOk();
        $this->assertDatabaseHas('role_permissions', ['role_id' => $roleId, 'permission_id' => $perm['id']]);

        // Assign role to user
        $user = User::factory()->create(['email' => 'staff2@royal.test']);
        $this->putJson('/api/v1/users/'.$user->id.'/roles', [
            'role_ids' => [$roleId],
        ])->assertOk();
        $this->assertDatabaseHas('user_roles', ['user_id' => $user->id, 'role_id' => $roleId]);

        // User-specific deny override takes precedence
        $this->putJson('/api/v1/users/'.$user->id.'/permissions', [
            'permissions' => [
                ['permission_id' => $p1, 'effect' => 'deny'],
            ],
        ])->assertOk();
        $this->assertDatabaseHas('user_permissions', ['user_id' => $user->id, 'permission_id' => $p1, 'effect' => 'deny']);

        $user->refresh();
        $this->assertFalse(app(\App\Services\Auth\PermissionService::class)->userHasPermission($user, 'users.view'));
    }

    public function test_system_default_role_cannot_be_deleted_and_rbac_routes_are_protected(): void
    {
        $admin = $this->setupAdmin();
        Sanctum::actingAs($admin);

        $adminRole = Role::where('name', 'admin')->firstOrFail();
        $this->deleteJson('/api/v1/roles/'.$adminRole->id)->assertStatus(422);

        $staff = User::factory()->create();
        $staff->roles()->sync([Role::where('name', 'delivery_staff')->value('id')]);
        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/roles')->assertStatus(403);
        $this->getJson('/api/v1/permissions')->assertStatus(403);
        $this->postJson('/api/v1/roles', ['name' => 'x', 'display_name' => 'X'])->assertStatus(403);
    }
}
