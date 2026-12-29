<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessBranchTest extends TestCase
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
            'branch' => ['name' => 'HQ', 'code' => 'HQ'],
        ])->assertCreated();
        return User::where('email', 'admin@royal.test')->firstOrFail();
    }

    public function test_admin_can_update_business_settings_and_manage_branches(): void
    {
        $admin = $this->setupAdmin();
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/business-settings')->assertOk()->assertJsonPath('data.business_name', 'Royal Logistics');

        $this->putJson('/api/v1/business-settings', [
            'business_name' => 'Royal Delivery',
            'phones' => ['09111111111'],
            'emails' => ['ops@royal.test'],
            'currency_code' => 'MMK',
            'timezone' => 'Asia/Yangon',
            'settings' => ['cod_enabled' => true],
        ])->assertOk()->assertJsonPath('data.business_name', 'Royal Delivery');

        $create = $this->postJson('/api/v1/branches', [
            'code' => 'MDY',
            'name' => 'Mandalay Branch',
            'phone' => '09222222222',
            'latitude' => 21.9588,
            'longitude' => 96.0891,
        ])->assertCreated()->assertJsonPath('data.code', 'MDY');

        $branchId = $create->json('data.id');
        $this->putJson('/api/v1/branches/'.$branchId, ['name' => 'Mandalay Main'])->assertOk()->assertJsonPath('data.name', 'Mandalay Main');
        $this->deleteJson('/api/v1/branches/'.$branchId)->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->postJson('/api/v1/branches/'.$branchId.'/activate')->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_manager_is_scoped_to_own_branch_for_users_and_branches(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $other = Branch::create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);

        $managerRole = Role::where('name', 'manager')->firstOrFail();
        $manager = User::factory()->create(['branch_id' => $hq->id, 'status' => 'active']);
        $manager->roles()->sync([$managerRole->id]);

        $hqUser = User::factory()->create(['branch_id' => $hq->id, 'name' => 'HQ Staff']);
        $otherUser = User::factory()->create(['branch_id' => $other->id, 'name' => 'Other Staff']);

        Sanctum::actingAs($manager);

        $branches = $this->getJson('/api/v1/branches')->assertOk()->json('data');
        $this->assertCount(1, $branches);
        $this->assertSame('HQ', $branches[0]['code']);

        $this->getJson('/api/v1/branches/'.$other->id)->assertStatus(403);

        $users = $this->getJson('/api/v1/users')->assertOk()->json('data');
        $ids = collect($users)->pluck('id')->all();
        $this->assertContains($hqUser->id, $ids);
        $this->assertContains($manager->id, $ids);
        $this->assertNotContains($otherUser->id, $ids);

        $this->getJson('/api/v1/users/'.$otherUser->id)->assertStatus(403);

        // No business settings permission for manager by default
        $this->getJson('/api/v1/business-settings')->assertStatus(403);
    }
}
