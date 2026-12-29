<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Parcel;
use App\Models\Role;
use App\Models\User;
use App\Support\OpenApi\OpenApiGenerator;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditAndDocumentationTest extends TestCase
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

    public function test_unauthenticated_activity_log_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/activity-logs')->assertUnauthorized();
        $this->getJson('/api/v1/activity-logs/00000000-0000-0000-0000-000000000000')->assertUnauthorized();
    }

    public function test_activity_logs_capture_branch_and_are_scoped_by_dynamic_permissions(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $mdy = Branch::query()->create(['code' => 'MDY', 'name' => 'Mandalay', 'status' => 'active']);
        $manager = $this->userWithRole($hq, 'manager', 'HQ Manager', 'mgr@royal.test');
        $accountant = $this->userWithRole($hq, 'accountant', 'HQ Accountant', 'acct@royal.test');
        $staff = $this->userWithRole($hq, 'delivery_staff', 'Driver', 'driver@royal.test');
        $customer = Customer::query()->create(['name' => 'Log Cust']);

        Sanctum::actingAs($manager);
        $hqParcelId = $this->postJson('/api/v1/parcels', [
            'tracking_number' => 'LOG-HQ-1',
            'branch_id' => $hq->id,
            'sender_customer_id' => $customer->id,
            'receiver_customer_id' => $customer->id,
            'status' => 'pending',
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/expenses', [
            'branch_id' => $mdy->id,
            'category' => 'fuel',
            'amount' => 750,
            'incurred_at' => '2026-12-29 09:00:00',
        ])->assertCreated();

        $hqLog = $this->getJson('/api/v1/activity-logs?module=parcels&action=parcels.create')
            ->assertOk()->json('data.0');
        $mdyLog = $this->getJson('/api/v1/activity-logs?module=expenses&action=expenses.create')
            ->assertOk()->json('data.0');
        $this->assertSame($hq->id, $hqLog['branch_id']);
        $this->assertSame($mdy->id, $mdyLog['branch_id']);
        $this->assertSame($hqParcelId, $hqLog['record_id']);
        $this->assertSame($manager->id, $hqLog['user_id']);

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/activity-logs')
            ->assertOk()
            ->assertJsonPath('data.0.branch_id', $hq->id);
        $this->getJson('/api/v1/activity-logs?module=expenses')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/activity-logs?branch_id=' . $mdy->id)->assertForbidden();
        $this->getJson('/api/v1/activity-logs/' . $mdyLog['id'])->assertForbidden();
        $this->getJson('/api/v1/activity-logs/' . $hqLog['id'])->assertOk()
            ->assertJsonPath('data.action', 'parcels.create')
            ->assertJsonPath('data.user.name', 'HQ Manager')
            ->assertJsonPath('data.branch.code', 'HQ');
        $this->getJson('/api/v1/activity-logs?user_id=' . $manager->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/activity-logs?search=expenses')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($accountant);
        $this->getJson('/api/v1/activity-logs?module=expenses&action=expenses.create')
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/activity-logs/' . $mdyLog['id'])->assertOk();

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/activity-logs')->assertForbidden();
    }

    public function test_openapi_spec_documents_every_api_route_with_dynamic_permissions(): void
    {
        $output = 'docs/temp-openapi-test.json';
        try {
            $this->artisan('api:openapi', ['--output' => $output])->assertSuccessful();
            $spec = json_decode(file_get_contents(base_path($output)), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            if (file_exists(base_path($output))) {
                unlink(base_path($output));
            }
        }

        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertSame('bearer', $spec['components']['securitySchemes']['bearerAuth']['scheme']);
        $this->assertSame([['bearerAuth' => []]], $spec['security']);

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->values();
        $this->assertGreaterThan(120, $routes->count());

        $specOperations = 0;
        foreach ($routes as $route) {
            $method = strtolower(explode('|', $route->methods()[0])[0]);
            $path = '/' . \Illuminate\Support\Str::after($route->uri(), 'api/v1/');
            $this->assertArrayHasKey($path, $spec['paths'], "Missing path {$path}");
            $this->assertArrayHasKey($method, $spec['paths'][$path], "Missing operation {$method} {$path}");
            $specOperations++;

            $operation = $spec['paths'][$path][$method];
            $middleware = collect(app('router')->gatherRouteMiddleware($route))->map(fn ($m) => (string) $m);
            $permission = null;
            foreach ($middleware as $m) {
                if (preg_match('/(?:^permission:|EnsurePermission:)(.+)$/', $m, $matches)) {
                    $permission = $matches[1];
                }
            }

            if ($permission) {
                $this->assertSame($permission, $operation['x-required-permission']);
                $this->assertArrayHasKey('403', $operation['responses']);
            } else {
                $this->assertArrayNotHasKey('x-required-permission', $operation);
            }

            if ($middleware->contains(fn ($m) => str_contains($m, 'auth:sanctum') || str_contains($m, 'Authenticate:sanctum'))) {
                $this->assertSame([['bearerAuth' => []]], $operation['security']);
                $this->assertArrayHasKey('401', $operation['responses']);
            } else {
                $this->assertSame([], $operation['security']);
                $this->assertTrue($operation['x-public']);
            }
            $this->assertArrayHasKey('429', $operation['responses']);
        }

        $this->assertSame($routes->count(), $specOperations);
        $this->assertSame('payments.create', $spec['paths']['/payments']['post']['x-required-permission']);
        $this->assertSame(
            'App\\Http\\Requests\\Finance\\StorePaymentRequest',
            $spec['paths']['/payments']['post']['requestBody']['content']['application/json']['schema']['x-form-request'],
        );
        $this->assertContains(
            PaymentType::Cod->value,
            $spec['paths']['/payments']['post']['requestBody']['content']['application/json']['schema']['properties']['type']['enum'],
        );
        $this->assertContains(
            PaymentMethod::Cash->value,
            $spec['paths']['/payments']['post']['requestBody']['content']['application/json']['schema']['properties']['method']['enum'],
        );
        $this->assertSame('201', (string) array_key_first($spec['paths']['/payments']['post']['responses']));
        $this->assertSame(
            ['overview', 'branches', 'finance', 'employees', 'attendance', 'location-activity'],
            $spec['paths']['/reports/export/{report}']['get']['parameters'][0]['schema']['enum'],
        );
    }

    public function test_generator_matches_published_spec_and_api_hardening_is_enabled(): void
    {
        $this->assertSame(
            file_get_contents(public_path('openapi.json')),
            json_encode(app(OpenApiGenerator::class)->generate(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
        );

        $this->assertContains('api/*', config('cors.paths'));
        $this->assertContains('*', config('cors.allowed_methods'));
        $this->assertFalse(config('cors.supports_credentials'));

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/')) {
                $this->assertContains(
                    'Illuminate\\Routing\\Middleware\\ThrottleRequests:api',
                    app('router')->gatherRouteMiddleware($route),
                    "Missing throttle on {$route->uri()}",
                );
            }
        }

        $limiter = (RateLimiter::limiter('api'))(Request::create('/api/v1/health'));
        $this->assertSame(120, $limiter->maxAttempts);
    }
}
