<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Services\Audit\ActivityLogQueryService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function __construct(private readonly ActivityLogQueryService $logs) {}

    public function index(Request $request)
    {
        $paginator = $this->logs->list($request->only([
            'module', 'action', 'user_id', 'branch_id', 'record_type', 'record_id',
            'from', 'to', 'search', 'per_page',
        ]), $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($log) => (new ActivityLogResource($log))->toArray($request)));
        return ApiResponse::success($paginator, 'Activity logs retrieved successfully.');
    }

    public function show(Request $request, ActivityLog $activityLog)
    {
        $log = $this->logs->findForActor($activityLog, $request->user());
        return ApiResponse::success(new ActivityLogResource($log), 'Activity log retrieved successfully.');
    }
}
