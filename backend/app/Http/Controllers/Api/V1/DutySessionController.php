<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Duty\CancelDutySessionRequest;
use App\Http\Requests\Duty\EndDutySessionRequest;
use App\Http\Requests\Duty\StartDutySessionRequest;
use App\Http\Resources\DutySessionResource;
use App\Models\DutySession;
use App\Services\Duty\DutySessionService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class DutySessionController extends Controller
{
    public function __construct(private readonly DutySessionService $duty) {}

    public function index(Request $request)
    {
        $filters = $request->only(['status', 'user_id', 'branch_id', 'per_page']);
        $paginator = $this->duty->list($filters, $request->user());
        $paginator->setCollection($paginator->getCollection()->map(fn ($s) => (new DutySessionResource($s))->toArray($request)));
        return ApiResponse::success($paginator, 'Duty sessions retrieved successfully.');
    }

    public function show(Request $request, DutySession $dutySession)
    {
        $dutySession = $this->duty->findForActor($dutySession, $request->user());
        return ApiResponse::success(new DutySessionResource($dutySession), 'Duty session retrieved successfully.');
    }

    public function start(StartDutySessionRequest $request)
    {
        $session = $this->duty->start($request->validated(), $request);
        return ApiResponse::success(new DutySessionResource($session), 'Duty session started successfully.', 201);
    }

    public function end(EndDutySessionRequest $request, DutySession $dutySession)
    {
        $session = $this->duty->end($dutySession, $request->validated(), $request);
        return ApiResponse::success(new DutySessionResource($session), 'Duty session ended successfully.');
    }

    public function cancel(CancelDutySessionRequest $request, DutySession $dutySession)
    {
        $session = $this->duty->cancel($dutySession, $request->validated('reason'), $request);
        return ApiResponse::success(new DutySessionResource($session), 'Duty session cancelled successfully.');
    }
}
