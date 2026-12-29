<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Delivery;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeliveryDutyTest extends TestCase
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

    private function userWithRole(Branch $branch, string $roleName, string $name): User
    {
        $user = User::factory()->create(['branch_id' => $branch->id, 'name' => $name, 'status' => 'active']);
        $user->roles()->sync([Role::where('name', $roleName)->firstOrFail()->id]);
        return $user;
    }

    private function processingParcel(Branch $branch, string $tracking): Parcel
    {
        $receiver = Customer::query()->create(['name' => 'Receiver ' . $tracking, 'phone' => '09999999999']);
        $address = CustomerAddress::query()->create([
            'customer_id' => $receiver->id, 'address_line' => 'Drop point', 'type' => 'receiver',
        ]);
        return Parcel::query()->create([
            'tracking_number' => $tracking,
            'branch_id' => $branch->id,
            'sender_customer_id' => $receiver->id,
            'receiver_customer_id' => $receiver->id,
            'receiver_address_id' => $address->id,
            'delivery_fee' => 1500,
            'cod_amount' => 5000,
            'status' => 'processing',
        ]);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/deliveries')->assertUnauthorized();
        $this->getJson('/api/v1/duty-sessions')->assertUnauthorized();
    }

    public function test_admin_and_staff_can_complete_full_delivery_and_duty_lifecycle(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $parcel = $this->processingParcel($hq, 'DEL-P1');
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver One');

        Sanctum::actingAs($staff);
        $duty = $this->postJson('/api/v1/duty-sessions/start', ['start_lat' => 16.8, 'start_lng' => 96.15])
            ->assertCreated()->assertJsonPath('data.status', 'active');
        $dutyId = $duty->json('data.id');
        $this->postJson('/api/v1/duty-sessions/start')->assertStatus(422)->assertJsonValidationErrors('duty');

        Sanctum::actingAs($admin);
        $created = $this->postJson('/api/v1/deliveries', ['parcel_id' => $parcel->id])
            ->assertCreated()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.delivery_fee', '1500.00')
            ->assertJsonPath('data.cod_amount', '5000.00');
        $id = $created->json('data.id');
        $this->assertSame($parcel->receiver_address_id, $created->json('data.delivery_address_id'));

        $this->postJson('/api/v1/deliveries/'.$id.'/start')->assertStatus(422)->assertJsonValidationErrors('status');
        $this->postJson('/api/v1/deliveries/'.$id.'/assign', ['assigned_to' => $staff->id])
            ->assertOk()->assertJsonPath('data.status', 'assigned');
        $this->getJson('/api/v1/deliveries/'.$id.'/assignments')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson('/api/v1/deliveries/'.$id.'/start')->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->assertDatabaseHas('parcels', ['id' => $parcel->id, 'status' => 'out_for_delivery']);
        $this->assertDatabaseHas('parcel_status_histories', [
            'parcel_id' => $parcel->id, 'from_status' => 'processing', 'to_status' => 'out_for_delivery',
        ]);

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/duty-sessions/'.$dutyId.'/end')->assertStatus(422)->assertJsonValidationErrors('duty');
        $this->postJson('/api/v1/deliveries/'.$id.'/complete', ['proof_photo_path' => 'proof/1.jpg'])
            ->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->assertDatabaseHas('parcels', ['id' => $parcel->id, 'status' => 'delivered']);
        $ended = $this->postJson('/api/v1/duty-sessions/'.$dutyId.'/end', ['end_lat' => 16.9, 'end_lng' => 96.16])
            ->assertOk()->assertJsonPath('data.status', 'ended');
        $this->assertNotNull($ended->json('data.ended_at'));

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/deliveries', ['parcel_id' => $parcel->id])->assertStatus(422)->assertJsonValidationErrors('parcel_id');
        foreach (['duty.start', 'duty.end', 'deliveries.create', 'deliveries.assign', 'deliveries.start', 'deliveries.complete'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action]);
        }
    }

    public function test_fail_return_cancel_and_delete_rules(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver Two');
        $parcel = $this->processingParcel($hq, 'DEL-P2');

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/duty-sessions/start')->assertCreated();

        Sanctum::actingAs($admin);
        $id = $this->postJson('/api/v1/deliveries', ['parcel_id' => $parcel->id])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/deliveries/'.$id.'/assign', ['assigned_to' => $staff->id])->assertOk();
        $this->postJson('/api/v1/deliveries/'.$id.'/start')->assertOk();

        $this->postJson('/api/v1/deliveries/'.$id.'/fail', [])->assertUnprocessable()->assertJsonValidationErrors('failure_reason');
        $this->postJson('/api/v1/deliveries/'.$id.'/fail', ['failure_reason' => 'Receiver unavailable'])
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertDatabaseHas('parcels', ['id' => $parcel->id, 'status' => 'failed']);
        $this->postJson('/api/v1/deliveries/'.$id.'/return')
            ->assertOk()->assertJsonPath('data.status', 'returned');
        $this->assertDatabaseHas('parcels', ['id' => $parcel->id, 'status' => 'returned']);

        $parcel2 = $this->processingParcel($hq, 'DEL-P3');
        $id2 = $this->postJson('/api/v1/deliveries', ['parcel_id' => $parcel2->id])->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/deliveries/'.$id)->assertStatus(422);
        $this->postJson('/api/v1/deliveries/'.$id2.'/cancel', ['reason' => 'Customer cancelled'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->deleteJson('/api/v1/deliveries/'.$id2)->assertOk();
        $this->assertSoftDeleted('deliveries', ['id' => $id2]);
    }

    public function test_branch_scope_and_dynamic_permissions(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $hqManager = $this->userWithRole($hq, 'manager', 'HQ Manager');
        $mdyManager = $this->userWithRole($mdy, 'manager', 'MDY Manager');
        $hqStaff = $this->userWithRole($hq, 'delivery_staff', 'HQ Driver');
        $mdyStaff = $this->userWithRole($mdy, 'delivery_staff', 'MDY Driver');
        $hqParcel = $this->processingParcel($hq, 'SCOPE-D1');
        $mdyParcel = $this->processingParcel($mdy, 'SCOPE-D2');

        Sanctum::actingAs($admin);
        $deliveryId = $this->postJson('/api/v1/deliveries', ['parcel_id' => $hqParcel->id])
            ->assertCreated()->json('data.id');
        $mdyDeliveryId = $this->postJson('/api/v1/deliveries', ['parcel_id' => $mdyParcel->id])
            ->assertCreated()->json('data.id');

        Sanctum::actingAs($hqManager);
        $this->getJson('/api/v1/deliveries')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/deliveries/'.$mdyDeliveryId)->assertForbidden();
        $this->postJson('/api/v1/deliveries/'.$deliveryId.'/assign', ['assigned_to' => $mdyStaff->id])
            ->assertForbidden();
        $this->postJson('/api/v1/deliveries/'.$deliveryId.'/assign', ['assigned_to' => $hqStaff->id])->assertOk();
        $this->deleteJson('/api/v1/deliveries/'.$deliveryId)->assertForbidden();

        Sanctum::actingAs($mdyManager);
        $this->getJson('/api/v1/deliveries')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/deliveries/'.$deliveryId)->assertForbidden();

        Sanctum::actingAs($hqStaff);
        $this->getJson('/api/v1/deliveries')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/deliveries', ['parcel_id' => $hqParcel->id])->assertForbidden();
        $this->postJson('/api/v1/deliveries/'.$deliveryId.'/assign', ['assigned_to' => $hqStaff->id])->assertForbidden();

        // Duty visibility: manager sees branch duty, staff sees only own.
        $hqStaffDuty = $this->postJson('/api/v1/duty-sessions/start')->assertCreated()->json('data.id');
        Sanctum::actingAs($mdyStaff);
        $mdyStaffDuty = $this->postJson('/api/v1/duty-sessions/start')->assertCreated()->json('data.id');
        $this->getJson('/api/v1/duty-sessions')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/duty-sessions/'.$hqStaffDuty)->assertForbidden();

        Sanctum::actingAs($hqManager);
        $duties = collect($this->getJson('/api/v1/duty-sessions')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($hqStaffDuty, $duties);
        $this->assertNotContains($mdyStaffDuty, $duties);
        $this->postJson('/api/v1/duty-sessions/'.$mdyStaffDuty.'/end')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/duty-sessions')->assertOk()->assertJsonCount(2, 'data');
    }
}
