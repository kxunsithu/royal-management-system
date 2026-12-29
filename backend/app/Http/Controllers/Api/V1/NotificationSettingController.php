<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\NotificationSettingUpsertRequest;
use App\Http\Resources\NotificationEventResource;
use App\Http\Resources\NotificationSettingResource;
use App\Services\Notification\NotificationSettingService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class NotificationSettingController extends Controller
{
    public function __construct(private readonly NotificationSettingService $settings) {}

    public function index(Request $request)
    {
        $data = $this->settings->list($request->user());
        return ApiResponse::success(NotificationSettingResource::collection($data), 'Notification settings retrieved successfully.');
    }

    public function effective(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
        ]);
        $data = $this->settings->effective($validated['branch_id'] ?? null, $request->user());
        return ApiResponse::success($data, 'Effective notification settings retrieved successfully.');
    }

    public function events(Request $request)
    {
        $data = NotificationEventResource::collection($this->settings->catalog());
        return ApiResponse::success($data, 'Notification event catalog retrieved successfully.');
    }

    public function upsert(NotificationSettingUpsertRequest $request)
    {
        $setting = $this->settings->upsert($request->validated(), $request);
        return ApiResponse::success(new NotificationSettingResource($setting), 'Notification settings saved successfully.');
    }
}
