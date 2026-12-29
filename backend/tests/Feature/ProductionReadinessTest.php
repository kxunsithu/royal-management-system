<?php

namespace Tests\Feature;

use App\Enums\FinancialTransactionDirection;
use App\Enums\FinancialTransactionStatus;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DutySession;
use App\Models\FinancialTransaction;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\StaffLocation;
use App\Models\TrackingSetting;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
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
            'branch_id' => $branch->id,
            'name' => $name,
            'email' => $email,
            'status' => 'active',
        ]);
        $user->roles()->sync([Role::where('name', $roleName)->firstOrFail()->id]);
        return $user;
    }

    public function test_health_endpoints_check_dependencies_without_authentication(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.checks.database', 'ok')
            ->assertJsonPath('data.checks.cache', 'ok')
            ->assertJsonPath('data.api_version', 'v1');

        $this->get('/')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok');
    }

    public function test_dashboard_requires_permission_and_respects_branch_scope(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $accountant = $this->userWithRole($hq, 'accountant', 'HQ Accountant', 'acct@royal.test');
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver', 'driver@royal.test');
        $customer = Customer::query()->create(['name' => 'Dashboard Cust']);

        $hqParcel = Parcel::query()->create([
            'tracking_number' => 'DASH-HQ-1',
            'branch_id' => $hq->id,
            'sender_customer_id' => $customer->id,
            'receiver_customer_id' => $customer->id,
            'status' => 'out_for_delivery',
        ]);
        Parcel::query()->create([
            'tracking_number' => 'DASH-MDY-1',
            'branch_id' => $mdy->id,
            'sender_customer_id' => $customer->id,
            'receiver_customer_id' => $customer->id,
            'status' => 'pending',
        ]);
        Delivery::query()->create([
            'parcel_id' => $hqParcel->id,
            'branch_id' => $hq->id,
            'status' => 'in_progress',
        ]);
        DutySession::query()->create([
            'user_id' => $staff->id,
            'branch_id' => $hq->id,
            'started_at' => now(),
            'status' => 'active',
        ]);
        foreach ([
            ['branch_id' => $hq->id, 'direction' => FinancialTransactionDirection::In, 'amount' => 120.50],
            ['branch_id' => $hq->id, 'direction' => FinancialTransactionDirection::Out, 'amount' => 20.25],
            ['branch_id' => $mdy->id, 'direction' => FinancialTransactionDirection::In, 'amount' => 500.00],
        ] as $row) {
            FinancialTransaction::query()->create($row + [
                'type' => 'other',
                'currency_code' => 'MMK',
                'status' => FinancialTransactionStatus::Confirmed,
                'reference_no' => 'DASH-' . $row['branch_id'] . '-' . $row['direction']->value,
                'occurred_at' => now(),
            ]);
        }

        $this->getJson('/api/v1/dashboard')->assertUnauthorized();

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/dashboard')->assertForbidden();

        Sanctum::actingAs($manager);
        $response = $this->getJson('/api/v1/dashboard')->assertOk();
        $response->assertJsonPath('data.filters.branch_id', $hq->id)
            ->assertJsonPath('data.today.parcels_created', 1)
            ->assertJsonPath('data.today.income', '120.50')
            ->assertJsonPath('data.today.expense', '20.25')
            ->assertJsonPath('data.today.net', '100.25')
            ->assertJsonPath('data.active.deliveries_in_progress', 1)
            ->assertJsonPath('data.active.duty_sessions', 1)
            ->assertJsonPath('data.parcels_by_status.out_for_delivery', 1)
            ->assertJsonMissingPath('data.parcels_by_status.pending');
        $this->assertNotContains($mdy->id, collect($response->json('data.recent_activity'))->pluck('branch_id')->all());
        $this->getJson('/api/v1/dashboard?branch_id=' . $mdy->id)->assertForbidden();

        Sanctum::actingAs($accountant);
        $this->getJson('/api/v1/dashboard?branch_id=' . $mdy->id)
            ->assertOk()
            ->assertJsonPath('data.filters.branch_id', $mdy->id)
            ->assertJsonPath('data.today.parcels_created', 1)
            ->assertJsonPath('data.today.income', '500.00')
            ->assertJsonPath('data.today.expense', '0.00');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.filters.branch_id', null)
            ->assertJsonPath('data.today.income', '620.50');
    }

    public function test_personal_access_tokens_can_be_listed_and_revoked_with_dynamic_permissions(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver', 'driver@royal.test');
        $otherToken = $staff->createToken('Staff Device');
        $restrictedRole = Role::query()->create(['name' => 'no-token-access', 'display_name' => 'Restricted']);
        $restricted = User::factory()->create([
            'branch_id' => $hq->id,
            'status' => 'active',
        ]);
        $restricted->roles()->sync([$restrictedRole->id]);

        $this->getJson('/api/v1/auth/tokens')->assertUnauthorized();
        $this->deleteJson('/api/v1/auth/tokens/1')->assertUnauthorized();

        Sanctum::actingAs($restricted);
        $this->getJson('/api/v1/auth/tokens')->assertForbidden();
        $this->deleteJson('/api/v1/auth/tokens/1')->assertForbidden();

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => $admin->email,
            'password' => 'Password123!',
            'device_name' => 'Second Device',
        ])->assertOk();
        $secondToken = $login->json('data.token');

        Sanctum::actingAs($admin);
        $tokens = $this->getJson('/api/v1/auth/tokens')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('data');
        $this->assertCount(2, $tokens);
        $secondId = collect($tokens)->firstWhere('name', 'Second Device')['id'];
        $this->assertSame('Second Device', collect($tokens)->firstWhere('id', $secondId)['name']);

        $this->deleteJson('/api/v1/auth/tokens/' . $otherToken->accessToken->getKey())->assertForbidden();

        app('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $secondToken)
            ->deleteJson('/api/v1/auth/tokens/' . $secondId)
            ->assertOk()
            ->assertJsonPath('success', true);

        app('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $secondToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        app('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer ' . $secondToken)
            ->deleteJson('/api/v1/auth/tokens/' . $secondId)
            ->assertUnauthorized();
    }

    public function test_prune_command_respects_dynamic_retention_settings_and_deletes_expired_tokens(): void
    {
        $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $hqUser = $this->userWithRole($hq, 'delivery_staff', 'HQ Driver', 'hq-driver@royal.test');
        $mdyUser = $this->userWithRole($mdy, 'delivery_staff', 'MDY Driver', 'mdy-driver@royal.test');

        $expired = $hqUser->createToken('Expired Device', ['*'], now()->subMinute());
        $valid = $hqUser->createToken('Active Device');

        TrackingSetting::query()->create([
            'branch_id' => null,
            'history_retention_days' => 200,
        ]);
        TrackingSetting::query()->create([
            'branch_id' => $mdy->id,
            'history_retention_days' => 30,
        ]);

        $hqDuty = DutySession::query()->create([
            'user_id' => $hqUser->id,
            'branch_id' => $hq->id,
            'started_at' => now()->subDays(120),
            'status' => 'ended',
        ]);
        $mdyDuty = DutySession::query()->create([
            'user_id' => $mdyUser->id,
            'branch_id' => $mdy->id,
            'started_at' => now()->subDays(120),
            'status' => 'ended',
        ]);
        $location = fn (User $user, DutySession $duty, int $daysAgo) => StaffLocation::query()->create([
            'user_id' => $user->id,
            'duty_session_id' => $duty->id,
            'latitude' => 16.8,
            'longitude' => 96.15,
            'recorded_at' => now()->subDays($daysAgo),
            'received_at' => now()->subDays($daysAgo),
        ]);

        $hqOld = $location($hqUser, $hqDuty, 100);
        $hqRecent = $location($hqUser, $hqDuty, 1);
        $mdyOld = $location($mdyUser, $mdyDuty, 100);
        $mdyMedium = $location($mdyUser, $mdyDuty, 40);
        $mdyRecent = $location($mdyUser, $mdyDuty, 10);

        $this->artisan('rms:prune-expired-data')->assertSuccessful();

        $this->assertNull($expired->accessToken->fresh());
        $this->assertNotNull($valid->accessToken->fresh());
        $this->assertNotNull($hqOld->fresh());
        $this->assertNotNull($hqRecent->fresh());
        $this->assertNull($mdyOld->fresh());
        $this->assertNull($mdyMedium->fresh());
        $this->assertNotNull($mdyRecent->fresh());

        $audit = ActivityLog::query()->where('action', 'maintenance.prune')->latest()->firstOrFail();
        $this->assertSame(1, $audit->new_values['expired_tokens_deleted']);
        $this->assertSame(2, $audit->new_values['staff_locations_deleted']);

        $this->artisan('rms:prune-expired-data', ['--days' => 50])->assertSuccessful();
        $this->assertNull($hqOld->fresh());
        $this->assertNotNull($hqRecent->fresh());
        $this->assertNotNull($mdyRecent->fresh());

        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => (string) $e->command)->all();
        $this->assertTrue(
            collect($commands)->contains(fn ($command) => str_contains($command, 'rms:prune-expired-data')),
        );
    }
}
