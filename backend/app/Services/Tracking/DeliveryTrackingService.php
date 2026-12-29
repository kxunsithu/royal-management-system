<?php

namespace App\Services\Tracking;

use App\Enums\DeliveryStatus;
use App\Enums\DeliveryTrackingSessionStatus;
use App\Enums\DutySessionStatus;
use App\Events\DeliveryTrackingSessionEnded;
use App\Events\DeliveryTrackingSessionStarted;
use App\Models\Delivery;
use App\Models\DeliveryTrackingSession;
use App\Models\DutySession;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Auth\PermissionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class DeliveryTrackingService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly PermissionService $permissions,
        private readonly TrackingSettingService $settings,
    ) {}

    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $query = DeliveryTrackingSession::query()->with(['delivery', 'user']);
        $this->applyScope($query, $actor);

        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['delivery_id'])) $query->where('delivery_id', $filters['delivery_id']);
        if (! empty($filters['user_id']) && $this->canViewBroadly($actor)) {
            $query->where('user_id', $filters['user_id']);
        }
        return $query->latest('started_at')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function findForActor(DeliveryTrackingSession $session, User $actor): DeliveryTrackingSession
    {
        if (! $this->isAccessible($session, $actor)) {
            throw new AccessDeniedHttpException('Forbidden.');
        }
        return $session->load(['delivery', 'user']);
    }

    public function start(string $deliveryId, Request $request): DeliveryTrackingSession
    {
        return DB::transaction(function () use ($deliveryId, $request) {
            $actor = $request->user();
            User::query()->lockForUpdate()->findOrFail($actor->id);

            $delivery = Delivery::query()->lockForUpdate()->findOrFail($deliveryId);
            if ($delivery->assigned_to !== $actor->id) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            if ($delivery->status !== DeliveryStatus::InProgress) {
                throw ValidationException::withMessages(['delivery_id' => 'Delivery must be in progress to start tracking.']);
            }

            $setting = $this->settings->effective($delivery->branch_id, $actor);
            if (! $setting->delivery_tracking_enabled) {
                throw ValidationException::withMessages(['delivery_id' => 'Delivery tracking is disabled for this branch.']);
            }

            $duty = DutySession::query()->lockForUpdate()
                ->where('user_id', $actor->id)
                ->where('status', DutySessionStatus::Active)
                ->first();
            if (! $duty) {
                throw ValidationException::withMessages(['duty' => 'An active duty session is required to start delivery tracking.']);
            }
            if ($duty->branch_id !== $delivery->branch_id
                && ! $this->permissions->userHasPermission($actor, 'branches.view_all')) {
                throw new AccessDeniedHttpException('Forbidden.');
            }

            $activeForUser = DeliveryTrackingSession::query()->where('user_id', $actor->id)
                ->where('status', DeliveryTrackingSessionStatus::Active)->exists();
            if ($activeForUser) {
                throw ValidationException::withMessages(['delivery_id' => 'User already has an active delivery tracking session.']);
            }
            $activeForDelivery = DeliveryTrackingSession::query()->where('delivery_id', $delivery->id)
                ->where('status', DeliveryTrackingSessionStatus::Active)->exists();
            if ($activeForDelivery) {
                throw ValidationException::withMessages(['delivery_id' => 'Delivery already has an active tracking session.']);
            }

            $session = DeliveryTrackingSession::query()->create([
                'duty_session_id' => $duty->id,
                'delivery_id' => $delivery->id,
                'user_id' => $actor->id,
                'started_at' => now(),
                'status' => DeliveryTrackingSessionStatus::Active,
            ]);
            $session->load(['delivery', 'user']);

            event(new DeliveryTrackingSessionStarted($this->payload($session, $delivery)));
            $this->audit->log($actor->id, 'delivery_tracking.start', 'delivery_tracking', $session, null, $this->safe($session), $request);
            return $session;
        });
    }

    public function end(DeliveryTrackingSession $session, array $data, Request $request): DeliveryTrackingSession
    {
        return DB::transaction(function () use ($session, $data, $request) {
            $session = DeliveryTrackingSession::query()->lockForUpdate()->findOrFail($session->id);
            if (! $this->isAccessible($session, $request->user())
                || ! $this->permissions->userHasPermission($request->user(), 'delivery_tracking.end')) {
                throw new AccessDeniedHttpException('Forbidden.');
            }
            $status = DeliveryTrackingSessionStatus::tryFrom($data['status'] ?? DeliveryTrackingSessionStatus::Completed->value);
            if (! $status || ! $session->status->canTransitionTo($status)) {
                throw ValidationException::withMessages(['status' => 'Cannot end tracking session from current status.']);
            }

            $old = $this->safe($session);
            $session->update(['status' => $status, 'ended_at' => now()]);
            $delivery = $session->delivery;
            $session->load(['delivery', 'user']);

            event(new DeliveryTrackingSessionEnded($this->payload($session, $delivery)));
            $this->audit->log($request->user()?->id, 'delivery_tracking.end', 'delivery_tracking', $session, $old, $this->safe($session), $request);
            return $session;
        });
    }

    private function applyScope($query, User $actor): void
    {
        if ($this->permissions->userHasPermission($actor, 'delivery_tracking.view_all')) return;
        if ($this->permissions->userHasPermission($actor, 'delivery_tracking.view_branch')) {
            $query->whereHas('delivery', fn ($q) => $q->where('branch_id', $actor->branch_id));
            return;
        }
        $query->where('user_id', $actor->id);
    }

    private function isAccessible(DeliveryTrackingSession $session, User $actor): bool
    {
        if ($this->permissions->userHasPermission($actor, 'delivery_tracking.view_all')) return true;
        if ($this->permissions->userHasPermission($actor, 'delivery_tracking.view_branch')) {
            return (string) $session->delivery->branch_id === (string) $actor->branch_id;
        }
        return (string) $session->user_id === (string) $actor->id;
    }

    private function canViewBroadly(User $actor): bool
    {
        return $this->permissions->userHasPermission($actor, 'delivery_tracking.view_all')
            || $this->permissions->userHasPermission($actor, 'delivery_tracking.view_branch');
    }

    private function safe(DeliveryTrackingSession $session): array
    {
        return $session->only(['id', 'duty_session_id', 'delivery_id', 'user_id', 'started_at', 'ended_at', 'status']);
    }

    private function payload(DeliveryTrackingSession $session, Delivery $delivery): array
    {
        return array_merge($this->safe($session), [
            'status' => $session->status->value,
            'branch_id' => $delivery->branch_id,
            'delivery_id' => $delivery->id,
        ]);
    }
}
