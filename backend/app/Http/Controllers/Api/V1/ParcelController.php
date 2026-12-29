<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parcel\ChangeParcelStatusRequest;
use App\Http\Requests\Parcel\StoreParcelRequest;
use App\Http\Requests\Parcel\UpdateParcelRequest;
use App\Http\Resources\ParcelResource;
use App\Http\Resources\ParcelStatusHistoryResource;
use App\Models\Parcel;
use App\Services\Parcel\ParcelService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ParcelController extends Controller
{
    public function __construct(private readonly ParcelService $parcels) {}

    public function index(Request $request)
    {
        $filters = $request->only(['search', 'status', 'branch_id', 'sender_customer_id', 'receiver_customer_id', 'per_page']);
        $paginator = $this->parcels->list($filters, $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($p) => (new ParcelResource($p))->toArray($request)));
        return ApiResponse::success($paginator, 'Parcels retrieved successfully.');
    }

    public function store(StoreParcelRequest $request)
    {
        $parcel = $this->parcels->create($request->validated(), $request);
        return ApiResponse::success(new ParcelResource($parcel), 'Parcel created successfully.', 201);
    }

    public function show(Request $request, Parcel $parcel)
    {
        $parcel = $this->parcels->findForActor($parcel, $request->user());
        return ApiResponse::success(new ParcelResource($parcel), 'Parcel retrieved successfully.');
    }

    public function update(UpdateParcelRequest $request, Parcel $parcel)
    {
        $parcel = $this->parcels->update($parcel, $request->validated(), $request);
        return ApiResponse::success(new ParcelResource($parcel), 'Parcel updated successfully.');
    }

    public function destroy(Request $request, Parcel $parcel)
    {
        $this->parcels->delete($parcel, $request);
        return ApiResponse::success(null, 'Parcel deleted successfully.');
    }

    public function changeStatus(ChangeParcelStatusRequest $request, Parcel $parcel)
    {
        $parcel = $this->parcels->changeStatus(
            $parcel,
            $request->validated('status'),
            $request->validated('note'),
            $request->validated('metadata'),
            $request,
        );
        return ApiResponse::success(new ParcelResource($parcel), 'Parcel status updated successfully.');
    }

    public function statusHistories(Request $request, Parcel $parcel)
    {
        $paginator = $this->parcels->statusHistories($parcel, $request->user(), $request->only(['per_page']));
        $paginator->setCollection($paginator->getCollection()->map(fn ($h) => (new ParcelStatusHistoryResource($h))->toArray($request)));
        return ApiResponse::success($paginator, 'Parcel status histories retrieved successfully.');
    }
}
