<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\FinancialTransaction;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinanceTest extends TestCase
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

    public function test_unauthenticated_finance_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/payments')->assertUnauthorized();
        $this->getJson('/api/v1/expenses')->assertUnauthorized();
        $this->getJson('/api/v1/cash-closings')->assertUnauthorized();
    }

    public function test_admin_can_manage_payments_expenses_and_cash_closing(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $customer = Customer::query()->create(['name' => 'Cust']);
        $parcel = Parcel::query()->create([
            'tracking_number' => 'PAY-P1', 'branch_id' => $hq->id,
            'sender_customer_id' => $customer->id, 'receiver_customer_id' => $customer->id,
            'status' => 'processing', 'delivery_fee' => 1500,
        ]);
        $delivery = Delivery::query()->create([
            'parcel_id' => $parcel->id, 'branch_id' => $hq->id, 'status' => 'pending', 'delivery_fee' => 1500, 'cod_amount' => 5000,
        ]);

        Sanctum::actingAs($admin);

        $payment = $this->postJson('/api/v1/payments', [
            'parcel_id' => $parcel->id,
            'delivery_id' => $delivery->id,
            'type' => 'delivery_fee',
            'method' => 'cash',
            'amount' => 1500,
            'reference' => 'PAY-001',
            'paid_at' => '2026-12-29 09:00:00',
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.currency_code', 'MMK');
        $paymentId = $payment->json('data.id');
        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'branch_id' => $hq->id, 'customer_id' => $customer->id]);

        $this->postJson('/api/v1/payments/' . $paymentId . '/status', ['status' => 'confirmed'])
            ->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertDatabaseHas('financial_transactions', [
            'reference_type' => 'App\\Models\\Payment',
            'reference_id' => $paymentId,
            'status' => 'confirmed',
            'direction' => 'in',
            'type' => 'payment.delivery_fee',
        ]);

        $this->postJson('/api/v1/payments/' . $paymentId . '/status', ['status' => 'voided'])
            ->assertOk()->assertJsonPath('data.status', 'voided');
        $this->assertDatabaseHas('financial_transactions', [
            'reference_id' => $paymentId,
            'status' => 'voided',
        ]);

        $expense = $this->postJson('/api/v1/expenses', [
            'category' => 'fuel',
            'amount' => 500,
            'incurred_at' => '2026-12-29 10:00:00',
            'notes' => 'Delivery fuel',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');
        $expenseId = $expense->json('data.id');

        $this->postJson('/api/v1/expenses/' . $expenseId . '/status', ['status' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('financial_transactions', [
            'reference_type' => 'App\\Models\\Expense',
            'reference_id' => $expenseId,
            'status' => 'confirmed',
            'direction' => 'out',
            'type' => 'expense.fuel',
        ]);

        // Recreate a confirmed income payment for cash closing totals.
        $income = $this->postJson('/api/v1/payments', [
            'parcel_id' => $parcel->id,
            'type' => 'cod',
            'method' => 'cash',
            'amount' => 5000,
            'status' => 'confirmed',
            'paid_at' => '2026-12-29 11:00:00',
        ])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('financial_transactions', ['reference_id' => $income, 'status' => 'confirmed', 'direction' => 'in']);

        $closing = $this->postJson('/api/v1/cash-closings', [
            'business_date' => '2026-12-29',
            'opening_balance' => 1000,
            'counted_cash' => 5500,
        ])->assertCreated()
            ->assertJsonPath('data.total_income', '5000.00')
            ->assertJsonPath('data.total_expense', '500.00')
            ->assertJsonPath('data.expected_cash', '5500.00')
            ->assertJsonPath('data.difference', '0.00');
        $closingId = $closing->json('data.id');

        $this->postJson('/api/v1/cash-closings/' . $closingId . '/status', ['status' => 'closed'])
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $this->postJson('/api/v1/cash-closings/' . $closingId . '/status', ['status' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $this->getJson('/api/v1/payments?status=confirmed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/expenses?category=fuel')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/cash-closings?business_date=2026-12-29')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson('/api/v1/expenses/' . $expenseId)->assertStatus(422);
        $this->assertDatabaseCount('financial_transactions', FinancialTransaction::count());
    }

    public function test_branch_scope_and_permissions_for_finance(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);

        $accountant = $this->userWithRole($hq, 'accountant', 'HQ Accountant', 'acct@royal.test');
        $mdyManager = $this->userWithRole($mdy, 'manager', 'MDY Manager', 'mdy.manager@royal.test');
        $customer = Customer::query()->create(['name' => 'Cust2']);

        Sanctum::actingAs($admin);
        $hqPayment = $this->postJson('/api/v1/payments', [
            'branch_id' => $hq->id,
            'customer_id' => $customer->id,
            'type' => 'other',
            'method' => 'cash',
            'amount' => 1000,
            'status' => 'confirmed',
            'paid_at' => '2026-12-29 08:00:00',
        ])->assertCreated()->json('data.id');
        $mdyPayment = $this->postJson('/api/v1/payments', [
            'branch_id' => $mdy->id,
            'customer_id' => $customer->id,
            'type' => 'other',
            'method' => 'cash',
            'amount' => 2000,
            'status' => 'confirmed',
            'paid_at' => '2026-12-29 08:00:00',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($accountant);
        $ids = collect($this->getJson('/api/v1/payments')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($hqPayment, $ids);
        $this->assertContains($mdyPayment, $ids); // accountant has payments.view_all by seeded role
        $this->postJson('/api/v1/expenses', [
            'category' => 'rent',
            'amount' => 300,
            'incurred_at' => '2026-12-29 12:00:00',
        ])->assertCreated();

        Sanctum::actingAs($mdyManager);
        $this->getJson('/api/v1/payments')->assertForbidden();
        $this->postJson('/api/v1/expenses', [])->assertForbidden();
        $this->getJson('/api/v1/cash-closings')->assertForbidden();
    }
}
