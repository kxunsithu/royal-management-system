<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Delivery\AssignDeliveryRequest;
use App\Http\Requests\Delivery\CompleteDeliveryRequest;
use App\Http\Requests\Delivery\FailDeliveryRequest;
use App\Http\Requests\Delivery\StoreDeliveryRequest;
use App\Http\Requests\Delivery\UnassignDeliveryRequest;
use App\Http\Requests\Delivery\UpdateDeliveryRequest;
use App\Http\Resources\DeliveryAssignmentResource;
use App\Http\Resources\DeliveryResource;
use App\Models\Delivery;
use App\Services\Delivery\DeliveryService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    public function __construct(private readonly DeliveryService $deliveries) {}

    public function index(Request $request)
    {
        $filters = $request->only(['search', 'status', 'branch_id', 'assigned_to', 'parcel_id', 'per_page']);
        $paginator = $this->deliveries->list($filters, $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($d) => (new DeliveryResource($d))->toArray($request)));
        return ApiResponse::success($paginator, 'Deliveries retrieved successfully.');
    }

    public function store(StoreDeliveryRequest $request)
    {
        $delivery = $this->deliveries->create($request->validated(), $request);
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery created successfully.', 201);
    }

    public function show(Request $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->findForActor($delivery, $request->user());
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery retrieved successfully.');
    }

    public function update(UpdateDeliveryRequest $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->update($delivery, $request->validated(), $request);
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery updated successfully.');
    }

    public function destroy(Request $request, Delivery $delivery)
    {
        $this->deliveries->delete($delivery, $request);
        return ApiResponse::success(null, 'Delivery deleted successfully.');
    }

    public function assignments(Request $request, Delivery $delivery)
    {
        $paginator = $this->deliveries->assignments($delivery, $request->user(), $request->only(['per_page']));
        $paginator->setCollection($paginator->getCollection()->map(fn ($a) => (new DeliveryAssignmentResource($a))->toArray($request)));
        return ApiResponse::success($paginator, 'Delivery assignments retrieved successfully.');
    }

    public function assign(AssignDeliveryRequest $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->assign(
            $delivery,
            $request->validated('assigned_to'),
            $request->validated('reason'),
            $request,
        );
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery assigned successfully.');
    }

    public function unassign(UnassignDeliveryRequest $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->unassign($delivery, $request->validated('reason'), $request);
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery unassigned successfully.');
    }

    public function start(Request $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->start($delivery, $request);
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery started successfully.');
    }

    public function complete(CompleteDeliveryRequest $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->complete($delivery, $request->validated(), $request);
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery completed successfully.');
    }

    public function fail(FailDeliveryRequest $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->fail(
            $delivery,
            $request->validated('failure_reason'),
            $request->validated('notes'),
            $request,
        );
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery marked as failed successfully.');
    }

    public function returnToBranch(Request $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->returnToBranch($delivery, $request->input('notes'), $request);
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery returned to branch successfully.');
    }

    public function cancel(Request $request, Delivery $delivery)
    {
        $delivery = $this->deliveries->cancel($delivery, $request->input('reason'), $request);
        return ApiResponse::success(new DeliveryResource($delivery), 'Delivery cancelled successfully.');
    }
}
