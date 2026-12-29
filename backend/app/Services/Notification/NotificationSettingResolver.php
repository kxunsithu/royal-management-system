<?php

namespace App\Services\Notification;

use App\Enums\NotificationChannel;
use App\Models\NotificationEvent;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class NotificationSettingResolver
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function catalog(): \Illuminate\Support\Collection
    {
        return NotificationEvent::query()->orderBy('key')->get();
    }

    public function effective(?string $branchId, ?User $actor = null): array
    {
        if ($branchId && $actor && ! $this->permissions->userHasPermission($actor, 'branches.view_all')
            && (string) $branchId !== (string) $actor->branch_id) {
            throw new AccessDeniedHttpException('Forbidden.');
        }

        $global = NotificationSetting::query()->whereNull('branch_id')->first();
        $override = $branchId ? NotificationSetting::query()->where('branch_id', $branchId)->first() : null;

        $channels = $this->resolveChannels($global, $override);
        $enabled = $this->resolveEnabledEvents($global, $override);

        $events = $this->catalog()->map(fn (NotificationEvent $event) => [
            'key' => $event->key,
            'module' => $event->module,
            'action' => $event->action,
            'label' => $event->label,
            'recipient_permission' => $event->recipient_permission,
            'enabled' => (bool) ($enabled[$event->key] ?? true),
        ])->values()->all();

        return [
            'branch_id' => $branchId,
            'has_global_settings' => (bool) $global,
            'has_branch_override' => (bool) $override,
            'channels' => $channels,
            'events' => $events,
        ];
    }

    public function resolveChannels(?NotificationSetting $global, ?NotificationSetting $override): array
    {
        $channels = ['database' => true, 'broadcast' => true];
        foreach ([$global, $override] as $setting) {
            foreach ((array) ($setting?->channels ?? []) as $channel => $enabled) {
                if (in_array($channel, NotificationChannel::values(), true)) {
                    $channels[$channel] = (bool) $enabled;
                }
            }
        }
        return $channels;
    }

    public function resolveEnabledEvents(?NotificationSetting $global, ?NotificationSetting $override): array
    {
        $enabled = [];
        foreach ([$global, $override] as $setting) {
            foreach ((array) ($setting?->enabled_events ?? []) as $key => $value) {
                $enabled[$key] = (bool) $value;
            }
        }
        return $enabled;
    }
}
