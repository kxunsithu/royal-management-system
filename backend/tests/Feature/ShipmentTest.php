<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentTest extends TestCase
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

    private function processingParcel(Branch $branch, string $tracking): Parcel
    {
        $customer = Customer::query()->create(['name' => 'Customer ' . $tracking]);
        return Parcel::query()->create([
            'tracking_number' => $tracking,
            'branch_id' => $branch->id,
            'sender_customer_id' => $customer->id,
            'receiver_customer_id' => $customer->id,
            'status' => 'processing',
        ]);
    }

    private function managerAt(Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch->id, 'status' => 'active']);
        $user->roles()->sync([Role::where('name', 'manager')->firstOrFail()->id]);
        return $user;
    }

    public function test_unauthenticated_shipment_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/shipments')->assertUnauthorized();
        $this->postJson('/api/v1/shipments', [])->assertUnauthorized();
    }

    public function test_admin_can_run_full_shipment_lifecycle(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $p1 = $this->processingParcel($hq, 'SHP-P1');
        $p2 = $this->processingParcel($hq, 'SHP-P2');

        Sanctum::actingAs($admin);
        $created = $this->postJson('/api/v1/shipments', [
            'shipment_number' => 'SH-1001',
            'origin_branch_id' => $hq->id,
            'destination_branch_id' => $mdy->id,
            'notes' => 'Daily transfer',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = $created->json('data.id');

        $this->postJson('/api/v1/shipments/'.$id.'/depart')->assertStatus(422)->assertJsonValidationErrors('shipment');

        $this->postJson('/api/v1/shipments/'.$id.'/parcels', ['parcel_ids' => [$p1->id, $p2->id]])
            ->assertOk()->assertJsonCount(2, 'data.shipment_parcels');
        $this->deleteJson('/api/v1/shipments/'.$id.'/parcels/'.$p2->id)->assertOk();
        $this->getJson('/api/v1/shipments/'.$id.'/parcels')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/shipments/'.$id.'/parcels', ['parcel_ids' => [$p2->id]])->assertOk();

        $departed = $this->postJson('/api/v1/shipments/'.$id.'/depart', ['note' => 'Van 1'])
            ->assertOk()->assertJsonPath('data.status', 'in_transit');
        $this->assertNotNull($departed->json('data.departed_at'));
        $this->assertDatabaseHas('parcels', ['id' => $p1->id, 'status' => 'in_transit']);
        $this->assertDatabaseHas('parcel_status_histories', [
            'parcel_id' => $p1->id, 'from_status' => 'processing', 'to_status' => 'in_transit',
        ]);
        $this->assertDatabaseHas('shipment_parcels', ['shipment_id' => $id, 'parcel_id' => $p1->id, 'status' => 'in_transit']);

        $this->postJson('/api/v1/shipments/'.$id.'/arrive')->assertOk()->assertJsonPath('data.status', 'arrived');
        $this->assertDatabaseHas('parcels', ['id' => $p1->id, 'status' => 'arrived_at_branch']);
        $this->assertDatabaseHas('shipment_parcels', ['shipment_id' => $id, 'parcel_id' => $p1->id, 'status' => 'unloaded']);

        $this->postJson('/api/v1/shipments/'.$id.'/receive')->assertOk()->assertJsonPath('data.status', 'received');
        $this->assertDatabaseHas('parcels', ['id' => $p1->id, 'status' => 'processing']);
        $this->assertDatabaseHas('shipment_parcels', ['shipment_id' => $id, 'parcel_id' => $p1->id, 'status' => 'received']);

        $this->postJson('/api/v1/shipments/'.$id.'/depart')->assertStatus(422);
        $this->getJson('/api/v1/shipments?search=SH-1001')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/shipments/'.$id)->assertOk()->assertJsonPath('data.destination_branch.code', 'MDY');

        foreach (['shipments.create', 'shipments.depart', 'shipments.arrive', 'shipments.receive'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action, 'module' => 'shipments', 'record_id' => $id]);
        }
    }

    public function test_branch_scope_permissions_and_cancellation(): void
    {
        $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $other = Branch::query()->create(['code' => 'MDL', 'name' => 'Mawlamyine', 'status' => 'active']);

        $hqManager = $this->managerAt($hq);
        $mdyManager = $this->managerAt($mdy);
        $otherManager = $this->managerAt($other);
        $hqParcel = $this->processingParcel($hq, 'SCOPE-P1');
        $mdyParcel = $this->processingParcel($mdy, 'SCOPE-P2');

        Sanctum::actingAs($hqManager);
        $created = $this->postJson('/api/v1/shipments', [
            'shipment_number' => 'SH-2001',
            'origin_branch_id' => $hq->id,
            'destination_branch_id' => $mdy->id,
        ])->assertCreated();
        $id = $created->json('data.id');

        $this->postJson('/api/v1/shipments', [
            'shipment_number' => 'SH-FORBIDDEN',
            'origin_branch_id' => $mdy->id,
            'destination_branch_id' => $hq->id,
        ])->assertForbidden();
        $this->postJson('/api/v1/shipments/'.$id.'/parcels', ['parcel_ids' => [$mdyParcel->id]])
            ->assertStatus(422)->assertJsonValidationErrors('parcel_ids');
        $this->postJson('/api/v1/shipments/'.$id.'/parcels', ['parcel_ids' => [$hqParcel->id]])->assertOk();
        $this->postJson('/api/v1/shipments/'.$id.'/arrive')->assertForbidden();
        $this->postJson('/api/v1/shipments/'.$id.'/depart')->assertOk();

        Sanctum::actingAs($mdyManager);
        $this->getJson('/api/v1/shipments')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/shipments/'.$id.'/receive')->assertStatus(422)->assertJsonValidationErrors('status');
        $this->postJson('/api/v1/shipments/'.$id.'/arrive')->assertOk();
        $this->postJson('/api/v1/shipments/'.$id.'/receive')->assertOk();
        $this->deleteJson('/api/v1/shipments/'.$id)->assertForbidden();

        Sanctum::actingAs($otherManager);
        $this->getJson('/api/v1/shipments')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/shipments/'.$id)->assertForbidden();

        // Cancellation reverts in-transit parcels to processing.
        $secondParcel = $this->processingParcel($hq, 'CANCEL-P1');
        Sanctum::actingAs($hqManager);
        $cancelId = $this->postJson('/api/v1/shipments', [
            'shipment_number' => 'SH-2002',
            'origin_branch_id' => $hq->id,
            'destination_branch_id' => $mdy->id,
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/shipments/'.$cancelId.'/parcels', ['parcel_ids' => [$secondParcel->id]])->assertOk();
        $this->postJson('/api/v1/shipments/'.$cancelId.'/depart')->assertOk();
        $this->postJson('/api/v1/shipments/'.$cancelId.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('parcels', ['id' => $secondParcel->id, 'status' => 'processing']);
        $this->assertDatabaseHas('shipment_parcels', ['shipment_id' => $cancelId, 'parcel_id' => $secondParcel->id, 'status' => 'removed']);

        // Admin can delete a cancelled shipment.
        $admin = User::where('email', 'admin@royal.test')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->deleteJson('/api/v1/shipments/'.$cancelId)->assertOk();
        $this->assertSoftDeleted('shipments', ['id' => $cancelId]);

        $staff = User::factory()->create(['branch_id' => $hq->id, 'status' => 'active']);
        $staff->roles()->sync([Role::where('name', 'delivery_staff')->firstOrFail()->id]);
        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/shipments')->assertForbidden();
        $this->postJson('/api/v1/shipments', [])->assertForbidden();
    }
}
