<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shipment\AddShipmentParcelsRequest;
use App\Http\Requests\Shipment\ShipmentActionRequest;
use App\Http\Requests\Shipment\StoreShipmentRequest;
use App\Http\Requests\Shipment\UpdateShipmentRequest;
use App\Http\Resources\ShipmentParcelResource;
use App\Http\Resources\ShipmentResource;
use App\Models\Parcel;
use App\Models\Shipment;
use App\Services\Shipment\ShipmentService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    public function __construct(private readonly ShipmentService $shipments) {}

    public function index(Request $request)
    {
        $filters = $request->only(['search', 'status', 'origin_branch_id', 'destination_branch_id', 'per_page']);
        $paginator = $this->shipments->list($filters, $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($s) => (new ShipmentResource($s))->toArray($request)));
        return ApiResponse::success($paginator, 'Shipments retrieved successfully.');
    }

    public function store(StoreShipmentRequest $request)
    {
        $shipment = $this->shipments->create($request->validated(), $request);
        return ApiResponse::success(new ShipmentResource($shipment), 'Shipment created successfully.', 201);
    }

    public function show(Request $request, Shipment $shipment)
    {
        $shipment = $this->shipments->findForActor($shipment, $request->user());
        return ApiResponse::success(new ShipmentResource($shipment), 'Shipment retrieved successfully.');
    }

    public function update(UpdateShipmentRequest $request, Shipment $shipment)
    {
        $shipment = $this->shipments->update($shipment, $request->validated(), $request);
        return ApiResponse::success(new ShipmentResource($shipment), 'Shipment updated successfully.');
    }

    public function destroy(Request $request, Shipment $shipment)
    {
        $this->shipments->delete($shipment, $request);
        return ApiResponse::success(null, 'Shipment deleted successfully.');
    }

    public function parcels(Request $request, Shipment $shipment)
    {
        $paginator = $this->shipments->listParcels($shipment, $request->user(), $request->only(['per_page']));
        $paginator->setCollection($paginator->getCollection()->map(fn ($sp) => (new ShipmentParcelResource($sp))->toArray($request)));
        return ApiResponse::success($paginator, 'Shipment parcels retrieved successfully.');
    }

    public function addParcels(AddShipmentParcelsRequest $request, Shipment $shipment)
    {
        $shipment = $this->shipments->addParcels($shipment, $request->validated('parcel_ids'), $request);
        return ApiResponse::success(new ShipmentResource($shipment), 'Parcels added to shipment successfully.');
    }

    public function removeParcel(Request $request, Shipment $shipment, Parcel $parcel)
    {
        $this->shipments->removeParcel($shipment, $parcel, $request);
        return ApiResponse::success(null, 'Parcel removed from shipment successfully.');
    }

    public function depart(ShipmentActionRequest $request, Shipment $shipment)
    {
        $shipment = $this->shipments->depart($shipment, $request->validated('note'), $request);
        return ApiResponse::success(new ShipmentResource($shipment), 'Shipment departed successfully.');
    }

    public function arrive(ShipmentActionRequest $request, Shipment $shipment)
    {
        $shipment = $this->shipments->arrive($shipment, $request->validated('note'), $request);
        return ApiResponse::success(new ShipmentResource($shipment), 'Shipment arrived successfully.');
    }

    public function receive(ShipmentActionRequest $request, Shipment $shipment)
    {
        $shipment = $this->shipments->receive($shipment, $request->validated('note'), $request);
        return ApiResponse::success(new ShipmentResource($shipment), 'Shipment received successfully.');
    }

    public function cancel(ShipmentActionRequest $request, Shipment $shipment)
    {
        $shipment = $this->shipments->cancel($shipment, $request->validated('note'), $request);
        return ApiResponse::success(new ShipmentResource($shipment), 'Shipment cancelled successfully.');
    }
}
