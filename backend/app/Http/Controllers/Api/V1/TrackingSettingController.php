<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracking\UpsertTrackingSettingRequest;
use App\Http\Resources\TrackingSettingResource;
use App\Services\Tracking\TrackingSettingService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class TrackingSettingController extends Controller
{
    public function __construct(private readonly TrackingSettingService $settings) {}

    public function index(Request $request)
    {
        $settings = $this->settings->list($request->user())
            ->map(fn ($s) => (new TrackingSettingResource($s))->toArray($request))
            ->values();
        return ApiResponse::success($settings, 'Tracking settings retrieved successfully.');
    }

    public function effective(Request $request)
    {
        $branchId = $request->query('branch_id', $request->user()->branch_id);
        $setting = $this->settings->effective($branchId, $request->user());
        return ApiResponse::success(new TrackingSettingResource($setting), 'Tracking setting retrieved successfully.');
    }

    public function upsert(UpsertTrackingSettingRequest $request)
    {
        $setting = $this->settings->upsert($request->validated(), $request);
        return ApiResponse::success(new TrackingSettingResource($setting), 'Tracking setting saved successfully.');
    }
}
