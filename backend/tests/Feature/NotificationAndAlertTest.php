<?php

namespace Tests\Feature;

use App\Events\OperationalAlert;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Notification;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

class NotificationAndAlertTest extends TestCase
{
    use RefreshDatabase;

    private function setupAdmin(): User
    {
        $this->seed(RbacSeeder::class);
        $this->postJson('/api/v1/setup/initial', [
            'business' => ['name' => 'Royal Logistics', 'currency_code' => 'MMK'],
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

    private function userWithRole(Branch $branch, string $roleName, string $name, string $email): User
    {
        $user = User::factory()->create([
            'branch_id' => $branch->id, 'name' => $name, 'email' => $email, 'status' => 'active',
        ]);
        $user->roles()->sync([Role::where('name', $roleName)->firstOrFail()->id]);
        return $user;
    }

    public function test_unauthenticated_notification_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
        $this->getJson('/api/v1/notifications/events')->assertUnauthorized();
        $this->getJson('/api/v1/notification-settings')->assertUnauthorized();
        $this->putJson('/api/v1/notification-settings', [])->assertUnauthorized();
    }

    public function test_domain_status_changes_dispatch_database_notifications_and_broadcast_alerts(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $staff = $this->userWithRole($hq, 'delivery_staff', 'HQ Driver', 'driver@royal.test');
        $otherBranchManager = $this->userWithRole($mdy, 'manager', 'MDY Manager', 'mdy-mgr@royal.test');

        Event::fake([OperationalAlert::class]);

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/duty-sessions/start', [])->assertCreated();

        $dutyNotification = Notification::query()->where('event_key', 'duty.start')->firstOrFail();
        $this->assertSame($hq->id, $dutyNotification->branch_id);
        $this->assertSame('operational.alert', $dutyNotification->type);
        $this->assertSame('Duty started', $dutyNotification->data['title']);
        $this->assertSame($staff->id, $dutyNotification->data['actor_id']);

        $recipients = Notification::query()->where('event_key', 'duty.start')
            ->pluck('notifiable_id')->all();
        $this->assertContains($admin->id, $recipients);
        $this->assertContains($manager->id, $recipients);
        $this->assertContains($staff->id, $recipients);
        $this->assertNotContains($otherBranchManager->id, $recipients);

        Event::assertDispatched(OperationalAlert::class, function (OperationalAlert $event) use ($hq, $admin, $manager, $staff) {
            return $event->alert['event_key'] === 'duty.start'
                && in_array('branch.' . $hq->id, $event->channels, true)
                && in_array('user.' . $admin->id, $event->channels, true)
                && in_array('user.' . $manager->id, $event->channels, true)
                && in_array('user.' . $staff->id, $event->channels, true)
                && (new \App\Events\OperationalAlert($event->alert, $event->channels))->broadcastOn()[0] instanceof \Illuminate\Broadcasting\PrivateChannel;
        });

        $customer = Customer::query()->create(['name' => 'Alert Customer']);
        $parcel = Parcel::query()->create([
            'tracking_number' => 'ALERT-1', 'branch_id' => $hq->id,
            'sender_customer_id' => $customer->id, 'receiver_customer_id' => $customer->id,
            'status' => 'processing',
        ]);

        Sanctum::actingAs($admin);
        $deliveryId = $this->postJson('/api/v1/deliveries', ['parcel_id' => $parcel->id])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/deliveries/' . $deliveryId . '/assign', ['assigned_to' => $staff->id])
            ->assertOk();

        $assignRecipients = Notification::query()->where('event_key', 'deliveries.assign')
            ->pluck('notifiable_id')->all();
        $this->assertContains($staff->id, $assignRecipients);
        $this->assertContains($admin->id, $assignRecipients);

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/attendances/check-in', [])->assertCreated();
        $this->assertDatabaseHas('notifications', [
            'event_key' => 'attendance.check_in',
            'notifiable_id' => $manager->id,
            'branch_id' => $hq->id,
        ]);
        Event::assertDispatchedTimes(OperationalAlert::class, 3);
    }

    public function test_dynamic_notification_settings_control_events_channels_and_branch_overrides(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $staff = $this->userWithRole($hq, 'delivery_staff', 'HQ Driver', 'driver@royal.test');

        Event::fake([OperationalAlert::class]);

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/notifications/events')->assertOk();
        $this->putJson('/api/v1/notification-settings', ['enabled_events' => ['duty.start' => false]])
            ->assertForbidden();

        Sanctum::actingAs($admin);
        $catalog = $this->getJson('/api/v1/notifications/events')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(15, count($catalog));
        $this->assertContains('duty.start', collect($catalog)->pluck('key')->all());

        $this->putJson('/api/v1/notification-settings', ['enabled_events' => ['unknown.event' => false]])
            ->assertUnprocessable();
        $this->putJson('/api/v1/notification-settings', ['channels' => ['sms' => true]])
            ->assertUnprocessable();

        $this->putJson('/api/v1/notification-settings', [
            'enabled_events' => ['duty.start' => false],
            'channels' => ['database' => true, 'broadcast' => true],
        ])->assertOk();

        $this->getJson('/api/v1/notification-settings/effective')
            ->assertOk()
            ->assertJsonPath('data.events.0.enabled', true)
            ->assertJsonPath('data.has_global_settings', true);

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/duty-sessions/start', [])->assertCreated();
        $this->assertSame(0, Notification::query()->where('event_key', 'duty.start')->count());
        Event::assertNotDispatched(OperationalAlert::class);

        Sanctum::actingAs($admin);
        $this->putJson('/api/v1/notification-settings', [
            'branch_id' => $hq->id,
            'enabled_events' => ['duty.start' => true],
            'channels' => ['database' => false, 'broadcast' => true],
        ])->assertOk();

        $this->getJson('/api/v1/notification-settings/effective?branch_id=' . $hq->id)
            ->assertOk()
            ->assertJsonPath('data.channels.database', false)
            ->assertJsonPath('data.channels.broadcast', true)
            ->assertJsonPath('data.has_branch_override', true);
        $this->getJson('/api/v1/notification-settings/effective?branch_id=not-a-uuid')
            ->assertUnprocessable();
        $this->getJson('/api/v1/notification-settings/effective?branch_id=' . $mdy->id)
            ->assertOk()
            ->assertJsonPath('data.channels.database', true);

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/notification-settings/effective?branch_id=' . $mdy->id)->assertForbidden();
        $this->postJson('/api/v1/duty-sessions/start', [])->assertCreated();
        $this->assertSame(0, Notification::query()->where('event_key', 'duty.start')->count());
        Event::assertDispatchedTimes(OperationalAlert::class, 1);

        $this->assertContains(
            'notification_settings.create',
            ActivityLog::query()->where('module', 'notification_settings')->pluck('action')->all(),
        );
    }

    public function test_notification_read_manage_apis_respect_ownership_and_view_all_permission(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $staff = $this->userWithRole($hq, 'delivery_staff', 'HQ Driver', 'driver@royal.test');

        Event::fake([OperationalAlert::class]);
        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/duty-sessions/start', [])->assertCreated();

        $managerNotification = Notification::query()->where('notifiable_id', $manager->id)->firstOrFail();
        $staffNotification = Notification::query()->where('notifiable_id', $staff->id)->firstOrFail();

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);
        $this->getJson('/api/v1/notifications?user_id=' . $manager->id)->assertForbidden();
        $this->getJson('/api/v1/notifications/' . $managerNotification->id)->assertForbidden();
        $this->postJson('/api/v1/notifications/' . $managerNotification->id . '/read')->assertForbidden();
        $this->deleteJson('/api/v1/notifications/' . $managerNotification->id)->assertForbidden();
        $this->deleteJson('/api/v1/notifications/' . $staffNotification->id)->assertForbidden();

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.data.event_key', 'duty.start');
        $this->postJson('/api/v1/notifications/' . $managerNotification->id . '/read')
            ->assertOk()
            ->assertJsonPath('data.read_at', fn ($v) => is_string($v));
        $this->getJson('/api/v1/notifications?unread_only=1')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/notifications?user_id=' . $manager->id)
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/notifications?branch_id=' . $hq->id)
            ->assertOk()
            ->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/notifications/' . $managerNotification->id)->assertOk();
        $this->postJson('/api/v1/notifications/read-all', ['branch_id' => $hq->id])
            ->assertOk()
            ->assertJsonPath('data.marked_read', 2);
        $this->deleteJson('/api/v1/notifications/' . $managerNotification->id)->assertOk();
        $this->deleteJson('/api/v1/notifications/' . $staffNotification->id)->assertOk();
        $this->getJson('/api/v1/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 0);
    }

    public function test_finance_status_changes_dispatch_branch_scoped_alerts(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $accountant = $this->userWithRole($hq, 'accountant', 'HQ Accountant', 'acct@royal.test');
        $otherAccountant = $this->userWithRole($mdy, 'accountant', 'MDY Accountant', 'mdy-acct@royal.test');
        $otherStaff = $this->userWithRole($mdy, 'delivery_staff', 'MDY Driver', 'mdy-driver@royal.test');

        Event::fake([OperationalAlert::class]);

        Sanctum::actingAs($accountant);
        $paymentId = $this->postJson('/api/v1/payments', [
            'branch_id' => $hq->id,
            'type' => 'other',
            'method' => 'cash',
            'amount' => 2500,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/v1/payments/' . $paymentId . '/status', ['status' => 'confirmed'])
            ->assertOk();

        $recipients = Notification::query()->where('event_key', 'payments.status')
            ->pluck('notifiable_id')->all();
        $this->assertContains($admin->id, $recipients);
        $this->assertContains($accountant->id, $recipients);
        $this->assertContains($otherAccountant->id, $recipients); // accountant holds payments.view_all
        $this->assertNotContains($otherStaff->id, $recipients);
        $this->assertDatabaseHas('notifications', [
            'event_key' => 'payments.status',
            'branch_id' => $hq->id,
        ]);
        Event::assertDispatched(OperationalAlert::class, fn (OperationalAlert $e) => $e->alert['event_key'] === 'payments.status');
    }

    public function test_private_alert_channels_authorize_via_dynamic_permissions(): void
    {
        $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $admin = User::where('email', 'admin@royal.test')->firstOrFail();
        $accountant = $this->userWithRole($hq, 'accountant', 'HQ Accountant', 'acct@royal.test');
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $staff = $this->userWithRole($mdy, 'delivery_staff', 'MDY Driver', 'driver@royal.test');

        Broadcast::extend('channel_auth_test', fn () => new class extends Broadcaster {
            public function auth($request)
            {
                $this->verifyUserCanAccessChannel($request, str($request->channel_name)->after('private-')->toString());
                return ['authorized' => true];
            }

            public function validAuthenticationResponse($request, $result)
            {
                return $result;
            }

            public function broadcast(array $channels, $event, array $payload = []) {}
        });
        config()->set('broadcasting.default', 'channel_auth_test');
        config()->set('broadcasting.connections.channel_auth_test', ['driver' => 'channel_auth_test']);
        Broadcast::driver();
        require base_path('routes/channels.php');

        $auth = function (User $user, string $channel): bool {
            $request = Request::create('/broadcasting/auth', 'POST', ['channel_name' => $channel]);
            $request->setUserResolver(fn () => $user);
            return is_array(Broadcast::auth($request));
        };

        $this->assertTrue($auth($accountant, 'private-branch.' . $hq->id));
        $this->assertTrue($auth($accountant, 'private-user.' . $accountant->id));
        $this->assertTrue($auth($accountant, 'private-user.' . $admin->id));
        $this->assertTrue($auth($admin, 'private-branch.' . $mdy->id));

        foreach ([
            [$manager, 'private-branch.' . $mdy->id],
            [$manager, 'private-user.' . $staff->id],
            [$staff, 'private-branch.' . $hq->id],
            [$staff, 'private-user.' . $accountant->id],
        ] as [$user, $channel]) {
            try {
                $auth($user, $channel);
                $this->fail('Expected channel authorization to be denied.');
            } catch (AccessDeniedHttpException) {
                $this->assertTrue(true);
            }
        }
    }
}
