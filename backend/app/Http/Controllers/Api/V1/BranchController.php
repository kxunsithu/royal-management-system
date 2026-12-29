<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use App\Services\Branch\BranchService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function __construct(private readonly BranchService $branches) {}

    public function index(Request $request)
    {
        $paginator = $this->branches->list($request->only(['search', 'status', 'per_page']), $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($b) => (new BranchResource($b))->toArray($request)));
        return ApiResponse::success($paginator, 'Branches retrieved successfully.');
    }

    public function store(StoreBranchRequest $request)
    {
        $branch = $this->branches->create($request->validated(), $request);
        return ApiResponse::success(new BranchResource($branch), 'Branch created successfully.', 201);
    }

    public function show(Request $request, Branch $branch)
    {
        $branch = $this->branches->findForUser($branch, $request->user());
        return ApiResponse::success(new BranchResource($branch), 'Branch retrieved successfully.');
    }

    public function update(UpdateBranchRequest $request, Branch $branch)
    {
        $branch = $this->branches->update($branch, $request->validated(), $request);
        return ApiResponse::success(new BranchResource($branch), 'Branch updated successfully.');
    }

    public function destroy(Request $request, Branch $branch)
    {
        $branch = $this->branches->setStatus($branch, 'inactive', $request);
        return ApiResponse::success(new BranchResource($branch), 'Branch deactivated successfully.');
    }

    public function activate(Request $request, Branch $branch)
    {
        $branch = $this->branches->setStatus($branch, 'active', $request);
        return ApiResponse::success(new BranchResource($branch), 'Branch activated successfully.');
    }
}
