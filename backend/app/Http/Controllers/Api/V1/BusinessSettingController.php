<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BusinessSetting\UpdateBusinessSettingRequest;
use App\Http\Resources\BusinessSettingResource;
use App\Services\Business\BusinessSettingService;
use App\Support\ApiResponse;

class BusinessSettingController extends Controller
{
    public function __construct(private readonly BusinessSettingService $service) {}

    public function show()
    {
        return ApiResponse::success(new BusinessSettingResource($this->service->get()), 'Business settings retrieved successfully.');
    }

    public function update(UpdateBusinessSettingRequest $request)
    {
        $settings = $this->service->update($request->validated(), $request);
        return ApiResponse::success(new BusinessSettingResource($settings), 'Business settings updated successfully.');
    }
}
