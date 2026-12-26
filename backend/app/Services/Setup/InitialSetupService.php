<?php

namespace App\Services\Setup;

use App\Models\Branch;
use App\Models\BusinessSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InitialSetupService
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function status(): array
    {
        $settings = BusinessSetting::query()->first();
        return [
            'is_setup_completed' => (bool) $settings?->setup_completed_at,
            'has_users' => User::query()->exists(),
        ];
    }

    public function run(array $data, Request $request): array
    {
        return DB::transaction(function () use ($data, $request) {
            $settings = BusinessSetting::query()->lockForUpdate()->first();
            if ($settings?->setup_completed_at) {
                throw ValidationException::withMessages(['setup' => 'Initial setup has already been completed.']);
            }
            if (User::query()->exists()) {
                throw ValidationException::withMessages(['setup' => 'Users already exist. Initial setup is not allowed.']);
            }

            $branch = null;
            if (! empty($data['branch']['name'])) {
                $branch = Branch::query()->create([
                    'code' => $data['branch']['code'] ?? 'HQ',
                    'name' => $data['branch']['name'],
                    'address' => $data['branch']['address'] ?? null,
                    'status' => 'active',
                ]);
            }

            $admin = User::query()->create([
                'name' => $data['admin']['name'],
                'email' => $data['admin']['email'],
                'username' => $data['admin']['username'] ?? null,
                'phone' => $data['admin']['phone'] ?? null,
                'password' => $data['admin']['password'],
                'branch_id' => $branch?->id,
                'status' => 'active',
            ]);

            $adminRole = Role::query()->where('name', 'admin')->firstOrFail();
            $admin->roles()->sync([$adminRole->id]);

            $business = $data['business'] ?? [];
            $settings = BusinessSetting::query()->create([
                'business_name' => $business['name'] ?? null,
                'phones' => ! empty($business['phone']) ? [$business['phone']] : [],
                'emails' => ! empty($business['email']) ? [$business['email']] : [],
                'address' => $business['address'] ?? null,
                'currency_code' => $business['currency_code'] ?? 'MMK',
                'timezone' => $business['timezone'] ?? 'Asia/Yangon',
                'settings' => [],
                'setup_completed_at' => now(),
                'setup_completed_by' => $admin->id,
            ]);

            $token = $admin->createToken('initial-setup')->plainTextToken;
            $this->audit->log($admin->id, 'setup.completed', 'setup', $settings, null, ['business_name' => $settings->business_name], $request);

            return [
                'admin' => $admin->load(['roles', 'branch']),
                'token' => $token,
                'business_setting' => $settings,
                'branch' => $branch,
            ];
        });
    }
}
