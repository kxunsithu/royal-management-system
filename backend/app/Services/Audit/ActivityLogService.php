<?php

namespace App\Services\Audit;

use App\Models\ActivityLog;
use App\Services\Notification\AlertDispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityLogService
{
    public function __construct(private readonly AlertDispatcher $alerts) {}

    public function log(
        ?string $userId,
        string $action,
        string $module,
        ?Model $record = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
        ?string $branchId = null,
    ): ActivityLog {
        $branchId ??= $this->resolveBranch($record, $request);

        $log = ActivityLog::query()->create([
            'user_id' => $userId,
            'branch_id' => $branchId,
            'action' => $action,
            'module' => $module,
            'record_type' => $record?->getMorphClass(),
            'record_id' => $record?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'occurred_at' => now(),
        ]);

        $this->alerts->dispatch($log);

        return $log;
    }

    private function resolveBranch(?Model $record, ?Request $request): ?string
    {
        if ($record) {
            foreach (['branch_id', 'origin_branch_id'] as $column) {
                if (! empty($record->getAttribute($column))) {
                    return (string) $record->getAttribute($column);
                }
            }
        }
        return $request?->user()?->branch_id;
    }
}
