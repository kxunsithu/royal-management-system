<?php

namespace App\Services\Tracking;

use App\Enums\DeliveryTrackingSessionStatus;
use App\Enums\DutySessionStatus;
use App\Events\StaffLocationRecorded;
use App\Models\DeliveryTrackingSession;
use App\Models\DutySession;
use App\Models\StaffLocation;
use App\Models\User;
use App\Services\Audit\ActivityLogService;
use App\Services\Auth\PermissionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffLocationService
{
    public function __construct(
        private readonly ActivityLogService $audit,
        private readonly PermissionService $permissions,
        private readonly TrackingSettingService $settings,
    ) {}

    public function list(array $filters, User $actor, bool $historical = false): LengthAwarePaginator
    {
        $query = StaffLocation::query()->with('user');
        $this->applyScope($query, $actor);

        if ($this->canViewBroadly($actor)) {
            if (! empty($filters['user_id'])) $query->where('user_id', $filters['user_id']);
            if (! empty($filters['branch_id'])) {
                $query->whereHas('user', fn ($q) => $q->where('branch_id', $filters['branch_id']));
            }
        }
        if (! empty($filters['duty_session_id'])) $query->where('duty_session_id', $filters['duty_session_id']);
        if (! empty($filters['delivery_tracking_session_id'])) {
            $query->where('delivery_tracking_session_id', $filters['delivery_tracking_session_id']);
        }
        if (! empty($filters['from'])) $query->where('recorded_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->where('recorded_at', '<=', $filters['to']);

        if (! $historical) {
            $retention = $this->settings->effective($actor->branch_id, $actor)->history_retention_days;
            $query->where('recorded_at', '>=', now()->subDays($retention));
        }

        return $query->latest('recorded_at')->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }

    public function live(User $actor)
    {
        $query = StaffLocation::query()->with('user')
            ->whereHas('dutySession', fn ($q) => $q->where('status', DutySessionStatus::Active));
        $this->applyScope($query, $actor);

        $locations = $query->latest('recorded_at')->get()->unique('user_id')->values();
        return $locations;
    }

    public function record(array $locations, Request $request): array
    {
        return DB::transaction(function () use ($locations, $request) {
            $actor = $request->user();
            User::query()->lockForUpdate()->findOrFail($actor->id);
            $duty = DutySession::query()->lockForUpdate()
                ->where('user_id', $actor->id)
                ->where('status', DutySessionStatus::Active)
                ->first();
            if (! $duty) {
                throw ValidationException::withMessages(['locations' => 'An active duty session is required to record locations.']);
            }

            $setting = $this->settings->effective($duty->branch_id, $actor);
            if (! $setting->duty_tracking_enabled) {
                throw ValidationException::withMessages(['locations' => 'Duty tracking is disabled for this branch.']);
            }

            $sorted = collect($locations)->sortBy('recorded_at')->values();
            $lastRecordedAt = StaffLocation::query()->where('user_id', $actor->id)
                ->max('recorded_at');

            $created = [];
            $duplicatesSkipped = 0;
            foreach ($sorted as $item) {
                $recordedAt = \Carbon\Carbon::parse($item['recorded_at']);
                if ($recordedAt->gt(now()->addMinutes(1))) {
                    throw ValidationException::withMessages(['locations' => 'Recorded time cannot be in the future.']);
                }
                $delayMinutes = now()->diffInMinutes($recordedAt, true);
                if ($delayMinutes > $setting->offline_max_delay_minutes) {
                    throw ValidationException::withMessages(['locations' => 'Recorded time exceeds maximum allowed offline delay.']);
                }
                if (isset($item['accuracy_m']) && $item['accuracy_m'] !== null && (float) $item['accuracy_m'] > (float) $setting->minimum_accuracy_meters) {
                    throw ValidationException::withMessages(['locations' => 'Location accuracy is outside the allowed threshold.']);
                }
                if ($lastRecordedAt
                    && \Carbon\Carbon::parse($lastRecordedAt)->diffInSeconds($recordedAt, true) < $setting->update_interval_seconds) {
                    throw ValidationException::withMessages(['locations' => 'Locations are recorded too frequently.']);
                }

                $clientEventId = $item['client_event_id'] ?? null;
                if ($clientEventId) {
                    $existing = StaffLocation::query()->where('user_id', $actor->id)
                        ->where('client_event_id', $clientEventId)->first();
                    if ($existing) {
                        $duplicatesSkipped++;
                        continue;
                    }
                }

                $trackingSessionId = $item['delivery_tracking_session_id'] ?? null;
                $trackingSession = null;
                if ($trackingSessionId) {
                    $trackingSession = DeliveryTrackingSession::query()->findOrFail($trackingSessionId);
                    if ((string) $trackingSession->user_id !== (string) $actor->id
                        || $trackingSession->status !== DeliveryTrackingSessionStatus::Active
                        || (string) $trackingSession->duty_session_id !== (string) $duty->id) {
                        throw ValidationException::withMessages(['locations' => 'Invalid active delivery tracking session.']);
                    }
                }

                $location = StaffLocation::query()->create([
                    'user_id' => $actor->id,
                    'duty_session_id' => $duty->id,
                    'delivery_tracking_session_id' => $trackingSessionId,
                    'latitude' => $item['latitude'],
                    'longitude' => $item['longitude'],
                    'accuracy_m' => $item['accuracy_m'] ?? null,
                    'speed_mps' => $item['speed_mps'] ?? null,
                    'heading' => $item['heading'] ?? null,
                    'altitude_m' => $item['altitude_m'] ?? null,
                    'client_event_id' => $clientEventId,
                    'recorded_at' => $recordedAt,
                    'received_at' => now(),
                ]);
                $location->load('user');
                $lastRecordedAt = $recordedAt;
                $created[] = $location;

                event(new StaffLocationRecorded($this->payload($location, $duty, $trackingSession?->delivery_id)));
            }

            if ($created) {
                $this->audit->log(
                    $actor->id,
                    'staff_locations.create',
                    'staff_locations',
                    null,
                    null,
                    ['count' => count($created), 'duplicates_skipped' => $duplicatesSkipped],
                    $request,
                );
            }

            return ['locations' => $created, 'duplicates_skipped' => $duplicatesSkipped];
        });
    }

    private function applyScope($query, User $actor): void
    {
        if ($this->permissions->userHasPermission($actor, 'staff_locations.view_all')) return;
        if ($this->permissions->userHasPermission($actor, 'staff_locations.view_branch')) {
            $query->whereHas('user', fn ($q) => $q->where('branch_id', $actor->branch_id));
            return;
        }
        $query->where('user_id', $actor->id);
    }

    private function canViewBroadly(User $actor): bool
    {
        return $this->permissions->userHasPermission($actor, 'staff_locations.view_all')
            || $this->permissions->userHasPermission($actor, 'staff_locations.view_branch');
    }

    private function payload(StaffLocation $location, DutySession $duty, ?string $deliveryId = null): array
    {
        return [
            'id' => $location->id,
            'user_id' => $location->user_id,
            'branch_id' => $duty->branch_id,
            'delivery_id' => $deliveryId,
            'duty_session_id' => $location->duty_session_id,
            'delivery_tracking_session_id' => $location->delivery_tracking_session_id,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'accuracy_m' => $location->accuracy_m,
            'speed_mps' => $location->speed_mps,
            'heading' => $location->heading,
            'altitude_m' => $location->altitude_m,
            'client_event_id' => $location->client_event_id,
            'recorded_at' => $location->recorded_at?->toIso8601String(),
            'received_at' => $location->received_at?->toIso8601String(),
        ];
    }
}
