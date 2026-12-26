<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\InitialSetupRequest;
use App\Http\Resources\UserResource;
use App\Services\Setup\InitialSetupService;
use App\Support\ApiResponse;

class SetupController extends Controller
{
    public function __construct(private readonly InitialSetupService $setup) {}

    public function status()
    {
        return ApiResponse::success($this->setup->status(), 'Setup status retrieved.');
    }

    public function store(InitialSetupRequest $request)
    {
        $result = $this->setup->run($request->validated(), $request);

        return ApiResponse::success([
            'admin' => new UserResource($result['admin']),
            'token' => $result['token'],
            'business_setting' => $result['business_setting'],
            'branch' => $result['branch'],
        ], 'Initial setup completed successfully.', 201);
    }
}
