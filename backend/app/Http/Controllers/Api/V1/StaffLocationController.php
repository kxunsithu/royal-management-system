<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracking\StoreStaffLocationsRequest;
use App\Http\Resources\StaffLocationResource;
use App\Services\Tracking\StaffLocationService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class StaffLocationController extends Controller
{
    public function __construct(private readonly StaffLocationService $locations) {}

    public function index(Request $request)
    {
        $filters = $request->only([
            'user_id', 'branch_id', 'duty_session_id', 'delivery_tracking_session_id', 'from', 'to', 'per_page',
        ]);
        $paginator = $this->locations->list($filters, $request->user(), false);
        $paginator->setCollection($paginator->getCollection()->map(fn ($l) => (new StaffLocationResource($l))->toArray($request)));
        return ApiResponse::success($paginator, 'Staff locations retrieved successfully.');
    }

    public function history(Request $request)
    {
        $filters = $request->only([
            'user_id', 'branch_id', 'duty_session_id', 'delivery_tracking_session_id', 'from', 'to', 'per_page',
        ]);
        $paginator = $this->locations->list($filters, $request->user(), true);
        $paginator->setCollection($paginator->getCollection()->map(fn ($l) => (new StaffLocationResource($l))->toArray($request)));
        return ApiResponse::success($paginator, 'Staff location history retrieved successfully.');
    }

    public function live(Request $request)
    {
        $locations = $this->locations->live($request->user())
            ->map(fn ($l) => (new StaffLocationResource($l))->toArray($request))
            ->values();
        return ApiResponse::success($locations, 'Live staff locations retrieved successfully.');
    }

    public function store(StoreStaffLocationsRequest $request)
    {
        $result = $this->locations->record($request->validated('locations'), $request);
        $result['locations'] = collect($result['locations'])
            ->map(fn ($l) => (new StaffLocationResource($l))->toArray($request))
            ->values();
        return ApiResponse::success($result, 'Staff locations recorded successfully.', 201);
    }
}
