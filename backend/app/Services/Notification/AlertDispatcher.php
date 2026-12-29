<?php

namespace App\Services\Notification;

use App\Events\OperationalAlert;
use App\Models\ActivityLog;
use App\Models\Notification;
use App\Models\NotificationEvent;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AlertDispatcher
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly NotificationSettingResolver $settings,
    ) {}

    public function dispatch(ActivityLog $log): void
    {
        $event = NotificationEvent::query()->where('key', $log->action)->first();
        if (! $event) {
            return;
        }

        $effective = $this->settings->effective($log->branch_id);
        $enabled = collect($effective['events'])->firstWhere('key', $event->key);
        if (! $enabled || ! $enabled['enabled']) {
            return;
        }

        $recipients = $this->resolveRecipients($event, $log);
        if ($recipients->isEmpty()) {
            return;
        }

        $payload = $this->payload($event, $log);
        $channels = $effective['channels'];

        if (! empty($channels['database'])) {
            foreach ($recipients as $recipient) {
                Notification::query()->create([
                    'id' => (string) Str::uuid(),
                    'type' => 'operational.alert',
                    'notifiable_type' => $recipient->getMorphClass(),
                    'notifiable_id' => $recipient->id,
                    'branch_id' => $log->branch_id,
                    'event_key' => $event->key,
                    'data' => $payload,
                ]);
            }
        }

        if (! empty($channels['broadcast'])) {
            $broadcastChannels = array_merge(
                $log->branch_id ? ['branch.' . $log->branch_id] : [],
                $recipients->map(fn (User $user) => 'user.' . $user->id)->all(),
            );
            event(new OperationalAlert($payload, $broadcastChannels));
        }
    }

    private function resolveRecipients(NotificationEvent $event, ActivityLog $log): Collection
    {
        $recipients = [];
        $module = Str::beforeLast($event->recipient_permission, '.');

        foreach ([$event->recipient_permission, $module . '.view_all'] as $permission) {
            $isViewAll = $permission === $module . '.view_all';
            foreach ($this->permissions->usersWithPermission($permission) as $user) {
                if (! $isViewAll && $log->branch_id && (string) $user->branch_id !== (string) $log->branch_id) {
                    continue;
                }
                $recipients[$user->id] = $user;
            }
        }

        if ($event->notify_actor && $log->user_id) {
            $actor = User::query()->find($log->user_id);
            if ($actor && $actor->status === 'active') {
                $recipients[$actor->id] = $actor;
            }
        }

        if ($event->notify_target) {
            foreach (['assigned_to', 'user_id'] as $field) {
                $targetId = $log->new_values[$field] ?? null;
                if (! is_string($targetId)) {
                    continue;
                }
                $target = User::query()->find($targetId);
                if ($target && $target->status === 'active') {
                    $recipients[$target->id] = $target;
                }
            }
        }

        return collect(array_values($recipients));
    }

    private function payload(NotificationEvent $event, ActivityLog $log): array
    {
        return [
            'event_key' => $event->key,
            'title' => $event->label,
            'module' => $event->module,
            'action' => $event->action,
            'branch_id' => $log->branch_id,
            'actor_id' => $log->user_id,
            'record_type' => $log->record_type,
            'record_id' => $log->record_id,
            'occurred_at' => $log->occurred_at?->toIso8601String(),
            'attributes' => collect($log->new_values ?? [])->only([
                'status', 'work_date', 'checked_in_at', 'checked_out_at', 'assigned_to',
                'user_id', 'branch_id', 'amount', 'currency_code', 'business_date',
            ])->all(),
        ];
    }
}
