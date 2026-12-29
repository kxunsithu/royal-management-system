<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StorePaymentRequest;
use App\Http\Requests\Finance\UpdatePaymentRequest;
use App\Http\Requests\Finance\UpdatePaymentStatusRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\Finance\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request)
    {
        $paginator = $this->payments->list($request->only([
            'search', 'status', 'type', 'method', 'branch_id', 'parcel_id', 'delivery_id', 'from', 'to', 'per_page',
        ]), $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($p) => (new PaymentResource($p))->toArray($request)));
        return ApiResponse::success($paginator, 'Payments retrieved successfully.');
    }

    public function store(StorePaymentRequest $request)
    {
        $payment = $this->payments->create($request->validated(), $request);
        return ApiResponse::success(new PaymentResource($payment), 'Payment created successfully.', 201);
    }

    public function show(Request $request, Payment $payment)
    {
        $payment = $this->payments->findForActor($payment, $request->user());
        return ApiResponse::success(new PaymentResource($payment), 'Payment retrieved successfully.');
    }

    public function update(UpdatePaymentRequest $request, Payment $payment)
    {
        $payment = $this->payments->update($payment, $request->validated(), $request);
        return ApiResponse::success(new PaymentResource($payment), 'Payment updated successfully.');
    }

    public function updateStatus(UpdatePaymentStatusRequest $request, Payment $payment)
    {
        $payment = $this->payments->updateStatus($payment, $request->validated('status'), $request->validated('notes'), $request);
        return ApiResponse::success(new PaymentResource($payment), 'Payment status updated successfully.');
    }

    public function destroy(Request $request, Payment $payment)
    {
        $this->payments->delete($payment, $request);
        return ApiResponse::success(null, 'Payment deleted successfully.');
    }
}
