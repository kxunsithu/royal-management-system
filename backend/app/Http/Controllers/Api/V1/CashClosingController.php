<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreCashClosingRequest;
use App\Http\Requests\Finance\UpdateCashClosingRequest;
use App\Http\Requests\Finance\UpdateCashClosingStatusRequest;
use App\Http\Resources\CashClosingResource;
use App\Models\CashClosing;
use App\Services\Finance\CashClosingService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class CashClosingController extends Controller
{
    public function __construct(private readonly CashClosingService $closings) {}

    public function index(Request $request)
    {
        $paginator = $this->closings->list($request->only(['status', 'branch_id', 'business_date', 'per_page']), $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($c) => (new CashClosingResource($c))->toArray($request)));
        return ApiResponse::success($paginator, 'Cash closings retrieved successfully.');
    }

    public function store(StoreCashClosingRequest $request)
    {
        $closing = $this->closings->create($request->validated(), $request);
        return ApiResponse::success(new CashClosingResource($closing), 'Cash closing created successfully.', 201);
    }

    public function show(Request $request, CashClosing $cashClosing)
    {
        $closing = $this->closings->findForActor($cashClosing, $request->user());
        return ApiResponse::success(new CashClosingResource($closing), 'Cash closing retrieved successfully.');
    }

    public function update(UpdateCashClosingRequest $request, CashClosing $cashClosing)
    {
        $closing = $this->closings->update($cashClosing, $request->validated(), $request);
        return ApiResponse::success(new CashClosingResource($closing), 'Cash closing updated successfully.');
    }

    public function updateStatus(UpdateCashClosingStatusRequest $request, CashClosing $cashClosing)
    {
        $closing = $this->closings->updateStatus($cashClosing, $request->validated('status'), $request->validated('notes'), $request);
        return ApiResponse::success(new CashClosingResource($closing), 'Cash closing status updated successfully.');
    }

    public function destroy(Request $request, CashClosing $cashClosing)
    {
        $this->closings->delete($cashClosing, $request);
        return ApiResponse::success(null, 'Cash closing deleted successfully.');
    }
}
