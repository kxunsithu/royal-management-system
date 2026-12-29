<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreExpenseRequest;
use App\Http\Requests\Finance\UpdateExpenseRequest;
use App\Http\Requests\Finance\UpdateExpenseStatusRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Services\Finance\ExpenseService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses) {}

    public function index(Request $request)
    {
        $paginator = $this->expenses->list($request->only([
            'search', 'status', 'category', 'branch_id', 'from', 'to', 'per_page',
        ]), $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($e) => (new ExpenseResource($e))->toArray($request)));
        return ApiResponse::success($paginator, 'Expenses retrieved successfully.');
    }

    public function store(StoreExpenseRequest $request)
    {
        $expense = $this->expenses->create($request->validated(), $request);
        return ApiResponse::success(new ExpenseResource($expense), 'Expense created successfully.', 201);
    }

    public function show(Request $request, Expense $expense)
    {
        $expense = $this->expenses->findForActor($expense, $request->user());
        return ApiResponse::success(new ExpenseResource($expense), 'Expense retrieved successfully.');
    }

    public function update(UpdateExpenseRequest $request, Expense $expense)
    {
        $expense = $this->expenses->update($expense, $request->validated(), $request);
        return ApiResponse::success(new ExpenseResource($expense), 'Expense updated successfully.');
    }

    public function updateStatus(UpdateExpenseStatusRequest $request, Expense $expense)
    {
        $expense = $this->expenses->updateStatus($expense, $request->validated('status'), $request->validated('notes'), $request);
        return ApiResponse::success(new ExpenseResource($expense), 'Expense status updated successfully.');
    }

    public function destroy(Request $request, Expense $expense)
    {
        $this->expenses->delete($expense, $request);
        return ApiResponse::success(null, 'Expense deleted successfully.');
    }
}
