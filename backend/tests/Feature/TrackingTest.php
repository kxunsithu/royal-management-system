<?php

namespace Tests\Feature;

use App\Events\DeliveryTrackingSessionEnded;
use App\Events\DeliveryTrackingSessionStarted;
use App\Events\StaffLocationRecorded;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Delivery;
use App\Models\DeliveryTrackingSession;
use App\Models\DutySession;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\TrackingSetting;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrackingTest extends TestCase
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
            'status' => 'processing',
        ]);
    }

    private function inProgressDelivery(Branch $branch, User $staff, string $tracking): Delivery
    {
        $parcel = $this->processingParcel($branch, $tracking);
        $delivery = Delivery::query()->create([
            'parcel_id' => $parcel->id,
            'branch_id' => $branch->id,
            'assigned_to' => $staff->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
        return $delivery;
    }

    public function test_unauthenticated_tracking_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/staff-locations')->assertUnauthorized();
        $this->postJson('/api/v1/staff-locations', [])->assertUnauthorized();
        $this->getJson('/api/v1/delivery-tracking-sessions')->assertUnauthorized();
        $this->getJson('/api/v1/tracking-settings')->assertUnauthorized();
    }

    public function test_staff_can_record_locations_and_admin_can_view_live_and_history(): void
    {
        Event::fake([StaffLocationRecorded::class]);
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver GPS');
        Carbon::setTestNow('2026-12-29 10:00:00');

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/staff-locations', [
            'locations' => [[
                'client_event_id' => 'evt-1',
                'latitude' => 16.8,
                'longitude' => 96.15,
                'recorded_at' => now()->toIso8601String(),
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('locations');

        $this->postJson('/api/v1/duty-sessions/start')->assertCreated();
        $response = $this->postJson('/api/v1/staff-locations', [
            'locations' => [
                [
                    'client_event_id' => 'evt-1',
                    'latitude' => 16.8,
                    'longitude' => 96.15,
                    'accuracy_m' => 10,
                    'speed_mps' => 1.2,
                    'heading' => 90,
                    'recorded_at' => now()->subSeconds(40)->toIso8601String(),
                ],
                [
                    'client_event_id' => 'evt-2',
                    'latitude' => 16.81,
                    'longitude' => 96.16,
                    'accuracy_m' => 12,
                    'recorded_at' => now()->subSeconds(10)->toIso8601String(),
                ],
            ],
        ])->assertCreated()->assertJsonPath('data.duplicates_skipped', 0);
        $this->assertCount(2, $response->json('data.locations'));
        $this->assertDatabaseCount('staff_locations', 2);
        Event::assertDispatched(StaffLocationRecorded::class, 2);

        // Idempotent replay
        $this->postJson('/api/v1/staff-locations', [
            'locations' => [[
                'client_event_id' => 'evt-1',
                'latitude' => 16.8,
                'longitude' => 96.15,
                'recorded_at' => now()->subSeconds(40)->toIso8601String(),
            ]],
        ])->assertCreated()->assertJsonPath('data.duplicates_skipped', 1);
        $this->assertDatabaseCount('staff_locations', 2);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/staff-locations/live')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/staff-locations/history?user_id=' . $staff->id)
            ->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/staff-locations?user_id=' . $staff->id)
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_delivery_tracking_session_lifecycle_and_scope(): void
    {
        Event::fake([DeliveryTrackingSessionStarted::class, DeliveryTrackingSessionEnded::class]);
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver A');
        $otherStaff = $this->userWithRole($mdy, 'delivery_staff', 'Driver B');
        $delivery = $this->inProgressDelivery($hq, $staff, 'TRK-GPS-1');
        $mdyDelivery = $this->inProgressDelivery($mdy, $otherStaff, 'TRK-GPS-2');

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/delivery-tracking-sessions/start', ['delivery_id' => $delivery->id])
            ->assertStatus(422)->assertJsonValidationErrors('duty');
        $this->postJson('/api/v1/duty-sessions/start')->assertCreated();
        $started = $this->postJson('/api/v1/delivery-tracking-sessions/start', ['delivery_id' => $delivery->id])
            ->assertCreated()->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.delivery_id', $delivery->id);
        $sessionId = $started->json('data.id');
        Event::assertDispatched(DeliveryTrackingSessionStarted::class);

        $this->postJson('/api/v1/delivery-tracking-sessions/start', ['delivery_id' => $delivery->id])
            ->assertStatus(422)->assertJsonValidationErrors('delivery_id');
        $this->getJson('/api/v1/delivery-tracking-sessions')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/delivery-tracking-sessions/' . $sessionId)->assertOk();
        $this->postJson('/api/v1/delivery-tracking-sessions/' . $sessionId . '/end', ['status' => 'completed'])
            ->assertOk()->assertJsonPath('data.status', 'completed');
        Event::assertDispatched(DeliveryTrackingSessionEnded::class);
        $this->assertNotNull(DeliveryTrackingSession::find($sessionId)->ended_at);

        // Cannot access other branch delivery tracking.
        Sanctum::actingAs($otherStaff);
        $this->postJson('/api/v1/duty-sessions/start')->assertCreated();
        $otherSession = $this->postJson('/api/v1/delivery-tracking-sessions/start', ['delivery_id' => $mdyDelivery->id])
            ->assertCreated()->json('data.id');
        $this->getJson('/api/v1/delivery-tracking-sessions/' . $sessionId)->assertForbidden();
        $this->postJson('/api/v1/delivery-tracking-sessions/' . $sessionId . '/end')->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/delivery-tracking-sessions')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/api/v1/delivery-tracking-sessions/start', ['delivery_id' => $delivery->id])->assertForbidden();

        // Manager can view branch sessions only.
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager');
        Sanctum::actingAs($manager);
        $ids = collect($this->getJson('/api/v1/delivery-tracking-sessions')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($sessionId, $ids);
        $this->assertNotContains($otherSession, $ids);
    }

    public function test_tracking_settings_are_dynamic_and_branch_scoped(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver C');
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager');

        Sanctum::actingAs($admin);
        $this->putJson('/api/v1/tracking-settings', [
            'branch_id' => null,
            'duty_tracking_enabled' => true,
            'delivery_tracking_enabled' => true,
            'update_interval_seconds' => 60,
            'minimum_accuracy_meters' => 100,
            'offline_max_delay_minutes' => 120,
            'history_retention_days' => 30,
        ])->assertOk()->assertJsonPath('data.branch_id', null);
        $this->putJson('/api/v1/tracking-settings', [
            'branch_id' => $hq->id,
            'duty_tracking_enabled' => false,
        ])->assertOk()->assertJsonPath('data.branch_id', $hq->id);

        $this->getJson('/api/v1/tracking-settings')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/tracking-settings/effective?branch_id=' . $hq->id)
            ->assertOk()->assertJsonPath('data.duty_tracking_enabled', false);
        $this->getJson('/api/v1/tracking-settings/effective?branch_id=' . $mdy->id)
            ->assertOk()->assertJsonPath('data.update_interval_seconds', 60);

        Sanctum::actingAs($manager);
        $this->putJson('/api/v1/tracking-settings', ['branch_id' => $mdy->id, 'duty_tracking_enabled' => false])->assertForbidden();
        $this->getJson('/api/v1/tracking-settings/effective?branch_id=' . $hq->id)->assertOk();

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/duty-sessions/start')->assertCreated();
        $this->postJson('/api/v1/staff-locations', [
            'locations' => [[
                'latitude' => 16.8,
                'longitude' => 96.15,
                'recorded_at' => now()->toIso8601String(),
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('locations');

        $this->assertDatabaseHas('tracking_settings', ['branch_id' => $hq->id, 'duty_tracking_enabled' => false]);
    }
}
