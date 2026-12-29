<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportTest extends TestCase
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
        $user = User::factory()->create(['branch_id' => $branch->id, 'name' => $name, 'email' => $email, 'status' => 'active']);
        $user->roles()->sync([Role::where('name', $roleName)->firstOrFail()->id]);
        return $user;
    }

    public function test_unauthenticated_report_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/reports/overview')->assertUnauthorized();
        $this->getJson('/api/v1/reports/finance')->assertUnauthorized();
        $this->getJson('/api/v1/reports/branches')->assertUnauthorized();
    }

    public function test_admin_can_view_reports_and_export_csv(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $customer = Customer::query()->create(['name' => 'Cust']);

        $parcelHq = Parcel::query()->create([
            'tracking_number' => 'RPT-HQ-1', 'branch_id' => $hq->id,
            'sender_customer_id' => $customer->id, 'receiver_customer_id' => $customer->id, 'status' => 'processing',
        ]);
        $parcelMdy = Parcel::query()->create([
            'tracking_number' => 'RPT-MDY-1', 'branch_id' => $mdy->id,
            'sender_customer_id' => $customer->id, 'receiver_customer_id' => $customer->id, 'status' => 'pending',
        ]);
        Delivery::query()->create(['parcel_id' => $parcelHq->id, 'branch_id' => $hq->id, 'status' => 'pending']);
        Delivery::query()->create(['parcel_id' => $parcelMdy->id, 'branch_id' => $mdy->id, 'status' => 'delivered']);
        Shipment::query()->create([
            'shipment_number' => 'SHP-RPT-1', 'origin_branch_id' => $hq->id, 'destination_branch_id' => $mdy->id,
            'status' => 'draft', 'created_by' => $admin->id,
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/payments', [
            'branch_id' => $hq->id, 'type' => 'delivery_fee', 'method' => 'cash',
            'amount' => 2000, 'status' => 'confirmed', 'paid_at' => '2026-12-29 09:00:00',
        ])->assertCreated();
        $this->postJson('/api/v1/expenses', [
            'branch_id' => $hq->id, 'category' => 'fuel', 'amount' => 500,
            'status' => 'approved', 'incurred_at' => '2026-12-29 10:00:00',
        ])->assertCreated();

        $overview = $this->getJson('/api/v1/reports/overview?from=2026-12-29&to=2026-12-29')
            ->assertOk()
            ->assertJsonPath('data.totals.parcels', 2)
            ->assertJsonPath('data.totals.deliveries', 2)
            ->assertJsonPath('data.totals.shipments', 1)
            ->assertJsonPath('data.totals.income', '2000.00')
            ->assertJsonPath('data.totals.expense', '500.00')
            ->assertJsonPath('data.totals.net', '1500.00');

        $this->assertSame(1, $overview->json('data.parcels_by_status.processing'));
        $this->assertSame(1, $overview->json('data.parcels_by_status.pending'));

        $branches = $this->getJson('/api/v1/reports/branches?from=2026-12-29&to=2026-12-29')
            ->assertOk()
            ->json('data');
        $this->assertCount(2, $branches);
        $hqRow = collect($branches)->firstWhere('branch_code', 'HQ');
        $mdyRow = collect($branches)->firstWhere('branch_code', 'MDY');
        $this->assertSame(1, $hqRow['parcels']);
        $this->assertSame('2000.00', $hqRow['income']);
        $this->assertSame('500.00', $hqRow['expense']);
        $this->assertSame(0, (int) $mdyRow['income']);

        $finance = $this->getJson('/api/v1/reports/finance?from=2026-12-29&to=2026-12-29')
            ->assertOk()
            ->assertJsonPath('data.totals.income', '2000.00')
            ->assertJsonPath('data.totals.expense', '500.00')
            ->json('data');
        $this->assertNotEmpty($finance['by_type']);
        $this->assertNotEmpty($finance['daily']);

        $export = $this->get('/api/v1/reports/export/finance?from=2026-12-29&to=2026-12-29')
            ->assertOk();
        $this->assertStringContainsString('text/csv', $export->headers->get('content-type'));
        $this->assertStringContainsString('attachment;', $export->headers->get('content-disposition'));
        $this->assertStringContainsString('payment.delivery_fee', $export->streamedContent());
    }

    public function test_branch_scope_and_permissions_for_reports(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $accountant = $this->userWithRole($hq, 'accountant', 'HQ Accountant', 'acct2@royal.test');
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver', 'driver@royal.test');
        $customer = Customer::query()->create(['name' => 'Cust']);
        Parcel::query()->create([
            'tracking_number' => 'RPT-HQ-2', 'branch_id' => $hq->id,
            'sender_customer_id' => $customer->id, 'receiver_customer_id' => $customer->id, 'status' => 'processing',
        ]);
        Parcel::query()->create([
            'tracking_number' => 'RPT-MDY-2', 'branch_id' => $mdy->id,
            'sender_customer_id' => $customer->id, 'receiver_customer_id' => $customer->id, 'status' => 'processing',
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/payments', [
            'branch_id' => $mdy->id, 'type' => 'other', 'method' => 'cash', 'amount' => 999,
            'status' => 'confirmed', 'paid_at' => '2026-12-29 09:00:00',
        ])->assertCreated();

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/reports/overview')->assertOk()->assertJsonPath('data.totals.parcels', 1);
        $this->getJson('/api/v1/reports/overview?branch_id=' . $mdy->id)->assertForbidden();
        $this->getJson('/api/v1/reports/branches')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/reports/export/overview')->assertForbidden();

        Sanctum::actingAs($accountant);
        $this->getJson('/api/v1/reports/overview')->assertOk()->assertJsonPath('data.totals.parcels', 2);
        $this->getJson('/api/v1/reports/export/finance')->assertOk();

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/reports/overview')->assertForbidden();
    }
}
