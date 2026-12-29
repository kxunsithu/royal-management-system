<?php

namespace App\Services\Notification;

use App\Models\Notification;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class NotificationQueryService
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = $this->baseQuery($actor);

        if (! empty($filters['unread_only'])) {
            $query->whereNull('read_at');
        }
        if (! empty($filters['event_key'])) {
            $query->where('event_key', $filters['event_key']);
        }
        if (! empty($filters['branch_id'])) {
            $this->assertViewAll($actor);
            $query->where('branch_id', $filters['branch_id']);
        }
        if (! empty($filters['user_id'])) {
            $this->assertViewAll($actor);
            $query->where('notifiable_type', User::class)->where('notifiable_id', $filters['user_id']);
        }
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return $query->latest('created_at')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(Notification $notification, User $actor): Notification
    {
        $this->assertAccessible($notification, $actor);
        return $notification->load('notifiable');
    }

    public function unreadCount(array $filters, User $actor): int
    {
        return $this->baseQuery($actor)
            ->when(! empty($filters['branch_id']), function ($q) use ($filters, $actor) {
                $this->assertViewAll($actor);
                $q->where('branch_id', $filters['branch_id']);
            })
            ->when(! empty($filters['user_id']), function ($q) use ($filters, $actor) {
                $this->assertViewAll($actor);
                $q->where('notifiable_type', User::class)->where('notifiable_id', $filters['user_id']);
            })
            ->whereNull('read_at')
            ->count();
    }

    public function markRead(Notification $notification, User $actor): Notification
    {
        $this->assertAccessible($notification, $actor);
        $notification->markAsRead();
        return $notification->load('notifiable');
    }

    public function markAllRead(array $filters, User $actor): int
    {
        $query = $this->baseQuery($actor)->whereNull('read_at');
        if (! empty($filters['branch_id'])) {
            $this->assertViewAll($actor);
            $query->where('branch_id', $filters['branch_id']);
        }
        if (! empty($filters['user_id'])) {
            $this->assertViewAll($actor);
            $query->where('notifiable_type', User::class)->where('notifiable_id', $filters['user_id']);
        }
        return $query->update(['read_at' => now()]);
    }

    public function destroy(Notification $notification, User $actor): void
    {
        $this->assertAccessible($notification, $actor);
        $notification->delete();
    }

    private function baseQuery(User $actor)
    {
        $query = Notification::query()->with('notifiable');
        if (! $this->permissions->userHasPermission($actor, 'notifications.view_all')) {
            $query->where('notifiable_type', $actor->getMorphClass())
                ->where('notifiable_id', $actor->id);
        }
        return $query;
    }

    private function assertAccessible(Notification $notification, User $actor): void
    {
        if ($this->permissions->userHasPermission($actor, 'notifications.view_all')) {
            return;
        }
        if ($notification->notifiable_type === $actor->getMorphClass()
            && (string) $notification->notifiable_id === (string) $actor->id) {
            return;
        }
        throw new AccessDeniedHttpException('Forbidden.');
    }

    private function assertViewAll(User $actor): void
    {
        if (! $this->permissions->userHasPermission($actor, 'notifications.view_all')) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
    }
}
