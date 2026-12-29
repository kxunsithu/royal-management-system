<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Audit\ActivityLogService;
use App\Services\Dashboard\DashboardService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly ActivityLogService $audit,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(['branch_id' => ['nullable', 'uuid', 'exists:branches,id']]);
        $data = $this->dashboard->overview($filters, $request->user());
        $this->audit->log($request->user()?->id, 'dashboard.view', 'dashboard', null, null, $filters, $request);
        return ApiResponse::success($data, 'Dashboard overview retrieved successfully.');
    }
}
