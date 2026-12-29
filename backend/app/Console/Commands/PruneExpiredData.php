<?php

namespace App\Console\Commands;

use App\Models\StaffLocation;
use App\Models\TrackingSetting;
use App\Services\Audit\ActivityLogService;
use App\Services\Tracking\TrackingSettingService;
use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

class PruneExpiredData extends Command
{
    protected $signature = 'rms:prune-expired-data {--days= : Override the dynamic history retention period in days}';

    protected $description = 'Prune expired Sanctum tokens and location history past dynamic retention settings';

    public function handle(TrackingSettingService $settings, ActivityLogService $audit): int
    {
        $expiredTokens = PersonalAccessToken::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->delete();

        $forcedDays = $this->option('days') !== null ? (int) $this->option('days') : null;
        $globalDays = $forcedDays ?? (int) $settings->effective(null)->history_retention_days;
        $daysByBranch = $forcedDays === null
            ? TrackingSetting::query()
                ->whereNotNull('branch_id')
                ->pluck('history_retention_days', 'branch_id')
                ->map(fn ($days) => (int) $days)
                ->all()
            : [];

        $prunedLocations = 0;
        foreach (array_unique(array_merge([$globalDays], array_values($daysByBranch))) as $days) {
            $cutoff = now()->subDays(max(1, $days));
            $query = StaffLocation::query()->where('recorded_at', '<', $cutoff);

            if ($forcedDays === null) {
                $branchIds = collect($daysByBranch)
                    ->filter(fn ($value) => (int) $value === (int) $days)
                    ->keys()
                    ->all();
                $useGlobal = (int) $days === (int) $globalDays;
                $query->where(function ($q) use ($branchIds, $useGlobal) {
                    if ($branchIds) {
                        $q->whereHas('user', fn ($user) => $user->whereIn('branch_id', $branchIds));
                    }
                    if ($useGlobal) {
                        $q->orWhereHas('user', fn ($user) => $user->whereNull('branch_id'));
                    }
                });
            }

            $prunedLocations += $query->delete();
        }

        $totals = [
            'expired_tokens_deleted' => $expiredTokens,
            'staff_locations_deleted' => $prunedLocations,
        ];
        $audit->log(null, 'maintenance.prune', 'maintenance', null, null, $totals);

        $this->info(sprintf(
            'Pruned %d expired token(s) and %d location record(s).',
            $expiredTokens,
            $prunedLocations,
        ));

        return self::SUCCESS;
    }
}
