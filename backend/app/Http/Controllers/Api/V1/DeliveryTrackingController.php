<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracking\EndDeliveryTrackingRequest;
use App\Http\Requests\Tracking\StartDeliveryTrackingRequest;
use App\Http\Resources\DeliveryTrackingSessionResource;
use App\Models\DeliveryTrackingSession;
use App\Services\Tracking\DeliveryTrackingService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class DeliveryTrackingController extends Controller
{
    public function __construct(private readonly DeliveryTrackingService $tracking) {}

    public function index(Request $request)
    {
        $paginator = $this->tracking->list(
            $request->only(['status', 'delivery_id', 'user_id', 'per_page']),
            $request->user(),
        );
        $paginator->setCollection($paginator->getCollection()->map(fn ($s) => (new DeliveryTrackingSessionResource($s))->toArray($request)));
        return ApiResponse::success($paginator, 'Delivery tracking sessions retrieved successfully.');
    }

    public function show(Request $request, DeliveryTrackingSession $deliveryTrackingSession)
    {
        $session = $this->tracking->findForActor($deliveryTrackingSession, $request->user());
        return ApiResponse::success(new DeliveryTrackingSessionResource($session), 'Delivery tracking session retrieved successfully.');
    }

    public function start(StartDeliveryTrackingRequest $request)
    {
        $session = $this->tracking->start($request->validated('delivery_id'), $request);
        return ApiResponse::success(new DeliveryTrackingSessionResource($session), 'Delivery tracking started successfully.', 201);
    }

    public function end(EndDeliveryTrackingRequest $request, DeliveryTrackingSession $deliveryTrackingSession)
    {
        $session = $this->tracking->end($deliveryTrackingSession, $request->validated(), $request);
        return ApiResponse::success(new DeliveryTrackingSessionResource($session), 'Delivery tracking ended successfully.');
    }
}
