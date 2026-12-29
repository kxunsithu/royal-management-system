<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DutySession;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\StaffLocation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceAndWorkforceReportTest extends TestCase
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

    public function test_unauthenticated_attendance_and_workforce_report_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/attendances')->assertUnauthorized();
        $this->postJson('/api/v1/attendances/check-in', [])->assertUnauthorized();
        $this->getJson('/api/v1/attendances/00000000-0000-0000-0000-000000000000')->assertUnauthorized();
        $this->getJson('/api/v1/reports/employees')->assertUnauthorized();
        $this->getJson('/api/v1/reports/attendance')->assertUnauthorized();
        $this->getJson('/api/v1/reports/location-activity')->assertUnauthorized();
        $this->getJson('/api/v1/reports/export/employees')->assertUnauthorized();
    }

    public function test_check_in_check_out_lifecycle_links_active_duty_and_logs_audit(): void
    {
        $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver', 'driver@royal.test');

        Sanctum::actingAs($staff);
        $dutyId = $this->postJson('/api/v1/duty-sessions/start', ['start_lat' => 16.8, 'start_lng' => 96.15])
            ->assertCreated()->json('data.id');

        $checkIn = $this->postJson('/api/v1/attendances/check-in', [
            'latitude' => 16.8,
            'longitude' => 96.15,
            'notes' => 'Morning shift',
        ])->assertCreated()
            ->assertJsonPath('data.user_id', $staff->id)
            ->assertJsonPath('data.branch_id', $hq->id)
            ->assertJsonPath('data.duty_session_id', $dutyId)
            ->assertJsonPath('data.status', 'present')
            ->assertJsonPath('data.notes', 'Morning shift');
        $attendanceId = $checkIn->json('data.id');
        $this->assertNotNull($checkIn->json('data.checked_in_at'));
        $this->assertNull($checkIn->json('data.checked_out_at'));

        $this->postJson('/api/v1/attendances/check-in', [])->assertUnprocessable();
        $this->getJson('/api/v1/attendances/' . $attendanceId)
            ->assertOk()
            ->assertJsonPath('data.duty_session.status', 'active');

        $checkOut = $this->postJson('/api/v1/attendances/' . $attendanceId . '/check-out', [
            'latitude' => 16.81,
            'longitude' => 96.16,
            'status' => 'half_day',
        ])->assertOk()
            ->assertJsonPath('data.status', 'half_day')
            ->assertJsonPath('data.check_out_lat', '16.8100000');
        $this->assertNotNull($checkOut->json('data.checked_out_at'));
        $this->assertIsInt($checkOut->json('data.worked_minutes'));

        $this->postJson('/api/v1/attendances/' . $attendanceId . '/check-out', [])->assertUnprocessable();
        $this->deleteJson('/api/v1/attendances/' . $attendanceId)->assertForbidden();

        $logs = ActivityLog::query()->where('module', 'attendance')->pluck('action')->all();
        $this->assertContains('attendance.check_in', $logs);
        $this->assertContains('attendance.check_out', $logs);
        $this->assertSame(
            $hq->id,
            ActivityLog::query()->where('action', 'attendance.check_in')->firstOrFail()->branch_id,
        );
    }

    public function test_attendance_is_permission_and_branch_scoped(): void
    {
        $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $staffHq = $this->userWithRole($hq, 'delivery_staff', 'HQ Driver', 'hq-driver@royal.test');
        $staffMdy = $this->userWithRole($mdy, 'delivery_staff', 'MDY Driver', 'mdy-driver@royal.test');
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $accountant = $this->userWithRole($hq, 'accountant', 'Accountant', 'acct@royal.test');

        $restrictedRole = Role::query()->create(['name' => 'no-attendance', 'display_name' => 'No Attendance']);
        $restricted = User::factory()->create(['branch_id' => $hq->id, 'status' => 'active']);
        $restricted->roles()->sync([$restrictedRole->id]);

        Sanctum::actingAs($staffHq);
        $hqAttendanceId = $this->postJson('/api/v1/attendances/check-in', [])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/attendances')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/attendances?branch_id=' . $mdy->id)->assertForbidden();
        $this->postJson('/api/v1/attendances', [
            'user_id' => $staffHq->id,
            'work_date' => now()->subDay()->toDateString(),
            'status' => 'leave',
        ])->assertForbidden();

        Sanctum::actingAs($staffMdy);
        $mdyAttendanceId = $this->postJson('/api/v1/attendances/check-in', [])->assertCreated()->json('data.id');

        Sanctum::actingAs($staffHq);
        $this->getJson('/api/v1/attendances/' . $mdyAttendanceId)->assertForbidden();
        $this->postJson('/api/v1/attendances/' . $mdyAttendanceId . '/check-out', [])->assertForbidden();

        Sanctum::actingAs($restricted);
        $this->postJson('/api/v1/attendances/check-in', [])->assertForbidden();

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/attendances')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/attendances/' . $mdyAttendanceId)->assertForbidden();
        $this->getJson('/api/v1/attendances?branch_id=' . $mdy->id)->assertForbidden();
        $planned = $this->postJson('/api/v1/attendances', [
            'user_id' => $staffHq->id,
            'work_date' => now()->subDay()->toDateString(),
            'status' => 'leave',
            'notes' => 'Approved leave',
        ])->assertCreated()->json('data.id');
        $this->putJson('/api/v1/attendances/' . $planned, ['status' => 'absent'])
            ->assertOk()
            ->assertJsonPath('data.status', 'absent');
        $this->postJson('/api/v1/attendances/' . $hqAttendanceId . '/check-out', [])->assertOk();
        $this->deleteJson('/api/v1/attendances/' . $hqAttendanceId)->assertUnprocessable();
        $this->deleteJson('/api/v1/attendances/' . $planned)->assertOk()->assertJsonPath('success', true);

        Sanctum::actingAs($accountant);
        $this->getJson('/api/v1/attendances')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/attendances/' . $mdyAttendanceId)
            ->assertOk()
            ->assertJsonPath('data.branch.code', 'MDY');
        $this->postJson('/api/v1/attendances/check-in', [])->assertForbidden();
    }

    public function test_workforce_reports_and_csv_exports_are_dynamic_permission_and_branch_scoped(): void
    {
        $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $staffHq = $this->userWithRole($hq, 'delivery_staff', 'HQ Driver', 'hq-driver@royal.test');
        $staffMdy = $this->userWithRole($mdy, 'delivery_staff', 'MDY Driver', 'mdy-driver@royal.test');
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $accountant = $this->userWithRole($hq, 'accountant', 'Accountant', 'acct@royal.test');
        $customer = Customer::query()->create(['name' => 'Workforce Cust']);

        $parcel = Parcel::query()->create([
            'tracking_number' => 'WF-HQ-1', 'branch_id' => $hq->id,
            'sender_customer_id' => $customer->id, 'receiver_customer_id' => $customer->id, 'status' => 'delivered',
        ]);
        Delivery::query()->create([
            'parcel_id' => $parcel->id, 'branch_id' => $hq->id,
            'assigned_to' => $staffHq->id, 'status' => 'delivered',
        ]);
        $dutyHq = DutySession::query()->create([
            'user_id' => $staffHq->id, 'branch_id' => $hq->id,
            'started_at' => now()->subHours(2), 'status' => 'active',
        ]);
        $dutyMdy = DutySession::query()->create([
            'user_id' => $staffMdy->id, 'branch_id' => $mdy->id,
            'started_at' => now()->subHours(2), 'status' => 'active',
        ]);
        Attendance::query()->create([
            'user_id' => $staffHq->id, 'branch_id' => $hq->id, 'duty_session_id' => $dutyHq->id,
            'work_date' => now()->toDateString(), 'status' => AttendanceStatus::Present,
            'checked_in_at' => now()->subHours(2), 'checked_out_at' => now()->subHour(),
            'worked_minutes' => 60,
        ]);
        Attendance::query()->create([
            'user_id' => $staffMdy->id, 'branch_id' => $mdy->id,
            'work_date' => now()->toDateString(), 'status' => AttendanceStatus::Leave,
        ]);
        foreach ([$dutyHq, $dutyMdy] as $duty) {
            StaffLocation::query()->create([
                'user_id' => $duty->user_id, 'duty_session_id' => $duty->id,
                'latitude' => 16.8, 'longitude' => 96.15,
                'recorded_at' => now(), 'received_at' => now(),
            ]);
        }

        Sanctum::actingAs($staffHq);
        $this->getJson('/api/v1/reports/employees')->assertForbidden();
        $this->getJson('/api/v1/reports/attendance')->assertForbidden();
        $this->getJson('/api/v1/reports/export/employees')->assertForbidden();

        Sanctum::actingAs($manager);
        $employees = $this->getJson('/api/v1/reports/employees')->assertOk()->json('data');
        $this->assertCount(4, $employees);
        $hqDriver = collect($employees)->firstWhere('user_id', $staffHq->id);
        $this->assertSame(1, $hqDriver['attendance_days']);
        $this->assertSame(60, $hqDriver['worked_minutes']);
        $this->assertSame('1.00', $hqDriver['worked_hours']);
        $this->assertSame(1, $hqDriver['deliveries_completed']);
        $this->assertSame(1, $hqDriver['location_records']);
        $this->assertNull(collect($employees)->firstWhere('user_id', $staffMdy->id));

        $this->getJson('/api/v1/reports/attendance')
            ->assertOk()
            ->assertJsonPath('data.totals.records', 1)
            ->assertJsonPath('data.totals.worked_minutes', 60)
            ->assertJsonPath('data.by_status.present', 1)
            ->assertJsonCount(1, 'data.records');
        $this->getJson('/api/v1/reports/location-activity')
            ->assertOk()
            ->assertJsonPath('data.totals.location_records', 1)
            ->assertJsonPath('data.totals.active_users', 1);
        $this->getJson('/api/v1/reports/employees?branch_id=' . $mdy->id)->assertForbidden();
        $this->getJson('/api/v1/reports/export/employees')->assertForbidden();

        Sanctum::actingAs($accountant);
        $this->getJson('/api/v1/reports/employees?branch_id=' . $mdy->id)
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $staffMdy->id)
            ->assertJsonPath('data.0.attendance_by_status.leave', 1);
        $this->getJson('/api/v1/reports/attendance')
            ->assertOk()
            ->assertJsonPath('data.totals.records', 2)
            ->assertJsonPath('data.by_status.leave', 1);
        $this->getJson('/api/v1/reports/location-activity')
            ->assertOk()
            ->assertJsonPath('data.totals.location_records', 2)
            ->assertJsonPath('data.totals.active_users', 2);

        $this->assertStringContainsString(
            'worked_minutes',
            $this->get('/api/v1/reports/export/employees')->assertOk()->streamedContent(),
        );
        $this->assertStringContainsString(
            'work_date',
            $this->get('/api/v1/reports/export/attendance')->assertOk()->streamedContent(),
        );
        $this->assertStringContainsString(
            'first_recorded_at',
            $this->get('/api/v1/reports/export/location-activity')->assertOk()->streamedContent(),
        );
        $this->getJson('/api/v1/reports/export/unknown')->assertForbidden();

        $this->assertContains(
            'reports.view_employees',
            ActivityLog::query()->where('module', 'reports')->pluck('action')->all(),
        );
    }
}
