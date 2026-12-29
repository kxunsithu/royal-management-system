<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeploymentReadinessTest extends TestCase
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

    public function test_preflight_verifies_application_protection_and_readiness(): void
    {
        $this->setupAdmin();

        $this->artisan('rms:preflight')->assertSuccessful();

        Artisan::call('rms:preflight', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $checks = collect($report['checks'])->keyBy('name');

        $this->assertContains($report['status'], ['ok', 'degraded']);
        foreach ([
            'php_version', 'php_extensions', 'app_key', 'app_debug', 'database',
            'migrations', 'cache', 'storage_writable', 'seed_data',
            'api_hardening', 'api_authentication', 'api_permissions', 'api_throttle',
            'openapi_spec', 'backup_clients', 'scheduler', 'broadcasting',
        ] as $name) {
            $this->assertTrue($checks->has($name), "Missing preflight check {$name}");
        }
        foreach (['api_hardening', 'api_authentication', 'api_permissions', 'api_throttle', 'migrations', 'openapi_spec'] as $name) {
            $this->assertSame('ok', $checks[$name]['status'], "Preflight check {$name} failed: " . $checks[$name]['detail']);
        }
    }

    public function test_api_responses_include_hardening_headers_and_trace_ids(): void
    {
        $response = $this->getJson('/api/v1/health', ['X-Request-Id' => 'trace-abc-123'])
            ->assertOk()
            ->assertHeader('X-Request-Id', 'trace-abc-123')
            ->assertHeader('X-API-Version', 'v1')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $generated = $this->getJson('/api/v1/health', ['X-Request-Id' => "invalid id\n"])->assertOk();
        $this->assertNotSame("invalid id\n", $generated->headers->get('X-Request-Id'));
        $this->assertTrue(\Illuminate\Support\Str::isUuid($generated->headers->get('X-Request-Id')));

        $this->getJson('/api/v1/parcels')
            ->assertUnauthorized()
            ->assertHeader('X-API-Version', 'v1')
            ->assertHeader('X-Request-Id');
    }

    public function test_backup_and_restore_commands_execute_configured_clients_and_log_audit(): void
    {
        config()->set('database.connections.mysql.database', 'royal_test');
        config()->set('backup.disk', 'local');
        config()->set('backup.directory', 'backups');
        config()->set('backup.retention_days', 14);
        Storage::fake('local');

        $this->seed(RbacSeeder::class);
        Process::fake([
            '*mysqldump*' => Process::result(output: '-- SQL dump', errorOutput: ''),
            '*mysql*' => Process::result(output: '', errorOutput: ''),
        ]);

        $oldFile = 'backups/old-dump.sql';
        Storage::disk('local')->put($oldFile, '-- old');
        touch(Storage::disk('local')->path($oldFile), now()->subDays(30)->getTimestamp());

        $this->artisan('rms:backup', ['--filename' => 'daily.sql'])->assertSuccessful();
        $this->assertTrue(Storage::disk('local')->exists('backups/daily.sql'));
        $this->assertSame('-- SQL dump', trim(Storage::disk('local')->get('backups/daily.sql')));
        $this->assertFalse(Storage::disk('local')->exists($oldFile));

        Process::assertRan(fn ($process) => str_contains(implode(' ', $process->command), '--single-transaction')
            && str_contains(implode(' ', $process->command), '--databases royal_test'));

        $restoreProcess = fn ($process) => ! str_contains(implode(' ', $process->command), 'mysqldump')
            && str_contains(implode(' ', $process->command), 'royal_test');

        $this->artisan('rms:restore', ['filename' => 'daily.sql'])->assertFailed();
        Process::assertRanTimes($restoreProcess, 0);

        $this->artisan('rms:restore', ['filename' => 'daily.sql', '--force' => true])->assertSuccessful();
        Process::assertRanTimes($restoreProcess, 1);

        $actions = ActivityLog::query()->where('module', 'backup')->pluck('action')->all();
        $this->assertContains('backup.create', $actions);
        $this->assertContains('backup.restore', $actions);
        $this->assertSame(
            1,
            ActivityLog::query()->where('action', 'backup.create')->firstOrFail()->new_values['pruned'],
        );
    }

    public function test_end_to_end_api_smoke_checks_auth_permissions_and_modules(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $staff = User::factory()->create(['branch_id' => $hq->id, 'status' => 'active']);
        $staff->roles()->sync([Role::where('name', 'delivery_staff')->firstOrFail()->id]);

        foreach ([
            '/api/v1/dashboard', '/api/v1/parcels', '/api/v1/attendances',
            '/api/v1/reports/overview', '/api/v1/reports/employees', '/api/v1/activity-logs',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertUnauthorized();
        }

        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/parcels', [])->assertForbidden();
        $this->getJson('/api/v1/reports/overview')->assertForbidden();
        $this->postJson('/api/v1/expenses', [])->assertForbidden();
        $this->postJson('/api/v1/attendances/check-in', [])->assertCreated();

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'admin@royal.test');
        $this->getJson('/api/v1/auth/tokens')->assertOk();
        $this->getJson('/api/v1/dashboard')->assertOk();
        $this->getJson('/api/v1/business-settings')->assertOk();
        $this->getJson('/api/v1/permissions')->assertOk();
        $this->getJson('/api/v1/reports/overview')->assertOk();
        $this->getJson('/api/v1/reports/employees')->assertOk();
        $this->getJson('/api/v1/reports/attendance')->assertOk();
        $this->getJson('/api/v1/reports/location-activity')->assertOk();
        $this->getJson('/api/v1/activity-logs')->assertOk();
        $this->getJson('/api/v1/notifications')->assertOk();
        $this->getJson('/api/v1/notifications/events')->assertOk();
        $this->getJson('/api/v1/notification-settings/effective')->assertOk();
        $this->getJson('/api/v1/health')->assertOk();
        $this->assertFileExists(public_path('api-docs/index.html'));
    }

    public function test_idempotency_key_replays_successful_mutations_without_duplicates(): void
    {
        $admin = $this->setupAdmin();
        $hq = Branch::where('code', 'HQ')->firstOrFail();
        $manager = User::factory()->create(['branch_id' => $hq->id, 'status' => 'active']);
        $manager->roles()->sync([Role::where('name', 'manager')->firstOrFail()->id]);

        Sanctum::actingAs($admin);
        $payload = ['code' => 'IDM', 'name' => 'Idempotency Branch', 'status' => 'active'];

        $this->postJson('/api/v1/branches', [], ['Idempotency-Key' => 'valid-key'])->assertUnprocessable();
        $first = $this->postJson('/api/v1/branches', $payload, ['Idempotency-Key' => 'valid-key'])->assertCreated();
        $this->assertFalse($first->headers->has('X-Idempotent-Replay'));
        $branchId = $first->json('data.id');

        $replay = $this->postJson('/api/v1/branches', $payload, ['Idempotency-Key' => 'valid-key'])->assertCreated();
        $this->assertSame('true', $replay->headers->get('X-Idempotent-Replay'));
        $this->assertSame($branchId, $replay->json('data.id'));
        $this->assertSame(1, Branch::query()->where('code', 'IDM')->count());

        $this->postJson('/api/v1/branches', [], ['Idempotency-Key' => 'bad key!'])->assertStatus(400);
        $this->postJson('/api/v1/branches', array_merge($payload, ['code' => 'IDM2']), ['Idempotency-Key' => 'second-key'])->assertCreated();
        $this->assertSame(2, Branch::query()->whereIn('code', ['IDM', 'IDM2'])->count());

        DB::table('user_permissions')->insert([
            'user_id' => $manager->id,
            'permission_id' => Permission::where('name', 'branches.create')->firstOrFail()->id,
            'effect' => 'allow',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($manager);
        $managerAttempt = $this->postJson('/api/v1/branches', array_merge($payload, ['code' => 'IDM3']), ['Idempotency-Key' => 'valid-key'])->assertCreated();
        $this->assertFalse($managerAttempt->headers->has('X-Idempotent-Replay'));
        $this->assertNotSame($branchId, $managerAttempt->json('data.id'));
    }
}
