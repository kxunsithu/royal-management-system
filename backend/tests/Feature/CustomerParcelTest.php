<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerParcelTest extends TestCase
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

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/customers')->assertUnauthorized();
        $this->getJson('/api/v1/parcels')->assertUnauthorized();
    }

    public function test_admin_can_manage_customers_and_addresses(): void
    {
        $admin = $this->setupAdmin();
        Sanctum::actingAs($admin);

        $created = $this->postJson('/api/v1/customers', [
            'name' => 'Aye Chan',
            'phone' => '09111111111',
            'email' => 'aye@example.test',
            'notes' => 'Regular customer',
            'addresses' => [
                [
                    'label' => 'Home',
                    'type' => 'both',
                    'address_line' => 'No 12, Main Road',
                    'city' => 'Yangon',
                    'is_default' => true,
                ],
            ],
        ])->assertCreated()->assertJsonPath('data.name', 'Aye Chan');

        $customerId = $created->json('data.id');
        $this->assertCount(1, $created->json('data.addresses'));
        $this->assertTrue($created->json('data.addresses.0.is_default'));
        $addressId = $created->json('data.addresses.0.id');

        $this->getJson('/api/v1/customers?search=Aye')->assertOk()->assertJsonCount(1, 'data');
        $this->putJson('/api/v1/customers/'.$customerId, ['name' => 'Aye Chan Tun'])
            ->assertOk()->assertJsonPath('data.name', 'Aye Chan Tun');

        $second = $this->postJson('/api/v1/customers/'.$customerId.'/addresses', [
            'label' => 'Office',
            'type' => 'sender',
            'address_line' => 'No 45, Business Street',
            'is_default' => true,
        ])->assertCreated()->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('customer_addresses', ['id' => $addressId, 'is_default' => false]);
        $this->assertDatabaseHas('customer_addresses', ['id' => $second->json('data.id'), 'is_default' => true]);

        $this->putJson('/api/v1/customers/'.$customerId.'/addresses/'.$addressId, ['label' => 'Residence'])
            ->assertOk()->assertJsonPath('data.label', 'Residence');
        $this->getJson('/api/v1/customers/'.$customerId.'/addresses')->assertOk()->assertJsonCount(2, 'data');
        $this->deleteJson('/api/v1/customers/'.$customerId.'/addresses/'.$addressId)->assertOk();
        $this->assertDatabaseMissing('customer_addresses', ['id' => $addressId]);

        $this->deleteJson('/api/v1/customers/'.$customerId)->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->postJson('/api/v1/customers/'.$customerId.'/activate')->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('activity_logs', ['action' => 'customers.create', 'module' => 'customers']);
    }

    public function test_admin_can_create_parcels_and_enforce_status_transitions(): void
    {
        $admin = $this->setupAdmin();
        Sanctum::actingAs($admin);
        $hq = Branch::where('code', 'HQ')->firstOrFail();

        $sender = Customer::query()->create(['name' => 'Sender', 'branch_id' => $hq->id]);
        $receiver = Customer::query()->create(['name' => 'Receiver']);
        $senderAddress = CustomerAddress::query()->create(['customer_id' => $sender->id, 'address_line' => 'Sender Address', 'type' => 'sender']);
        $receiverAddress = CustomerAddress::query()->create(['customer_id' => $receiver->id, 'address_line' => 'Receiver Address', 'type' => 'receiver']);

        $this->postJson('/api/v1/parcels', [
            'tracking_number' => 'TRK-1001',
            'branch_id' => $hq->id,
            'sender_customer_id' => $sender->id,
            'sender_address_id' => $receiverAddress->id, // belongs to wrong customer
            'receiver_customer_id' => $receiver->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('sender_address_id');

        $created = $this->postJson('/api/v1/parcels', [
            'tracking_number' => 'TRK-1001',
            'branch_id' => $hq->id,
            'sender_customer_id' => $sender->id,
            'sender_address_id' => $senderAddress->id,
            'receiver_customer_id' => $receiver->id,
            'receiver_address_id' => $receiverAddress->id,
            'description' => 'Documents',
            'weight_kg' => 1.5,
            'delivery_fee' => 2000,
            'cod_amount' => 0,
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $parcelId = $created->json('data.id');
        $this->assertDatabaseHas('parcel_status_histories', ['parcel_id' => $parcelId, 'to_status' => 'pending']);

        $this->postJson('/api/v1/parcels/'.$parcelId.'/status', ['status' => 'delivered'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->postJson('/api/v1/parcels/'.$parcelId.'/status', [
            'status' => 'received',
            'note' => 'Received at counter',
        ])->assertOk()->assertJsonPath('data.status', 'received');

        $this->putJson('/api/v1/parcels/'.$parcelId, ['description' => 'Urgent documents'])
            ->assertOk()->assertJsonPath('data.description', 'Urgent documents');

        $histories = $this->getJson('/api/v1/parcels/'.$parcelId.'/status-histories')->assertOk()->json('data');
        $this->assertCount(2, $histories);

        $this->assertDatabaseHas('activity_logs', ['action' => 'parcels.status_change', 'module' => 'parcels', 'record_id' => $parcelId]);

        $pending = $this->postJson('/api/v1/parcels', [
            'tracking_number' => 'TRK-1002',
            'branch_id' => $hq->id,
            'sender_customer_id' => $sender->id,
            'receiver_customer_id' => $receiver->id,
        ])->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/parcels/'.$pending)->assertOk();
        $this->assertSoftDeleted('parcels', ['id' => $pending]);
        $this->deleteJson('/api/v1/parcels/'.$parcelId)->assertStatus(422);
        $this->getJson('/api/v1/parcels?search=TRK-1001')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_branch_scope_and_permissions_restrict_manager_and_delivery_staff(): void
    {
        $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $other = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);

        $managerRole = Role::where('name', 'manager')->firstOrFail();
        $manager = User::factory()->create(['branch_id' => $hq->id, 'status' => 'active']);
        $manager->roles()->sync([$managerRole->id]);

        $staffRole = Role::where('name', 'delivery_staff')->firstOrFail();
        $staff = User::factory()->create(['branch_id' => $hq->id, 'status' => 'active']);
        $staff->roles()->sync([$staffRole->id]);

        $hqCustomer = Customer::query()->create(['name' => 'HQ Customer', 'branch_id' => $hq->id]);
        $otherCustomer = Customer::query()->create(['name' => 'MDY Customer', 'branch_id' => $other->id]);
        $globalCustomer = Customer::query()->create(['name' => 'Global Customer']);

        $hqParcel = Parcel::query()->create([
            'tracking_number' => 'HQ-1', 'branch_id' => $hq->id,
            'sender_customer_id' => $hqCustomer->id, 'receiver_customer_id' => $globalCustomer->id,
        ]);
        $otherParcel = Parcel::query()->create([
            'tracking_number' => 'MDY-1', 'branch_id' => $other->id,
            'sender_customer_id' => $otherCustomer->id, 'receiver_customer_id' => $globalCustomer->id,
        ]);

        Sanctum::actingAs($manager);
        $customers = collect($this->getJson('/api/v1/customers')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($hqCustomer->id, $customers);
        $this->assertContains($globalCustomer->id, $customers);
        $this->assertNotContains($otherCustomer->id, $customers);
        $this->getJson('/api/v1/customers/'.$otherCustomer->id)->assertForbidden();

        $parcels = collect($this->getJson('/api/v1/parcels')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($hqParcel->id, $parcels);
        $this->assertNotContains($otherParcel->id, $parcels);
        $this->getJson('/api/v1/parcels/'.$otherParcel->id)->assertForbidden();
        $this->postJson('/api/v1/parcels', [
            'tracking_number' => 'CROSS-1', 'branch_id' => $other->id,
            'sender_customer_id' => $globalCustomer->id, 'receiver_customer_id' => $globalCustomer->id,
        ])->assertForbidden();
        $this->deleteJson('/api/v1/parcels/'.$hqParcel->id)->assertForbidden();

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/parcels')->assertOk();
        $this->postJson('/api/v1/parcels', [
            'tracking_number' => 'STAFF-1', 'branch_id' => $hq->id,
            'sender_customer_id' => $globalCustomer->id, 'receiver_customer_id' => $globalCustomer->id,
        ])->assertForbidden();
        $this->getJson('/api/v1/customers')->assertForbidden();
    }
}
