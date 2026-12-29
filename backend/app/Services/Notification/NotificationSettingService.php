<?php

namespace App\Services\Notification;

use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Auth\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class NotificationSettingService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly PermissionService $permissions,
        private readonly NotificationSettingResolver $resolver,
    ) {}

    public function catalog(): \Illuminate\Support\Collection
    {
        return $this->resolver->catalog();
    }

    public function list(User $actor): \Illuminate\Support\Collection
    {
        $query = NotificationSetting::query()->with('branch')->orderBy('branch_id');
        if (! $this->permissions->userHasPermission($actor, 'branches.view_all')) {
            $query->where(fn ($q) => $q->whereNull('branch_id')
                ->orWhere('branch_id', $actor->branch_id));
        }
        return $query->get();
    }

    public function effective(?string $branchId, ?User $actor = null): array
    {
        return $this->resolver->effective($branchId, $actor);
    }

    public function upsert(array $data, Request $request): NotificationSetting
    {
        return DB::transaction(function () use ($data, $request) {
            $actor = $request->user();
            $branchId = $data['branch_id'] ?? null;
            if ($branchId && ! $this->permissions->userHasPermission($actor, 'branches.view_all')
                && (string) $branchId !== (string) $actor->branch_id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }

            $setting = NotificationSetting::query()->lockForUpdate()
                ->where('branch_id', $branchId)->first();
            $old = $setting?->toArray();

            $attributes = [
                'branch_id' => $branchId,
                'enabled_events' => array_merge(
                    $setting?->enabled_events ?? [],
                    $data['enabled_events'] ?? [],
                ),
                'channels' => array_merge(
                    $setting?->channels ?? [],
                    $data['channels'] ?? [],
                ),
                'updated_by' => $actor?->id,
            ];

            if ($setting) {
                $setting->update($attributes);
            } else {
                $attributes['created_by'] = $actor?->id;
                $setting = NotificationSetting::query()->create($attributes);
            }
            $setting->load('branch');

            $this->audit->log(
                $actor?->id,
                $old ? 'notification_settings.update' : 'notification_settings.create',
                'notification_settings',
                $setting,
                $old,
                $setting->toArray(),
                $request,
            );

            return $setting;
        });
    }
}
