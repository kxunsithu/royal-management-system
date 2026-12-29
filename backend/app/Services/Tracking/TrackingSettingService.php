<?php

namespace App\Services\Tracking;

use App\Models\TrackingSetting;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Auth\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class TrackingSettingService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly PermissionService $permissions,
    ) {}

    public function list(User $actor)
    {
        $query = TrackingSetting::query()->with('branch')->orderBy('branch_id');
        if (! $this->permissions->userHasPermission($actor, 'branches.view_all')) {
            $query->where(fn ($q) => $q->whereNull('branch_id')
                ->orWhere('branch_id', $actor->branch_id));
        }
        return $query->get();
    }

    public function effective(?string $branchId, ?User $actor = null): TrackingSetting
    {
        $global = TrackingSetting::query()->whereNull('branch_id')->first();
        $override = $branchId
            ? TrackingSetting::query()->where('branch_id', $branchId)->first()
            : null;
        $setting = $override ?? $global;

        if (! $setting) {
            $setting = new TrackingSetting([
                'branch_id' => null,
                'duty_tracking_enabled' => true,
                'delivery_tracking_enabled' => true,
                'update_interval_seconds' => 30,
                'minimum_accuracy_meters' => 50,
                'offline_max_delay_minutes' => 60,
                'history_retention_days' => 90,
            ]);
        }

        if ($actor && $branchId && $override && ! $this->permissions->userHasPermission($actor, 'branches.view_all')
            && (string) $branchId !== (string) $actor->branch_id) {
            throw new AccessDeniedHttpException('Forbidden.');
        }

        return $setting;
    }

    public function upsert(array $data, Request $request): TrackingSetting
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $branchId = $data['branch_id'] ?? null;
            if ($branchId && ! $this->permissions->userHasPermission($actor, 'branches.view_all')
                && (string) $branchId !== (string) $actor->branch_id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }

            $setting = TrackingSetting::query()->lockForUpdate()
                ->where('branch_id', $branchId)
                ->first();
            $old = $setting?->toArray();
            $defaults = [
                'duty_tracking_enabled' => true,
                'delivery_tracking_enabled' => true,
                'update_interval_seconds' => 30,
                'minimum_accuracy_meters' => 50,
                'offline_max_delay_minutes' => 60,
                'history_retention_days' => 90,
            ];
            $attributes = array_merge($defaults, collect($data)->except('branch_id')->toArray(), ['branch_id' => $branchId]);

            if ($setting) {
                $setting->update($attributes);
            } else {
                $setting = TrackingSetting::query()->create($attributes);
            }
            $setting->load('branch');

            $this->audit->log(
                $actor?->id,
                $old ? 'tracking_settings.update' : 'tracking_settings.create',
                'tracking_settings',
                $setting,
                $old,
                $setting->toArray(),
                $request,
            );
            return $setting;
        });
    }
}
