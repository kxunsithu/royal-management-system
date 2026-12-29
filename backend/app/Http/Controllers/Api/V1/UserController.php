<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ChangePasswordRequest;
use App\Http\Requests\User\ResetPasswordRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\User\UserService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(Request $request)
    {
        $paginator = $this->users->list($request->only(['search', 'status', 'branch_id', 'per_page']), $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($u) => (new UserResource($u))->toArray($request)));
        return ApiResponse::success($paginator, 'Users retrieved successfully.');
    }

    public function store(StoreUserRequest $request)
    {
        $user = $this->users->create($request->validated(), $request);
        return ApiResponse::success(new UserResource($user), 'User created successfully.', 201);
    }

    public function show(Request $request, User $user)
    {
        $user = $this->users->findForActor($user, $request->user());
        return ApiResponse::success(new UserResource($user->load(['roles', 'branch'])), 'User retrieved successfully.');
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $user = $this->users->update($user, $request->validated(), $request);
        return ApiResponse::success(new UserResource($user), 'User updated successfully.');
    }

    public function destroy(Request $request, User $user)
    {
        $user = $this->users->setStatus($user, 'inactive', $request);
        return ApiResponse::success(new UserResource($user), 'User deactivated successfully.');
    }

    public function activate(Request $request, User $user)
    {
        $user = $this->users->setStatus($user, 'active', $request);
        return ApiResponse::success(new UserResource($user), 'User activated successfully.');
    }

    public function resetPassword(ResetPasswordRequest $request, User $user)
    {
        $this->users->resetPassword($user, $request->validated('password'), $request);
        return ApiResponse::success(null, 'Password reset successfully.');
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        $this->users->changeOwnPassword($request->user(), $request->validated('current_password'), $request->validated('password'), $request);
        return ApiResponse::success(null, 'Password changed successfully.');
    }
}
