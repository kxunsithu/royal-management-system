<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function login(LoginRequest $request)
    {
        $result = $this->auth->login(
            $request->validated('login'),
            $request->validated('password'),
            $request->validated('device_name') ?? 'api',
            $request,
        );

        return ApiResponse::success([
            'user' => new UserResource($result['user']),
            'token' => $result['token'],
        ], 'Login successful.');
    }

    public function me(Request $request)
    {
        return ApiResponse::success(new UserResource($request->user()->load(['roles', 'branch'])), 'Authenticated user retrieved.');
    }

    public function logout(Request $request)
    {
        $this->auth->logout($request);
        return ApiResponse::success(null, 'Logged out successfully.');
    }
}
